<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/header.php';

checkPermission('Técnico');

// Processar arquivamento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['arquivar_documento'])) {
    $documento_id = $_POST['documento_id'];
    $classificacao_id = $_POST['classificacao_id'];
    $tipo_arquivo = $_POST['tipo_arquivo'];
    $observacoes = sanitize($_POST['observacoes_arquivo']);

    try {
        $pdo->beginTransaction();

        // Verificar se documento pode ser arquivado (todas tramitações concluídas)
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as tramitacoes_pendentes
            FROM tramitacoes
            WHERE documento_id = ? AND estado = 'Em Tramitação'
        ");
        $stmt->execute([$documento_id]);
        $result = $stmt->fetch();

        if ($result['tramitacoes_pendentes'] > 0) {
            throw new Exception("Não é possível arquivar documento com tramitações pendentes.");
        }

        // Arquivar documento
        $stmt = $pdo->prepare("
            INSERT INTO arquivo (documento_id, classificacao_id, tipo_arquivo, observacoes)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$documento_id, $classificacao_id, $tipo_arquivo, $observacoes]);

        // Atualizar estado das tramitações para 'Arquivado'
        $stmt = $pdo->prepare("
            UPDATE tramitacoes
            SET estado = 'Arquivado'
            WHERE documento_id = ? AND estado = 'Concluído'
        ");
        $stmt->execute([$documento_id]);

        // Registrar no histórico
        registrarHistorico($documento_id, 'Arquivamento', "Documento arquivado como $tipo_arquivo");

        $pdo->commit();
        header('Location: arquivo.php?success=documento_arquivado');
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao arquivar documento: " . $e->getMessage();
    }
}

// Processar eliminação de documento arquivado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_documento'])) {
    $arquivo_id = $_POST['arquivo_id'];
    $justificativa = sanitize($_POST['justificativa_eliminacao']);

    try {
        $pdo->beginTransaction();

        // Buscar informações do arquivo
        $stmt = $pdo->prepare("
            SELECT a.*, d.numero_protocolo
            FROM arquivo a
            JOIN documentos d ON a.documento_id = d.id
            WHERE a.id = ?
        ");
        $stmt->execute([$arquivo_id]);
        $arquivo = $stmt->fetch();

        if (!$arquivo) {
            throw new Exception("Arquivo não encontrado.");
        }

        // Verificar se pode ser eliminado (temporalidade atingida)
        $stmt = $pdo->prepare("
            SELECT pc.temporalidade_ativa, pc.temporalidade_inativa
            FROM plano_classificacao pc
            WHERE pc.id = ?
        ");
        $stmt->execute([$arquivo['classificacao_id']]);
        $classificacao = $stmt->fetch();

        $data_arquivamento = new DateTime($arquivo['data_arquivamento']);
        $hoje = new DateTime();

        $anos_arquivado = $data_arquivamento->diff($hoje)->y;
        $temporalidade_requerida = $arquivo['tipo_arquivo'] == 'Ativo' ? $classificacao['temporalidade_ativa'] : $classificacao['temporalidade_inativa'];

        if ($anos_arquivado < $temporalidade_requerida) {
            throw new Exception("Temporalidade não atingida. Documento deve permanecer arquivado por mais " . ($temporalidade_requerida - $anos_arquivado) . " anos.");
        }

        // Registrar eliminação
        $stmt = $pdo->prepare("
            UPDATE arquivo
            SET data_eliminacao = NOW(), observacoes = CONCAT(observacoes, '\n\nEliminação: ', ?)
            WHERE id = ?
        ");
        $stmt->execute([$justificativa, $arquivo_id]);

        // Registrar no histórico
        registrarHistorico($arquivo['documento_id'], 'Eliminação', "Documento eliminado: $justificativa");

        $pdo->commit();
        header('Location: arquivo.php?success=documento_eliminado');
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao eliminar documento: " . $e->getMessage();
    }
}

// Buscar documentos para arquivar
$query_arquivar = "
    SELECT d.*, u.nome as criador
    FROM documentos d
    LEFT JOIN usuarios u ON d.usuario_criador = u.id
    WHERE d.id NOT IN (SELECT documento_id FROM arquivo)
    AND d.id NOT IN (
        SELECT documento_id FROM tramitacoes WHERE estado = 'Em Tramitação'
    )
";

$params_arquivar = [];

if (isset($_GET['search_arquivar']) && !empty($_GET['search_arquivar'])) {
    $query_arquivar .= " AND (d.numero_protocolo LIKE ? OR d.assunto LIKE ?)";
    $search_term = '%' . $_GET['search_arquivar'] . '%';
    $params_arquivar = array_merge($params_arquivar, [$search_term, $search_term]);
}

$query_arquivar .= " ORDER BY d.data_criacao DESC";

$stmt = $pdo->prepare($query_arquivar);
$stmt->execute($params_arquivar);
$documentos_para_arquivar = $stmt->fetchAll();

// Buscar documentos arquivados
$query_arquivados = "
    SELECT
        a.*,
        d.numero_protocolo,
        d.assunto,
        d.tipo,
        pc.nome as classificacao_nome,
        pc.temporalidade_ativa,
        pc.temporalidade_inativa,
        u.nome as criador
    FROM arquivo a
    JOIN documentos d ON a.documento_id = d.id
    LEFT JOIN plano_classificacao pc ON a.classificacao_id = pc.id
    LEFT JOIN usuarios u ON d.usuario_criador = u.id
    WHERE a.data_eliminacao IS NULL
";

$params_arquivados = [];

if (isset($_GET['tipo_arquivo']) && !empty($_GET['tipo_arquivo'])) {
    $query_arquivados .= " AND a.tipo_arquivo = ?";
    $params_arquivados[] = $_GET['tipo_arquivo'];
}

if (isset($_GET['classificacao']) && !empty($_GET['classificacao'])) {
    $query_arquivados .= " AND a.classificacao_id = ?";
    $params_arquivados[] = $_GET['classificacao'];
}

if (isset($_GET['search_arquivado']) && !empty($_GET['search_arquivado'])) {
    $query_arquivados .= " AND (d.numero_protocolo LIKE ? OR d.assunto LIKE ?)";
    $search_term = '%' . $_GET['search_arquivado'] . '%';
    $params_arquivados = array_merge($params_arquivados, [$search_term, $search_term]);
}

$query_arquivados .= " ORDER BY a.data_arquivamento DESC";

$stmt = $pdo->prepare($query_arquivados);
$stmt->execute($params_arquivados);
$documentos_arquivados = $stmt->fetchAll();

// Buscar classificações
$stmt = $pdo->prepare("SELECT * FROM plano_classificacao ORDER BY nome");
$stmt->execute();
$classificacoes = $stmt->fetchAll();

$page_title = "Arquivo e Preservação";
require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Arquivo e Preservação</h1>
    <div class="page-actions">
        <button class="btn btn-primary" onclick="showTab('arquivar')">Arquivar Documentos</button>
        <button class="btn btn-secondary" onclick="showTab('arquivados')">Documentos Arquivados</button>
    </div>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-error"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success">
        <?php
        switch($_GET['success']) {
            case 'documento_arquivado':
                echo 'Documento arquivado com sucesso!';
                break;
            case 'documento_eliminado':
                echo 'Documento eliminado com sucesso!';
                break;
        }
        ?>
    </div>
<?php endif; ?>

<!-- Abas -->
<div class="tabs">
    <div class="tab-content" id="tab-arquivar">
        <h2>Documentos para Arquivar</h2>

        <div class="filters">
            <form method="GET" class="filter-form">
                <input type="hidden" name="tab" value="arquivar">
                <input type="text" name="search_arquivar" placeholder="Buscar protocolo ou assunto..." value="<?php echo $_GET['search_arquivar'] ?? ''; ?>">
                <button type="submit" class="btn btn-secondary">Buscar</button>
            </form>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Protocolo</th>
                            <th>Assunto</th>
                            <th>Tipo</th>
                            <th>Criador</th>
                            <th>Data Criação</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documentos_para_arquivar as $doc): ?>
                        <tr>
                            <td><?php echo $doc['numero_protocolo']; ?></td>
                            <td><?php echo $doc['assunto']; ?></td>
                            <td><span class="badge badge-<?php echo $doc['tipo'] == 'Entrante' ? 'primary' : 'secondary'; ?>"><?php echo $doc['tipo']; ?></span></td>
                            <td><?php echo $doc['criador']; ?></td>
                            <td><?php echo date('d/m/Y', strtotime($doc['data_criacao'])); ?></td>
                            <td>
                                <button class="btn btn-sm btn-success" onclick="arquivarDocumento(<?php echo $doc['id']; ?>)">Arquivar</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-content" id="tab-arquivados" style="display: none;">
        <h2>Documentos Arquivados</h2>

        <div class="filters">
            <form method="GET" class="filter-form">
                <input type="hidden" name="tab" value="arquivados">
                <input type="text" name="search_arquivado" placeholder="Buscar protocolo ou assunto..." value="<?php echo $_GET['search_arquivado'] ?? ''; ?>">

                <select name="tipo_arquivo">
                    <option value="">Todos os tipos</option>
                    <option value="Ativo" <?php echo ($_GET['tipo_arquivo'] ?? '') == 'Ativo' ? 'selected' : ''; ?>>Arquivo Ativo</option>
                    <option value="Inativo" <?php echo ($_GET['tipo_arquivo'] ?? '') == 'Inativo' ? 'selected' : ''; ?>>Arquivo Inativo</option>
                </select>

                <select name="classificacao">
                    <option value="">Todas as classificações</option>
                    <?php foreach ($classificacoes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo ($_GET['classificacao'] ?? '') == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo $class['nome']; ?>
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
                            <th>Classificação</th>
                            <th>Tipo Arquivo</th>
                            <th>Data Arquivamento</th>
                            <th>Temporalidade</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documentos_arquivados as $doc): ?>
                        <?php
                            $data_arquivamento = new DateTime($doc['data_arquivamento']);
                            $hoje = new DateTime();
                            $anos_arquivado = $data_arquivamento->diff($hoje)->y;
                            $temporalidade = $doc['tipo_arquivo'] == 'Ativo' ? $doc['temporalidade_ativa'] : $doc['temporalidade_inativa'];
                            $pode_eliminar = $anos_arquivado >= $temporalidade;
                        ?>
                        <tr>
                            <td><?php echo $doc['numero_protocolo']; ?></td>
                            <td><?php echo $doc['assunto']; ?></td>
                            <td><?php echo $doc['classificacao_nome']; ?></td>
                            <td><span class="badge badge-<?php echo $doc['tipo_arquivo'] == 'Ativo' ? 'success' : 'warning'; ?>"><?php echo $doc['tipo_arquivo']; ?></span></td>
                            <td><?php echo date('d/m/Y', strtotime($doc['data_arquivamento'])); ?></td>
                            <td>
                                <?php echo $anos_arquivado; ?>/<?php echo $temporalidade; ?> anos
                                <?php if ($pode_eliminar): ?>
                                    <span class="badge badge-success">Pode eliminar</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Aguardar</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="arquivo_detalhe.php?id=<?php echo $doc['id']; ?>" class="btn btn-sm btn-primary">Ver Detalhes</a>
                                <?php if ($pode_eliminar && temPermissao('Administrador')): ?>
                                    <button class="btn btn-sm btn-danger" onclick="eliminarDocumento(<?php echo $doc['id']; ?>)">Eliminar</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Arquivar Documento -->
<div id="modalArquivarDocumento" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Arquivar Documento</h2>
            <button class="close" onclick="toggleModal('modalArquivarDocumento')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" id="arquivar_documento_id" name="documento_id">
            <div class="modal-body">
                <div class="form-group">
                    <label for="classificacao_id">Classificação *</label>
                    <select id="classificacao_id" name="classificacao_id" required>
                        <option value="">Selecione uma classificação...</option>
                        <?php foreach ($classificacoes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo $class['codigo'] . ' - ' . $class['nome']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tipo_arquivo">Tipo de Arquivo *</label>
                    <select id="tipo_arquivo" name="tipo_arquivo" required>
                        <option value="Ativo">Arquivo Ativo</option>
                        <option value="Inativo">Arquivo Inativo</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="observacoes_arquivo">Observações</label>
                    <textarea id="observacoes_arquivo" name="observacoes_arquivo" rows="3" placeholder="Observações sobre o arquivamento..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalArquivarDocumento')">Cancelar</button>
                <button type="submit" name="arquivar_documento" class="btn btn-primary">Arquivar Documento</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Eliminar Documento -->
<div id="modalEliminarDocumento" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Eliminar Documento</h2>
            <button class="close" onclick="toggleModal('modalEliminarDocumento')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" id="eliminar_arquivo_id" name="arquivo_id">
            <div class="modal-body">
                <div class="alert alert-warning">
                    <strong>Atenção:</strong> Esta ação é irreversível. O documento será marcado como eliminado e não poderá ser recuperado.
                </div>

                <div class="form-group">
                    <label for="justificativa_eliminacao">Justificativa da Eliminação *</label>
                    <textarea id="justificativa_eliminacao" name="justificativa_eliminacao" rows="3" required placeholder="Justifique a eliminação do documento..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalEliminarDocumento')">Cancelar</button>
                <button type="submit" name="eliminar_documento" class="btn btn-danger">Confirmar Eliminação</button>
            </div>
        </form>
    </div>
</div>

<script>
// Funções para abas
function showTab(tabName) {
    const tabs = document.querySelectorAll('.tab-content');
    tabs.forEach(tab => tab.style.display = 'none');

    const activeTab = document.getElementById('tab-' + tabName);
    if (activeTab) {
        activeTab.style.display = 'block';
    }

    // Atualizar URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);
}

// Mostrar aba baseada na URL
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const activeTab = urlParams.get('tab') || 'arquivar';
    showTab(activeTab);
});

// Funções para modais
function arquivarDocumento(documentoId) {
    document.getElementById('arquivar_documento_id').value = documentoId;
    toggleModal('modalArquivarDocumento');
}

function eliminarDocumento(arquivoId) {
    document.getElementById('eliminar_arquivo_id').value = arquivoId;
    toggleModal('modalEliminarDocumento');
}
</script>

<?php require_once 'includes/footer.php'; ?>
