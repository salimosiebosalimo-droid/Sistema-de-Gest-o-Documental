<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/header.php';

checkPermission('Leitor');

// Estatísticas para o dashboard
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_documentos,
        SUM(CASE WHEN estado = 'Em Tramitação' THEN 1 ELSE 0 END) as em_tramitacao,
        SUM(CASE WHEN estado = 'Concluído' THEN 1 ELSE 0 END) as concluidos,
        SUM(CASE WHEN estado = 'Arquivado' THEN 1 ELSE 0 END) as arquivados
    FROM tramitacoes 
    WHERE data_conclusao IS NULL OR estado = 'Em Tramitação'
");
$stmt->execute();
$stats = $stmt->fetch();

// Documentos pendentes do usuário atual
$stmt = $pdo->prepare("
    SELECT d.*, t.data_tramitacao 
    FROM documentos d 
    JOIN tramitacoes t ON d.id = t.documento_id 
    WHERE t.usuario_destino = ? AND t.estado = 'Em Tramitação'
    ORDER BY t.data_tramitacao DESC 
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$pendentes = $stmt->fetchAll();
?>

<div class="dashboard">
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total de Documentos</h3>
            <div class="stat-number"><?php echo $stats['total_documentos']; ?></div>
        </div>
        
        <div class="stat-card">
            <h3>Em Tramitação</h3>
            <div class="stat-number"><?php echo $stats['em_tramitacao']; ?></div>
        </div>
        
        <div class="stat-card">
            <h3>Concluídos</h3>
            <div class="stat-number"><?php echo $stats['concluidos']; ?></div>
        </div>
        
        <div class="stat-card">
            <h3>Arquivados</h3>
            <div class="stat-number"><?php echo $stats['arquivados']; ?></div>
        </div>
    </div>

    <div class="dashboard-content">
        <div class="card">
            <h2>Documentos Pendentes</h2>
            <?php if (count($pendentes) > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Assunto</th>
                                <th>Data</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendentes as $doc): ?>
                            <tr>
                                <td><?php echo $doc['numero_protocolo']; ?></td>
                                <td><?php echo $doc['assunto']; ?></td>
                                <td><?php echo date('d/m/Y', strtotime($doc['data_tramitacao'])); ?></td>
                                <td>
                                    <a href="tramitacao.php?acao=visualizar&id=<?php echo $doc['id']; ?>" class="btn btn-sm btn-primary">Ver</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>Não existem documentos pendentes.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>