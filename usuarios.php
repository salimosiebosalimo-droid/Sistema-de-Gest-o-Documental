<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

checkPermission('Administrador');

// Processar ações de usuário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['criar_usuario'])) {
        $nome = sanitize($_POST['nome']);
        $email = sanitize($_POST['email']);
        $senha = md5($_POST['senha']);
        $perfil = $_POST['perfil'];
        $departamento = sanitize($_POST['departamento']);

        try {
            $stmt = $pdo->prepare("
                INSERT INTO usuarios (nome, email, senha, perfil, departamento)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$nome, $email, $senha, $perfil, $departamento]);

            // Registrar histórico
            $user_id = $pdo->lastInsertId();
            registrarHistorico(0, 'usuario_criado', "Usuário {$nome} ({$email}) criado");

            header('Location: usuarios.php?success=usuario_criado');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao criar usuário: " . $e->getMessage();
        }
    } elseif (isset($_POST['editar_usuario'])) {
        $user_id = $_POST['user_id'];
        $nome = sanitize($_POST['nome']);
        $email = sanitize($_POST['email']);
        $perfil = $_POST['perfil'];
        $departamento = sanitize($_POST['departamento']);
        $ativo = isset($_POST['ativo']) ? 1 : 0;

        try {
            $stmt = $pdo->prepare("
                UPDATE usuarios
                SET nome = ?, email = ?, perfil = ?, departamento = ?, ativo = ?
                WHERE id = ?
            ");
            $stmt->execute([$nome, $email, $perfil, $departamento, $ativo, $user_id]);

            registrarHistorico(0, 'usuario_editado', "Usuário {$nome} ({$email}) editado");

            header('Location: usuarios.php?success=usuario_editado');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao editar usuário: " . $e->getMessage();
        }
    } elseif (isset($_POST['toggle_status'])) {
        $user_id = $_POST['user_id'];

        try {
            $stmt = $pdo->prepare("UPDATE usuarios SET ativo = NOT ativo WHERE id = ?");
            $stmt->execute([$user_id]);

            $stmt = $pdo->prepare("SELECT nome, ativo FROM usuarios WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            $acao = $user['ativo'] ? 'usuario_ativado' : 'usuario_desativado';
            registrarHistorico(0, $acao, "Usuário {$user['nome']} " . ($user['ativo'] ? 'ativado' : 'desativado'));

            header('Location: usuarios.php?success=status_alterado');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao alterar status: " . $e->getMessage();
        }
    } elseif (isset($_POST['resetar_senha'])) {
        $user_id = $_POST['user_id'];
        $nova_senha = md5('123456'); // Senha padrão

        try {
            $stmt = $pdo->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
            $stmt->execute([$nova_senha, $user_id]);

            $stmt = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            registrarHistorico(0, 'senha_resetada', "Senha do usuário {$user['nome']} resetada");

            header('Location: usuarios.php?success=senha_resetada');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao resetar senha: " . $e->getMessage();
        }
    }
}

// Buscar usuários
$stmt = $pdo->prepare("SELECT * FROM usuarios ORDER BY nome");
$stmt->execute();
$usuarios = $stmt->fetchAll();

$page_title = "Gestão de Usuários";
require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Gestão de Usuários</h1>
    <button class="btn btn-primary" onclick="toggleModal('modalNovoUsuario')">Novo Usuário</button>
</div>

<?php if (isset($error)): ?>
    <div class="alert alert-error"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success">Usuário criado com sucesso!</div>
<?php endif; ?>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Perfil</th>
                    <th>Departamento</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $usuario): ?>
                <tr>
                    <td><?php echo $usuario['nome']; ?></td>
                    <td><?php echo $usuario['email']; ?></td>
                    <td>
                        <span class="badge badge-<?php echo strtolower($usuario['perfil']); ?>">
                            <?php echo $usuario['perfil']; ?>
                        </span>
                    </td>
                    <td><?php echo $usuario['departamento']; ?></td>
                    <td>
                        <span class="badge badge-<?php echo $usuario['ativo'] ? 'success' : 'error'; ?>">
                            <?php echo $usuario['ativo'] ? 'Ativo' : 'Inativo'; ?>
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-secondary" onclick="editarUsuario(<?php echo $usuario['id']; ?>)">Editar</button>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="user_id" value="<?php echo $usuario['id']; ?>">
                            <button type="submit" name="toggle_status" class="btn btn-sm <?php echo $usuario['ativo'] ? 'btn-warning' : 'btn-success'; ?>" onclick="return confirm('<?php echo $usuario['ativo'] ? 'Desativar' : 'Ativar'; ?> este usuário?')">
                                <?php echo $usuario['ativo'] ? 'Desativar' : 'Ativar'; ?>
                            </button>
                        </form>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="user_id" value="<?php echo $usuario['id']; ?>">
                            <button type="submit" name="resetar_senha" class="btn btn-sm btn-info" onclick="return confirm('Resetar senha para 123456?')">Reset Senha</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Novo Usuário -->
<div id="modalNovoUsuario" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Novo Usuário</h2>
            <button class="close" onclick="toggleModal('modalNovoUsuario')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="form-group">
                    <label for="nome">Nome Completo *</label>
                    <input type="text" id="nome" name="nome" required>
                </div>
                
                <div class="form-group">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" required>
                </div>
                
                <div class="form-group">
                    <label for="senha">Senha *</label>
                    <input type="password" id="senha" name="senha" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="perfil">Perfil *</label>
                        <select id="perfil" name="perfil" required>
                            <option value="Leitor">Leitor</option>
                            <option value="Técnico">Técnico</option>
                            <option value="Gestor">Gestor</option>
                            <option value="Administrador">Administrador</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="departamento">Departamento</label>
                        <input type="text" id="departamento" name="departamento">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalNovoUsuario')">Cancelar</button>
                <button type="submit" name="criar_usuario" class="btn btn-primary">Criar Usuário</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Editar Usuário -->
<div id="modalEditarUsuario" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Editar Usuário</h2>
            <button class="close" onclick="toggleModal('modalEditarUsuario')">&times;</button>
        </div>
        <form method="POST" id="formEditarUsuario">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-body">
                <div class="form-group">
                    <label for="edit_nome">Nome Completo *</label>
                    <input type="text" id="edit_nome" name="nome" required>
                </div>

                <div class="form-group">
                    <label for="edit_email">Email *</label>
                    <input type="email" id="edit_email" name="email" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_perfil">Perfil *</label>
                        <select id="edit_perfil" name="perfil" required>
                            <option value="Leitor">Leitor</option>
                            <option value="Técnico">Técnico</option>
                            <option value="Gestor">Gestor</option>
                            <option value="Administrador">Administrador</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="edit_departamento">Departamento</label>
                        <input type="text" id="edit_departamento" name="departamento">
                    </div>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="edit_ativo" name="ativo" checked>
                        Usuário Ativo
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="toggleModal('modalEditarUsuario')">Cancelar</button>
                <button type="submit" name="editar_usuario" class="btn btn-primary">Salvar Alterações</button>
            </div>
        </form>
    </div>
</div>

<script>
function editarUsuario(userId) {
    // Buscar dados do usuário via AJAX
    fetch('api/get_usuario.php?id=' + userId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const user = data.usuario;
                document.getElementById('edit_user_id').value = user.id;
                document.getElementById('edit_nome').value = user.nome;
                document.getElementById('edit_email').value = user.email;
                document.getElementById('edit_perfil').value = user.perfil;
                document.getElementById('edit_departamento').value = user.departamento;
                document.getElementById('edit_ativo').checked = user.ativo == 1;
                toggleModal('modalEditarUsuario');
            } else {
                alert('Erro ao carregar dados do usuário');
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            alert('Erro ao carregar dados do usuário');
        });
}
</script>

<?php require_once 'includes/footer.php'; ?>
