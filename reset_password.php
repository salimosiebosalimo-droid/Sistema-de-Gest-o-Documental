<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/email_functions.php';

$message = '';
$message_type = '';
$token_valid = false;
$usuario = null;

if (isset($_GET['token'])) {
    $token = sanitize($_GET['token']);

    // Verificar se o token é válido
    $stmt = $pdo->prepare("
        SELECT * FROM usuarios
        WHERE reset_token = ? AND reset_expires > NOW() AND ativo = 1
    ");
    $stmt->execute([$token]);
    $usuario = $stmt->fetch();

    if ($usuario) {
        $token_valid = true;
    } else {
        $message = "Token inválido ou expirado.";
        $message_type = "error";
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = sanitize($_POST['token']);
    $nova_senha = $_POST['nova_senha'];
    $confirmar_senha = $_POST['confirmar_senha'];

    // Verificar token novamente
    $stmt = $pdo->prepare("
        SELECT * FROM usuarios
        WHERE reset_token = ? AND reset_expires > NOW() AND ativo = 1
    ");
    $stmt->execute([$token]);
    $usuario = $stmt->fetch();

    if (!$usuario) {
        $message = "Token inválido ou expirado.";
        $message_type = "error";
    } elseif (empty($nova_senha) || strlen($nova_senha) < 6) {
        $message = "A senha deve ter pelo menos 6 caracteres.";
        $message_type = "error";
    } elseif ($nova_senha !== $confirmar_senha) {
        $message = "As senhas não coincidem.";
        $message_type = "error";
    } else {
        // Atualizar senha e limpar token
        $senha_hash = md5($nova_senha);
        $stmt = $pdo->prepare("
            UPDATE usuarios
            SET senha = ?, reset_token = NULL, reset_expires = NULL
            WHERE id = ?
        ");
        $stmt->execute([$senha_hash, $usuario['id']]);

        $message = "Senha redefinida com sucesso! Você pode fazer login agora.";
        $message_type = "success";
        $token_valid = false;

        // Registrar histórico
        registrarHistorico(0, 'senha_redefinida', "Senha redefinida via recuperação para usuário {$usuario['email']}");
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SGDI - Redefinir Senha</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-header">
            <h1>Sistema de Gestão Documental</h1>
            <p>Redefinir Senha</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($token_valid && $usuario): ?>
            <form method="POST" class="login-form">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="form-group">
                    <label for="nova_senha">Nova Senha:</label>
                    <input type="password" id="nova_senha" name="nova_senha" required minlength="6">
                </div>

                <div class="form-group">
                    <label for="confirmar_senha">Confirmar Nova Senha:</label>
                    <input type="password" id="confirmar_senha" name="confirmar_senha" required minlength="6">
                </div>

                <button type="submit" class="btn btn-primary">Redefinir Senha</button>
            </form>
        <?php elseif ($message_type !== 'success'): ?>
            <div class="alert alert-info">
                <p>Link inválido ou expirado.</p>
                <p><a href="forgot_password.php">Solicitar novo link de recuperação</a></p>
            </div>
        <?php endif; ?>

        <div class="login-footer">
            <p><a href="login.php">Voltar ao Login</a></p>
            <p>Problemas com o acesso? Contacte o administrador.</p>
        </div>
    </div>
</body>
</html>
