<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);

// Processar login
if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';
    $tipo = $_POST['tipo'] ?? null;
    
    if($auth->login($email, $senha, $tipo)) {
        switch($_SESSION['user_tipo']) {
            case 'admin':
                header("Location: admin/dashboard.php");
                break;
            case 'tecnico':
                header("Location: tecnico/dashboard.php");
                break;
            case 'cliente':
                header("Location: cliente/dashboard.php");
                break;
        }
        exit();
    } else {
        $error = "Email ou senha inválidos!";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Provedor Gestor</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-header">
                <h1>Provedor Gestor</h1>
                <p>Sistema de Gestão Completo</p>
            </div>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required autofocus>
                </div>
                
                <div class="form-group">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" required>
                </div>
                
                <div class="form-group">
                    <label for="tipo">Tipo de Acesso</label>
                    <select id="tipo" name="tipo" required>
                        <option value="">Selecione</option>
                        <option value="admin">Administrador</option>
                        <option value="tecnico">Técnico</option>
                        <option value="cliente">Cliente</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Entrar</button>
            </form>
            
            <div class="login-footer">
                <p>© 2026 Provedor LT20. Todos os direitos reservados.</p>
            </div>
        </div>
    </div>
    
    <script src="assets/js/login.js"></script>
</body>
</html>