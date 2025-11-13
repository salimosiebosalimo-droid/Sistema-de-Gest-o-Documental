<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/header.php';

checkPermission('Gestor');

// Buscar estatísticas gerais
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM documentos");
$stmt->execute();
$total_documentos = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM documentos WHERE tipo = 'Entrante'");
$stmt->execute();
$documentos_entrantes = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM documentos WHERE tipo = 'Interno'");
$stmt->execute();
$documentos_internos = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tramitacoes WHERE estado = 'Em Tramitação'");
$stmt->execute();
$tramitacoes_ativas = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM arquivo WHERE data_eliminacao IS NULL");
$stmt->execute();
$documentos_arquivados = $stmt->fetch()['total'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM usuarios WHERE ativo = 1");
$stmt->execute();
$total_usuarios = $stmt->fetch()['total'];

// Buscar documentos por prioridade
$stmt = $pdo->prepare("
    SELECT prioridade, COUNT(*) as quantidade
    FROM documentos
    GROUP BY prioridade
    ORDER BY FIELD(prioridade, 'Urgente', 'Alta', 'Média', 'Baixa')
");
$stmt->execute();
$documentos_por_prioridade = $stmt->fetchAll();

// Buscar tramitações por mês (últimos 12 meses)
$stmt = $pdo->prepare("
    SELECT
        DATE_FORMAT(data_tramitacao, '%Y-%m') as mes,
        COUNT(*) as quantidade
    FROM tramitacoes
    WHERE data_tramitacao >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(data_tramitacao, '%Y-%m')
    ORDER BY mes
");
$stmt->execute();
$tramitacoes_por_mes = $stmt->fetchAll();

// Buscar documentos por departamento
$stmt = $pdo->prepare("
    SELECT
        u.departamento,
        COUNT(d.id) as quantidade
    FROM documentos d
    JOIN usuarios u ON d.usuario_criador = u.id
    WHERE u.departamento IS NOT NULL
    GROUP BY u.departamento
    ORDER BY quantidade DESC
");
$stmt->execute();
$documentos_por_departamento = $stmt->fetchAll();

// Processar filtros para relatórios detalhados
$filtros = [
    'data_inicio' => $_GET['data_inicio'] ?? date('Y-m-01'),
    'data_fim' => $_GET['data_fim'] ?? date('Y-m-t'),
    'tipo' => $_GET['tipo'] ?? '',
    'prioridade' => $_GET['prioridade'] ?? '',
    'departamento' => $_GET['departamento'] ?? '',
    'usuario' => $_GET['usuario'] ?? ''
];

// Relatório de documentos
$query_documentos = "
    SELECT
        d.*,
        u.nome as criador_nome,
        u.departamento as criador_departamento
    FROM documentos d
    LEFT JOIN usuarios u ON d.usuario_criador = u.id
    WHERE d.data_criacao BETWEEN ? AND ?
";

$params_documentos = [$filtros['data_inicio'] . ' 00:00:00', $filtros['data_fim'] . ' 23:59:59'];

if (!empty($filtros['tipo'])) {
    $query_documentos .= " AND d.tipo = ?";
    $params_documentos[] = $filtros['tipo'];
}

if (!empty($filtros['prioridade'])) {
    $query_documentos .= " AND d.prioridade = ?";
    $params_documentos[] = $filtros['prioridade'];
}

if (!empty($filtros['departamento'])) {
    $query_documentos .= " AND u.departamento = ?";
    $params_documentos[] = $filtros['departamento'];
}

if (!empty($filtros['usuario'])) {
    $query_documentos .= " AND d.usuario_criador = ?";
    $params_documentos[] = $filtros['usuario'];
}

$query_documentos .= " ORDER BY d.data_criacao DESC";

$stmt = $pdo->prepare($query_documentos);
$stmt->execute($params_documentos);
$relatorio_documentos = $stmt->fetchAll();

// Relatório de tramitações
$query_tramitacoes = "
    SELECT
        t.*,
        d.numero_protocolo,
        d.assunto,
        d.tipo as documento_tipo,
        u_origem.nome as origem_nome,
        u_destino.nome as destino_nome
    FROM tramitacoes t
    JOIN documentos d ON t.documento_id = d.id
    LEFT JOIN usuarios u_origem ON t.usuario_origem = u_origem.id
    LEFT JOIN usuarios u_destino ON t.usuario_destino = u_destino.id
    WHERE t.data_tramitacao BETWEEN ? AND ?
";

$params_tramitacoes = [$filtros['data_inicio'] . ' 00:00:00', $filtros['data_fim'] . ' 23:59:59'];

if (!empty($filtros['tipo'])) {
    $query_tramitacoes .= " AND d.tipo = ?";
    $params_tramitacoes[] = $filtros['tipo'];
}

if (!empty($filtros['departamento'])) {
    $query_tramitacoes .= " AND (u_origem.departamento = ? OR u_destino.departamento = ?)";
    $params_tramitacoes[] = $filtros['departamento'];
    $params_tramitacoes[] = $filtros['departamento'];
}

$query_tramitacoes .= " ORDER BY t.data_tramitacao DESC";

$stmt = $pdo->prepare($query_tramitacoes);
$stmt->execute($params_tramitacoes);
$relatorio_tramitacoes = $stmt->fetchAll();

// Buscar usuários para filtros
$stmt = $pdo->prepare("SELECT id, nome, departamento FROM usuarios WHERE ativo = 1 ORDER BY nome");
$stmt->execute();
$usuarios_filtro = $stmt->fetchAll();

// Buscar departamentos para filtros
$stmt = $pdo->prepare("SELECT DISTINCT departamento FROM usuarios WHERE departamento IS NOT NULL AND ativo = 1 ORDER BY departamento");
$stmt->execute();
$departamentos_filtro = $stmt->fetchAll();

$page_title = "Relatórios e Estatísticas";
require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Relatórios e Estatísticas</h1>
    <div class="page-actions">
        <button class="btn btn-primary" onclick="showTab('dashboard')">Dashboard</button>
        <button class="btn btn-secondary" onclick="showTab('relatorios')">Relatórios Detalhados</button>
    </div>
</div>

<!-- Abas -->
<div class="tabs">
    <!-- Dashboard -->
    <div class="tab-content" id="tab-dashboard">
        <h2>Dashboard de Estatísticas</h2>

        <!-- Cards de Estatísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_documentos; ?></div>
                <div class="stat-label">Total de Documentos</div>
            </div>

            <div class="stat-card">
                <div class="stat-number"><?php echo $documentos_entrantes; ?></div>
                <div class="stat-label">Documentos Entrantes</div>
            </div>

            <div class="stat-card">
                <div class="stat-number"><?php echo $documentos_internos; ?></div>
                <div class="stat-label">Documentos Internos</div>
            </div>

            <div class="stat-card">
                <div class="stat-number"><?php echo $tramitacoes_ativas; ?></div>
                <div class="stat-label">Tramitações Ativas</div>
            </div>

            <div class="stat-card">
                <div class="stat-number"><?php echo $documentos_arquivados; ?></div>
                <div class="stat-label">Documentos Arquivados</div>
            </div>

            <div class="stat-card">
                <div class="stat-number"><?php echo $total_usuarios; ?></div>
                <div class="stat-label">Usuários Ativos</div>
            </div>
        </div>

        <!-- Gráficos -->
        <div class="charts-grid">
            <!-- Documentos por Prioridade -->
            <div class="card">
                <div class="card-header">
                    <h3>Documentos por Prioridade</h3>
                </div>
                <div class="card-body">
                    <canvas id="chartPrioridade" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Tramitações por Mês -->
            <div class="card">
                <div class="card-header">
                    <h3>Tramitações por Mês</h3>
                </div>
                <div class="card-body">
                    <canvas id="chartTramitacoes" width="400" height="200"></canvas>
                </div>
            </div>

            <!-- Documentos por Departamento -->
            <div class="card">
                <div class="card-header">
                    <h3>Documentos por Departamento</h3>
                </div>
                <div class="card-body">
                    <canvas id="chartDepartamentos" width="400" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Relatórios Detalhados -->
    <div class="tab-content" id="tab-relatorios" style="display: none;">
        <h2>Relatórios Detalhados</h2>

        <!-- Filtros -->
        <div class="filters">
            <form method="GET" class="filter-form">
                <input type="hidden" name="tab" value="relatorios">

                <div class="form-row">
                    <div class="form-group">
                        <label>Data Início</label>
                        <input type="date" name="data_inicio" value="<?php echo $filtros['data_inicio']; ?>">
                    </div>

                    <div class="form-group">
                        <label>Data Fim</label>
                        <input type="date" name="data_fim" value="<?php echo $filtros['data_fim']; ?>">
                    </div>

                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo">
                            <option value="">Todos</option>
                            <option value="Entrante" <?php echo $filtros['tipo'] == 'Entrante' ? 'selected' : ''; ?>>Entrante</option>
                            <option value="Interno" <?php echo $filtros['tipo'] == 'Interno' ? 'selected' : ''; ?>>Interno</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Prioridade</label>
                        <select name="prioridade">
                            <option value="">Todas</option>
                            <option value="Baixa" <?php echo $filtros['prioridade'] == 'Baixa' ? 'selected' : ''; ?>>Baixa</option>
                            <option value="Média" <?php echo $filtros['prioridade'] == 'Média' ? 'selected' : ''; ?>>Média</option>
                            <option value="Alta" <?php echo $filtros['prioridade'] == 'Alta' ? 'selected' : ''; ?>>Alta</option>
                            <option value="Urgente" <?php echo $filtros['prioridade'] == 'Urgente' ? 'selected' : ''; ?>>Urgente</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Departamento</label>
                        <select name="departamento">
                            <option value="">Todos</option>
                            <?php foreach ($departamentos_filtro as $dept): ?>
                                <option value="<?php echo $dept['departamento']; ?>" <?php echo $filtros['departamento'] == $dept['departamento'] ? 'selected' : ''; ?>>
                                    <?php echo $dept['departamento']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Usuário</label>
                        <select name="usuario">
                            <option value="">Todos</option>
                            <?php foreach ($usuarios_filtro as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo $filtros['usuario'] == $user['id'] ? 'selected' : ''; ?>>
                                    <?php echo $user['nome']; ?> (<?php echo $user['departamento'] ?: 'Sem departamento'; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-primary">Filtrar</button>
                        <button type="button" onclick="exportToPDF()" class="btn btn-secondary">Exportar PDF</button>
                        <button type="button" onclick="exportToExcel()" class="btn btn-secondary">Exportar Excel</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Relatório de Documentos -->
        <div class="card">
            <div class="card-header">
                <h3>Relatório de Documentos</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Assunto</th>
                                <th>Tipo</th>
                                <th>Prioridade</th>
                                <th>Criador</th>
                                <th>Departamento</th>
                                <th>Data Criação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($relatorio_documentos as $doc): ?>
                            <tr>
                                <td><?php echo $doc['numero_protocolo']; ?></td>
                                <td><?php echo $doc['assunto']; ?></td>
                                <td><span class="badge badge-<?php echo $doc['tipo'] == 'Entrante' ? 'primary' : 'secondary'; ?>"><?php echo $doc['tipo']; ?></span></td>
                                <td><span class="badge badge-prioridade-<?php echo strtolower($doc['prioridade']); ?>"><?php echo $doc['prioridade']; ?></span></td>
                                <td><?php echo $doc['criador_nome']; ?></td>
                                <td><?php echo $doc['criador_departamento']; ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($doc['data_criacao'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Relatório de Tramitações -->
        <div class="card">
            <div class="card-header">
                <h3>Relatório de Tramitações</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Assunto</th>
                                <th>Origem</th>
                                <th>Destino</th>
                                <th>Estado</th>
                                <th>Data Tramitação</th>
                                <th>Data Conclusão</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($relatorio_tramitacoes as $tram): ?>
                            <tr>
                                <td><?php echo $tram['numero_protocolo']; ?></td>
                                <td><?php echo $tram['assunto']; ?></td>
                                <td><?php echo $tram['origem_nome']; ?></td>
                                <td><?php echo $tram['destino_nome']; ?></td>
                                <td><span class="badge badge-<?php echo $tram['estado'] == 'Em Tramitação' ? 'primary' : 'success'; ?>"><?php echo $tram['estado']; ?></span></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($tram['data_tramitacao'])); ?></td>
                                <td><?php echo $tram['data_conclusao'] ? date('d/m/Y H:i', strtotime($tram['data_conclusao'])) : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="vendor/chartjs/chart.js/dist/chart.umd.js"></script>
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
    const activeTab = urlParams.get('tab') || 'dashboard';
    showTab(activeTab);

    // Inicializar gráficos
    initCharts();
});

// Inicializar gráficos
async function initCharts() {
    try {
        // Carregar dados via API
        const [prioridadeData, tramitacoesData, departamentosData] = await Promise.all([
            fetch('api/chart_data.php?action=prioridade').then(r => r.json()),
            fetch('api/chart_data.php?action=tramitacoes_mes').then(r => r.json()),
            fetch('api/chart_data.php?action=departamentos').then(r => r.json())
        ]);

        // Gráfico de prioridades
        const ctxPrioridade = document.getElementById('chartPrioridade');
        if (ctxPrioridade && prioridadeData.success) {
            new Chart(ctxPrioridade, {
                type: 'pie',
                data: {
                    labels: prioridadeData.labels,
                    datasets: [{
                        data: prioridadeData.data,
                        backgroundColor: prioridadeData.colors
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }

        // Gráfico de tramitações por mês
        const ctxTramitacoes = document.getElementById('chartTramitacoes');
        if (ctxTramitacoes && tramitacoesData.success) {
            new Chart(ctxTramitacoes, {
                type: 'line',
                data: {
                    labels: tramitacoesData.labels,
                    datasets: [{
                        label: 'Tramitações',
                        data: tramitacoesData.data,
                        borderColor: '#3498db',
                        backgroundColor: 'rgba(52, 152, 219, 0.1)',
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        // Gráfico de documentos por departamento
        const ctxDepartamentos = document.getElementById('chartDepartamentos');
        if (ctxDepartamentos && departamentosData.success) {
            new Chart(ctxDepartamentos, {
                type: 'bar',
                data: {
                    labels: departamentosData.labels,
                    datasets: [{
                        label: 'Documentos',
                        data: departamentosData.data,
                        backgroundColor: '#9b59b6'
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }
    } catch (error) {
        console.error('Erro ao carregar dados dos gráficos:', error);
    }
}

// Funções de exportação
function exportToPDF() {
    // Preparar dados para exportação
    $preparedData = prepareReportData($relatorio_documentos, 'documentos');
    exportToPDF($preparedData, 'Relatório de Documentos - SGDI');
}

function exportToExcel() {
    // Preparar dados para exportação
    $preparedData = prepareReportData($relatorio_documentos, 'documentos');
    exportToExcel($preparedData, 'Relatório de Documentos - SGDI');
}
</script>

<style>
.charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
    gap: 20px;
    margin-top: 30px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-align: center;
}

.stat-number {
    font-size: 2.5em;
    font-weight: bold;
    color: #3498db;
    margin: 10px 0;
}

.stat-label {
    color: #666;
    font-size: 0.9em;
}
</style>

<?php require_once 'includes/footer.php'; ?>
