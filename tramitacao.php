<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/header.php';

checkPermission('Técnico');

// Processar tramitação
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tramitar_documento'])) {
    $documento_id = $_POST['documento_id'];
    $usuario_destino = $_POST['usuario_destino'];
    $despacho = sanitize($_POST['despacho']);
    $observacoes = sanitize($_POST['observacoes']);

    try {
        $pdo->beginTransaction();

        // Verificar se documento existe e está em tramitação
        $stmt = $pdo->prepare("
            SELECT t.* FROM tramitacoes t
            WHERE t.documento_id = ? AND t.estado = 'Em Tramitação'
            ORDER BY t.data_tramitacao DESC LIMIT 1
        ");
        $stmt->execute([$documento_id]);
        $tramitacao_atual = $stmt->fetch();

        if (!$tramitacao_atual) {
            throw new Exception("Documento não encontrado ou não está em tramitação.");
        }

        // Atualizar tramitação atual como concluída
        $stmt = $pdo->prepare("
            UPDATE tramitacoes
            SET estado = 'Concluído', data_conclusao = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$tramitacao_atual['id']]);

        // Criar nova tramitação
        $stmt = $pdo->prepare("
            INSERT INTO tramitacoes (documento_id, usuario_origem, usuario_destino, despacho, observacoes)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$documento_id, $_SESSION['user_id'], $usuario_destino, $despacho, $observacoes]);

        // Registrar no histórico
        registrarHistorico($documento_id, 'Tramitação', "Documento tramitado para usuário ID: $usuario_destino");

        // Notificar usuário destino
        notificarUsuario($usuario_destino, "Novo documento tramitado para você: Documento ID $documento_id", 'info');

        $pdo->commit();
        header('Location: tramitacao.php?success=tramitacao_realizada');
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao tramitar documento: " . $e->getMessage();
    }
}

// Processar conclusão de tramitação
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['concluir_tramitacao'])) {
    $tramitacao_id = $_POST['tramitacao_id'];
    $observacoes = sanitize($_POST['observacoes_conclusao']);

    try {
        $pdo->beginTransaction();

        // Buscar tramitação
        $stmt = $pdo->prepare("SELECT * FROM tramitacoes WHERE id = ?");
        $stmt->execute([$tramitacao_id]);
        $tramitacao = $stmt->fetch();

        if (!$tramitacao) {
            throw new Exception("Tramitação não encontrada.");
        }

        // Concluir tramitação
        $stmt = $pdo->prepare("
            UPDATE tramitacoes
            SET estado = 'Concluído', data_conclusao = NOW(), observacoes = CONCAT(observacoes, '\n\nConclusão: ', ?)
            WHERE id = ?
        ");
        $stmt->execute([$observacoes, $tramitacao_id]);

        // Registrar no histórico
        registrarHistorico($tramitacao['documento_id'], 'Conclusão', 'Tramitação concluída');

        $pdo->commit();
        header('Location: tramitacao.php?success=tramitacao_concluida');
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao concluir tramitação: " . $e->getMessage();
    }
}

// Buscar documentos em tramitação
$query = "
    SELECT
        d.*,
        t.id as tramitacao_id,
        t.usuario_origem,
        t.usuario_destino,
        t.despacho,
        t.observacoes,
        t.data_tramitacao,
        u_origem.nome as nome_origem,
        u_destino.nome as nome_destino
    FROM documentos d
    JOIN tramitacoes t ON d.id = t.documento_id
    LEFT JOIN usuarios u_origem ON t.usuario_origem = u_origem.id
    LEFT JOIN usuarios u_destino ON t.usuario_destino = u_destino.id
    WHERE t.estado = 'Em Tramitação'
";

$params = [];

// Filtros
if (isset($_GET['tipo']) && !empty($_GET['tipo'])) {
    $query .= " AND d.tipo = ?";
    $params[] = $_GET['tipo'];
}

if (isset($_GET['prioridade']) && !empty($_GET['prioridade'])) {
    $query .= " AND d.prioridade = ?";
    $params[] = $_GET['prioridade'];
}

if (isset($_GET['departamento']) && !empty($_GET['departamento'])) {
    $query .= " AND u_destino.departamento = ?";
    $params[] = $_GET['departamento'];
}

// Mostrar apenas documentos destinados ao usuário atual ou criados por ele (se for gestor/admin)
if ($_SESSION['perfil'] == 'Leitor' || $_SESSION['perfil'] == 'Técnico') {
    $query .= " AND (t.usuario_destino = ? OR d.usuario_criador = ?)";
    $params[] = $_SESSION['user_id'];
    $params[] = $_SESSION['user_id'];
}

$query .= " ORDER BY t.data_tramitacao DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$tramitacoes = $stmt->fetchAll();

// Buscar usuários para tramitação
$stmt = $pdo->prepare("SELECT id, nome, departamento FROM usuarios WHERE ativo = 1 ORDER BY nome");
$stmt->execute();
$usuarios = $stmt->fetchAll();

$page_title = "Tramitação Documental";
require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Tramitação Documental</h1>
    <button class="btn btn-primary" onclick="toggleModal('modalNovaTramitacao')">Nova Tramitação</button>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-error"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success">
        <?php
        switch($_GET['success']) {
            case 'tramitacao_realizada':
                echo 'Tramitação realizada com sucesso!';
                break;
            case 'tramitacao_concluida':
                echo 'Tramitação concluída com sucesso!';
                break;
        }
        ?>
    </div>
<?php endif; ?>

<div class="filters">
    <form method="GET" class="filter-form">
        <select name="tipo">
            <option value="">Todos os tipos</option>
            <option value="Entrante" <?php echo ($_GET['tipo'] ?? '') == 'Entrante' ? 'selected' : ''; ?>>Entrante</option>
            <option value="Interno" <?php echo ($_GET['tipo'] ?? '') == 'Interno' ? 'selected' : ''; ?>>Interno</option>
        </select>

        <select name="prioridade">
            <option value="">Todas as prioridades</option>
            <option value="Baixa" <?php echo ($_GET['prioridade'] ?? '') == 'Baixa' ? 'selected' : ''; ?>>Baixa</option>
            <option value="Média" <?php echo ($_GET['prioridade'] ?? '') == 'Média' ? 'selected' : ''; ?>>Média</option>
            <option value="Alta" <?php echo ($_GET['prioridade'] ?? '') == 'Alta' ? 'selected' : ''; ?>>Alta</option>
            <option value="Urgente" <?php echo ($_GET['prioridade'] ?? '') == 'Urgente' ? 'selected' : ''; ?>>Urgente</option>
        </select>

        <select name="departamento">
            <option value="">Todos os departamentos</option>
            <?php
            $stmt = $pdo->prepare("SELECT DISTINCT departamento FROM usuarios WHERE departamento IS NOT NULL AND ativo = 1 ORDER BY departamento");
            $stmt->execute();
            $departamentos = $stmt->fetchAll();
            foreach ($departamentos as $dept):
            ?>
                <option value="<?php echo $dept['departamento']; ?>" <?php echo ($_GET['departamento'] ?? '') == $dept['departamento'] ? 'selected' : ''; ?>>
                    <?php echo $dept['departamento']; ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-secondary">Filtrar</button>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Protocolo</th>
                    <th>Assunto</th>
                    <th>Origem</th>
                    <th>Destino</th>
                    <th>Prioridade</th>
                    <th>Data Tramitação</th>
                    <th>Estado</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tramitacoes as $tram): ?>
                <tr>
                    <td><?php echo $tram['numero_protocolo']; ?></td>
                    <td><?php echo $tram['assunto']; ?></td>
                    <td><?php echo $tram['nome_origem']; ?></td>
                    <td><?php echo $tram['nome_destino']; ?></td>
                    <td><span class="badge badge-prioridade-<?php echo strtolower($tram['prioridade']); ?>"><?php echo $tram['prioridade']; ?></span></td>
                    <td><?php echo date('d/m/Y H:i', strtotime($tram['data_tramitacao'])); ?></td>
                    <td><span class="badge badge-primary">Em Tramitação</span></td>
                    <td>
                        <a href="tramitacao_detalhe.php?id=<?php echo $tram['tramitacao_id']; ?>" class="btn btn-sm btn-primary">Ver Detalhes</a>

                        <?php if ($tram['usuario_destino'] == $_SESSION['user_id'] || temPermissao('Gestor')): ?>
                            <button class="btn btn-sm btn-success" onclick="tramitarDocumento(<?php echo $tram['id']; ?>)">Tramitar</button>
                            <button class="btn btn-sm btn-secondary" onclick="concluirTramitacao(<?php echo $tram['tramitacao_id']; ?>)">Concluir</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Nova Tramitação -->
<div id="modalNovaTramitacao" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Nova Tramitação</h2>
            <button class="close" onclick="toggleModal('modalNovaTramitacao')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label for="documento_id">Documento *</label>
                    <select id="documento_id" name="documento_id" required>
                        <option value="">Selecione um documento...</option>
                        <?php
                        // Buscar documentos disponíveis para tramitação
                        $stmt = $pdo->prepare("
                            SELECT d.id, d.numero_protocolo, d.assunto
                            FROM documentos d
                            LEFT JOIN tramitacoes t ON d.id = t.documento_id AND t.estado = 'Em Tramitação'
                            WHERE t.id IS NULL OR t.usuario_destino = ?
                            ORDER BY d.data_criacao DESC
                        ");
                        $stmt->execute([$_SESSION['user_id']]);
                        $documentos_disp = $stmt->fetchAll();

                        foreach ($documentos_disp as $doc):
                        ?>
                            <option value="<?php echo $doc['id']; ?>">
                                <?php echo $doc['numero_protocolo'] . ' - ' . $doc['assunto']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="usuario_destino">Destinatário *</label>
                    <select id="usuario_destino" name="usuario_destino" required>
                        <option value="">Selecione um usuário...</option>
                        <?php foreach ($usuarios as $usuario): ?>
                            <option value="<?php echo $usuario['id']; ?>">
                                <?php echo $usuario['nome']; ?> (<?php echo $usuario['departamento'] ?: 'Sem departamento'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="despacho">Despacho *</label>
                    <textarea id="despacho" name="despacho" rows="3" required placeholder="Descreva o despacho para tramitação..."></textarea>
                </div>

                <div class="form-group">
                    <label for="observacoes">Observações</label>
                    <textarea id="observacoes" name="observacoes" rows="2" placeholder="Observações adicionais..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalNovaTramitacao')">Cancelar</button>
                <button type="submit" name="tramitar_documento" class="btn btn-primary">Tramitar Documento</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tramitar Documento -->
<div id="modalTramitarDocumento" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Tramitar Documento</h2>
            <button class="close" onclick="toggleModal('modalTramitarDocumento')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" id="tramitar_documento_id" name="documento_id">
            <div class="modal-body">
                <div class="form-group">
                    <label for="tramitar_usuario_destino">Novo Destinatário *</label>
                    <select id="tramitar_usuario_destino" name="usuario_destino" required>
                        <option value="">Selecione um usuário...</option>
                        <?php foreach ($usuarios as $usuario): ?>
                            <option value="<?php echo $usuario['id']; ?>">
                                <?php echo $usuario['nome']; ?> (<?php echo $usuario['departamento'] ?: 'Sem departamento'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tramitar_despacho">Despacho *</label>
                    <textarea id="tramitar_despacho" name="despacho" rows="3" required placeholder="Descreva o despacho para tramitação..."></textarea>
                </div>

                <div class="form-group">
                    <label for="tramitar_observacoes">Observações</label>
                    <textarea id="tramitar_observacoes" name="observacoes" rows="2" placeholder="Observações adicionais..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalTramitarDocumento')">Cancelar</button>
                <button type="submit" name="tramitar_documento" class="btn btn-primary">Tramitar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Concluir Tramitação -->
<div id="modalConcluirTramitacao" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Concluir Tramitação</h2>
            <button class="close" onclick="toggleModal('modalConcluirTramitacao')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" id="concluir_tramitacao_id" name="tramitacao_id">
            <div class="modal-body">
                <div class="form-group">
                    <label for="observacoes_conclusao">Observações da Conclusão</label>
                    <textarea id="observacoes_conclusao" name="observacoes_conclusao" rows="3" placeholder="Descreva como a tramitação foi concluída..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalConcluirTramitacao')">Cancelar</button>
                <button type="submit" name="concluir_tramitacao" class="btn btn-primary">Concluir</button>
            </div>
        </form>
    </div>
</div>

<script>
// Funções JavaScript para modais
function tramitarDocumento(documentoId) {
    document.getElementById('tramitar_documento_id').value = documentoId;
    toggleModal('modalTramitarDocumento');
}

function concluirTramitacao(tramitacaoId) {
    document.getElementById('concluir_tramitacao_id').value = tramitacaoId;
    toggleModal('modalConcluirTramitacao');
}
</script>

<?php require_once 'includes/footer.php'; ?>
