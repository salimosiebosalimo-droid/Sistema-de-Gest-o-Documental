<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/header.php';

checkPermission('Leitor');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: dashboard.php?error=documento_nao_encontrado');
    exit();
}

$documento_id = $_GET['id'];

// Buscar documento
$stmt = $pdo->prepare("
    SELECT d.*, u.nome as criador_nome
    FROM documentos d
    JOIN usuarios u ON d.usuario_criador = u.id
    WHERE d.id = ?
");
$stmt->execute([$documento_id]);
$documento = $stmt->fetch();

if (!$documento) {
    header('Location: dashboard.php?error=documento_nao_encontrado');
    exit();
}

// Buscar tramitações do documento
$stmt = $pdo->prepare("
    SELECT t.*, uo.nome as origem_nome, ud.nome as destino_nome
    FROM tramitacoes t
    JOIN usuarios uo ON t.usuario_origem = uo.id
    JOIN usuarios ud ON t.usuario_destino = ud.id
    WHERE t.documento_id = ?
    ORDER BY t.data_tramitacao DESC
");
$stmt->execute([$documento_id]);
$tramitacoes = $stmt->fetchAll();

// Buscar histórico do documento
$stmt = $pdo->prepare("
    SELECT h.*, u.nome as usuario_nome
    FROM historico h
    JOIN usuarios u ON h.usuario_id = u.id
    WHERE h.documento_id = ?
    ORDER BY h.data_acao DESC
");
$stmt->execute([$documento_id]);
$historico = $stmt->fetchAll();

$page_title = 'Detalhes do Documento - ' . $documento['numero_protocolo'];
?>

<div class="documento-detalhe">
    <div class="card">
        <div class="card-header">
            <h2><?php echo $documento['numero_protocolo']; ?> - <?php echo $documento['assunto']; ?></h2>
            <div class="documento-actions">
                <a href="tramitacao.php?acao=nova&id=<?php echo $documento['id']; ?>" class="btn btn-primary">Nova Tramitação</a>
                <a href="documentos.php" class="btn btn-secondary">Voltar</a>
            </div>
        </div>

        <div class="documento-info">
            <div class="info-grid">
                <div class="info-item">
                    <label>Tipo:</label>
                    <span><?php echo $documento['tipo']; ?></span>
                </div>

                <div class="info-item">
                    <label>Remetente:</label>
                    <span><?php echo $documento['remetente'] ?: 'N/A'; ?></span>
                </div>

                <div class="info-item">
                    <label>Categoria:</label>
                    <span><?php echo $documento['categoria'] ?: 'N/A'; ?></span>
                </div>

                <div class="info-item">
                    <label>Prioridade:</label>
                    <span class="priority-<?php echo strtolower($documento['prioridade']); ?>"><?php echo $documento['prioridade']; ?></span>
                </div>

                <div class="info-item">
                    <label>Data de Criação:</label>
                    <span><?php echo formatarData($documento['data_criacao']); ?></span>
                </div>

                <div class="info-item">
                    <label>Criado por:</label>
                    <span><?php echo $documento['criador_nome']; ?></span>
                </div>

                <?php if ($documento['prazo']): ?>
                <div class="info-item">
                    <label>Prazo:</label>
                    <span><?php echo formatarData($documento['prazo'], 'd/m/Y'); ?></span>
                </div>
                <?php endif; ?>

                <?php if ($documento['anexo']): ?>
                <div class="info-item">
                    <label>Anexo:</label>
                    <span><a href="uploads/<?php echo $documento['anexo']; ?>" target="_blank">Ver Anexo</a></span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($documento['descricao']): ?>
            <div class="documento-descricao">
                <label>Descrição:</label>
                <p><?php echo nl2br($documento['descricao']); ?></p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <h3>Tramitações</h3>
        <?php if (count($tramitacoes) > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>De</th>
                            <th>Para</th>
                            <th>Estado</th>
                            <th>Despacho</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tramitacoes as $tramitacao): ?>
                        <tr>
                            <td><?php echo formatarData($tramitacao['data_tramitacao']); ?></td>
                            <td><?php echo $tramitacao['origem_nome']; ?></td>
                            <td><?php echo $tramitacao['destino_nome']; ?></td>
                            <td><span class="status-<?php echo strtolower(str_replace(' ', '-', $tramitacao['estado'])); ?>"><?php echo $tramitacao['estado']; ?></span></td>
                            <td><?php echo $tramitacao['despacho'] ?: 'N/A'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p>Nenhuma tramitação encontrada.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3>Histórico</h3>
        <?php if (count($historico) > 0): ?>
            <div class="timeline">
                <?php foreach ($historico as $acao): ?>
                <div class="timeline-item">
                    <div class="timeline-date"><?php echo formatarData($acao['data_acao']); ?></div>
                    <div class="timeline-content">
                        <strong><?php echo $acao['acao']; ?></strong> por <?php echo $acao['usuario_nome']; ?>
                        <?php if ($acao['descricao']): ?>
                        <p><?php echo $acao['descricao']; ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p>Nenhum histórico encontrado.</p>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
