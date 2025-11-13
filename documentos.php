<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/header.php';

checkPermission('Técnico');

// Processar formulário de novo documento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar_documento'])) {
    $numero_protocolo = $_POST['numero_protocolo'];
    $tipo = $_POST['tipo'];
    $remetente = $_POST['remetente'];
    $assunto = $_POST['assunto'];
    $descricao = $_POST['descricao'];
    $categoria = $_POST['categoria'];
    $prioridade = $_POST['prioridade'];
    $prazo = $_POST['prazo'];
    
    // Upload de anexo
    $anexo = null;
    if (isset($_FILES['anexo']) && $_FILES['anexo']['error'] === 0) {
        $extensao = pathinfo($_FILES['anexo']['name'], PATHINFO_EXTENSION);
        $anexo = 'doc_' . time() . '.' . $extensao;
        move_uploaded_file($_FILES['anexo']['tmp_name'], 'uploads/' . $anexo);
    }
    
    try {
        $pdo->beginTransaction();
        
        // Inserir documento
        $stmt = $pdo->prepare("
            INSERT INTO documentos (numero_protocolo, tipo, remetente, assunto, descricao, categoria, prioridade, prazo, anexo, usuario_criador)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$numero_protocolo, $tipo, $remetente, $assunto, $descricao, $categoria, $prioridade, $prazo, $anexo, $_SESSION['user_id']]);
        
        $documento_id = $pdo->lastInsertId();
        
        // Registrar no histórico
        $stmt = $pdo->prepare("
            INSERT INTO historico (documento_id, usuario_id, acao, descricao)
            VALUES (?, ?, 'Criação', 'Documento criado')
        ");
        $stmt->execute([$documento_id, $_SESSION['user_id']]);
        
        $pdo->commit();
        header('Location: documentos.php?success=documento_criado');
        exit();
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao criar documento: " . $e->getMessage();
    }
}

// Buscar documentos
$query = "SELECT d.*, u.nome as criador FROM documentos d LEFT JOIN usuarios u ON d.usuario_criador = u.id WHERE 1=1";
$params = [];

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $query .= " AND (d.numero_protocolo LIKE ? OR d.assunto LIKE ? OR d.remetente LIKE ?)";
    $search_term = '%' . $_GET['search'] . '%';
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
}

if (isset($_GET['tipo']) && !empty($_GET['tipo'])) {
    $query .= " AND d.tipo = ?";
    $params[] = $_GET['tipo'];
}

$query .= " ORDER BY d.data_criacao DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$documentos = $stmt->fetchAll();
?>

<div class="page-header">
    <h1>Gestão de Documentos</h1>
    <button class="btn btn-primary" onclick="toggleModal('modalNovoDocumento')">Novo Documento</button>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-error"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success">Documento criado com sucesso!</div>
<?php endif; ?>

<div class="card">
    <div class="filters">
        <form method="GET" class="filter-form">
            <input type="text" name="search" placeholder="Buscar..." value="<?php echo $_GET['search'] ?? ''; ?>">
            <select name="tipo">
                <option value="">Todos os tipos</option>
                <option value="Entrante" <?php echo ($_GET['tipo'] ?? '') == 'Entrante' ? 'selected' : ''; ?>>Entrante</option>
                <option value="Interno" <?php echo ($_GET['tipo'] ?? '') == 'Interno' ? 'selected' : ''; ?>>Interno</option>
            </select>
            <button type="submit" class="btn btn-secondary">Filtrar</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Protocolo</th>
                    <th>Tipo</th>
                    <th>Assunto</th>
                    <th>Remetente</th>
                    <th>Prioridade</th>
                    <th>Data</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($documentos as $doc): ?>
                <tr>
                    <td><?php echo $doc['numero_protocolo']; ?></td>
                    <td><span class="badge badge-<?php echo $doc['tipo'] == 'Entrante' ? 'primary' : 'secondary'; ?>"><?php echo $doc['tipo']; ?></span></td>
                    <td><?php echo $doc['assunto']; ?></td>
                    <td><?php echo $doc['remetente']; ?></td>
                    <td><span class="badge badge-prioridade-<?php echo strtolower($doc['prioridade']); ?>"><?php echo $doc['prioridade']; ?></span></td>
                    <td><?php echo date('d/m/Y', strtotime($doc['data_criacao'])); ?></td>
                    <td>
                        <a href="documentos_detalhe.php?id=<?php echo $doc['id']; ?>" class="btn btn-sm btn-primary">Ver</a>
                        <?php if ($_SESSION['perfil'] == 'Administrador' || $doc['usuario_criador'] == $_SESSION['user_id']): ?>
                            <a href="documentos.php?acao=editar&id=<?php echo $doc['id']; ?>" class="btn btn-sm btn-secondary">Editar</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Novo Documento -->
<div id="modalNovoDocumento" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Novo Documento</h2>
            <button class="close" onclick="toggleModal('modalNovoDocumento')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="numero_protocolo">Nº Protocolo *</label>
                        <input type="text" id="numero_protocolo" name="numero_protocolo" required>
                    </div>
                    <div class="form-group">
                        <label for="tipo">Tipo *</label>
                        <select id="tipo" name="tipo" required>
                            <option value="Entrante">Entrante</option>
                            <option value="Interno">Interno</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="remetente">Remetente</label>
                    <input type="text" id="remetente" name="remetente">
                </div>
                
                <div class="form-group">
                    <label for="assunto">Assunto *</label>
                    <input type="text" id="assunto" name="assunto" required>
                </div>
                
                <div class="form-group">
                    <label for="descricao">Descrição</label>
                    <textarea id="descricao" name="descricao" rows="3"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="categoria">Categoria</label>
                        <input type="text" id="categoria" name="categoria">
                    </div>
                    <div class="form-group">
                        <label for="prioridade">Prioridade</label>
                        <select id="prioridade" name="prioridade">
                            <option value="Baixa">Baixa</option>
                            <option value="Média" selected>Média</option>
                            <option value="Alta">Alta</option>
                            <option value="Urgente">Urgente</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="prazo">Prazo</label>
                        <input type="date" id="prazo" name="prazo">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="anexo">Anexo</label>
                    <input type="file" id="anexo" name="anexo" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalNovoDocumento')">Cancelar</button>
                <button type="submit" name="criar_documento" class="btn btn-primary">Criar Documento</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>