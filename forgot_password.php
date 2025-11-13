<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/email_functions.php';

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');

    if (empty($email)) {
        $message = "Por favor, informe o email.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Email inválido.";
        $message_type = "error";
    } else {
        // Verificar se o email existe
        $stmt = $pdo->prepare("SELECT id, nome FROM usuarios WHERE email = ? AND ativo = 1");
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if ($usuario) {
            // Gerar token de reset
            $reset_token = bin2hex(random_bytes(32));
            $reset_expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Salvar token no banco
            $stmt = $pdo->prepare("
                UPDATE usuarios
                SET reset_token = ?, reset_expires = ?
                WHERE id = ?
            ");
            $stmt->execute([$reset_token, $reset_expires, $usuario['id']]);

            // Preparar link de reset
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $reset_link = "{$protocol}://{$host}/sgdi/reset_password.php?token={$reset_token}";

            // Enviar email
            $assunto = "SGDI - Recuperação de Senha";
            $mensagem = getEmailTemplateResetPassword($usuario, $reset_link);

            if (enviarEmail($email, $assunto, $mensagem)) {
                $message = "Um email com instruções para redefinir sua senha foi enviado para <strong>{$email}</strong>.";
                $message_type = "success";
            } else {
                $message = "Erro ao enviar email. Tente novamente mais tarde.";
                $message_type = "error";
            }
        } else {
            // Não revelar se o email existe ou não por segurança
            $message = "Se o email estiver cadastrado no sistema, você receberá instruções para redefinir sua senha.";
            $message_type = "info";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SGDI - Esqueci Minha Senha</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-header">
            <h1>Sistema de Gestão Documental</h1>
            <p>Recuperação de Senha</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="login-form">
            <div class="form-group">
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required placeholder="Digite seu email cadastrado">
            </div>

            <button type="submit" class="btn btn-primary">Enviar Instruções</button>
        </form>

        <div class="login-footer">
            <p><a href="login.php">Voltar ao Login</a></p>
            <p>Problemas com o acesso? Contacte o administrador.</p>
        </div>
    </div>
</body>
</html>
