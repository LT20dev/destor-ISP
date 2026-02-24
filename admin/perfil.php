<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$user_id = $_SESSION['user_id'];

// Processar atualizações
if($_SERVER['REQUEST_METHOD'] === 'POST') {
    if(isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if($action === 'update_profile') {
            $nome = sanitizar($_POST['nome']);
            $email = sanitizar($_POST['email']);
            $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
            
            try {
                $stmt = $db->prepare("
                    UPDATE usuarios 
                    SET nome = :nome, email = :email, telefone = :telefone 
                    WHERE id = :id
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':telefone', $telefone);
                $stmt->bindParam(':id', $user_id);
                $stmt->execute();
                
                // Atualizar sessão
                $_SESSION['user_nome'] = $nome;
                $_SESSION['user_email'] = $email;
                
                $_SESSION['success'] = 'Perfil atualizado com sucesso!';
                
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar perfil: ' . $e->getMessage();
                error_log("Erro ao atualizar perfil: " . $e->getMessage());
            }
            
        } elseif($action === 'change_password') {
            $senha_atual = $_POST['senha_atual'];
            $nova_senha = $_POST['nova_senha'];
            $confirmar_senha = $_POST['confirmar_senha'];
            
            if(empty($senha_atual) || empty($nova_senha) || empty($confirmar_senha)) {
                $_SESSION['error'] = 'Todos os campos de senha são obrigatórios';
            } elseif($nova_senha !== $confirmar_senha) {
                $_SESSION['error'] = 'As senhas não coincidem';
            } elseif(strlen($nova_senha) < 6) {
                $_SESSION['error'] = 'A nova senha deve ter pelo menos 6 caracteres';
            } else {
                // Verificar senha atual
                $stmt = $db->prepare("SELECT senha FROM usuarios WHERE id = :id");
                $stmt->bindParam(':id', $user_id);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if(password_verify($senha_atual, $user['senha'])) {
                    $nova_senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
                    
                    try {
                        $stmt = $db->prepare("
                            UPDATE usuarios 
                            SET senha = :senha 
                            WHERE id = :id
                        ");
                        $stmt->bindParam(':senha', $nova_senha_hash);
                        $stmt->bindParam(':id', $user_id);
                        $stmt->execute();
                        
                        $_SESSION['success'] = 'Senha alterada com sucesso! Por favor, faça login novamente.';
                        // Forçar logout após alteração de senha
                        session_destroy();
                        header('Location: ../index.php');
                        exit();
                        
                    } catch(PDOException $e) {
                        $_SESSION['error'] = 'Erro ao alterar senha: ' . $e->getMessage();
                        error_log("Erro ao alterar senha: " . $e->getMessage());
                    }
                } else {
                    $_SESSION['error'] = 'Senha atual incorreta';
                }
            }
        }
    }
}

// Obter dados do usuário
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = :id");
$stmt->bindParam(':id', $user_id);
$stmt->execute();
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-user-circle"></i> Meu Perfil</h1>
            <a href="dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar ao Dashboard
            </a>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <div class="dashboard-grid">
            <!-- Informações do Perfil -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-info-circle"></i> Informações do Perfil</h3>
                </div>
                <div class="card-body">
                    <div class="profile-avatar">
                        <div class="avatar">
                            <?php echo strtoupper(substr($usuario['nome'], 0, 2)); ?>
                        </div>
                        <div class="avatar-info">
                            <h4><?php echo htmlspecialchars($usuario['nome']); ?></h4>
                            <p class="text-muted"><?php echo ucfirst($usuario['tipo']); ?></p>
                            <p class="text-muted"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($usuario['email']); ?></p>
                            <p class="text-muted"><i class="fas fa-phone"></i> <?php echo formatarTelefone($usuario['telefone']); ?></p>
                        </div>
                    </div>
                    
                    <div class="profile-stats">
                        <div class="stat-item">
                            <i class="fas fa-calendar"></i>
                            <div>
                                <small>Membro desde</small>
                                <strong><?php echo date('d/m/Y', strtotime($usuario['data_cadastro'])); ?></strong>
                            </div>
                        </div>
                        <div class="stat-item">
                            <i class="fas fa-clock"></i>
                            <div>
                                <small>Último login</small>
                                <strong><?php echo $usuario['ultimo_login'] ? date('d/m/Y H:i', strtotime($usuario['ultimo_login'])) : 'Primeiro acesso'; ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Atualizar Perfil -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-edit"></i> Atualizar Perfil</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-group">
                            <label>Nome Completo *</label>
                            <input type="text" name="nome" value="<?php echo htmlspecialchars($usuario['nome']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Email *</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($usuario['email']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Telefone *</label>
                            <input type="text" name="telefone" class="phone-mask" value="<?php echo formatarTelefone($usuario['telefone']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>CPF</label>
                            <input type="text" value="<?php echo formatarCPF($usuario['cpf']); ?>" disabled>
                            <small class="text-muted">CPF não pode ser alterado</small>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-save"></i> Atualizar Perfil
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Alterar Senha -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-lock"></i> Alterar Senha</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="change_password">
                        
                        <div class="form-group">
                            <label>Senha Atual *</label>
                            <input type="password" name="senha_atual" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Nova Senha *</label>
                            <input type="password" name="nova_senha" minlength="6" required>
                            <small class="text-muted">Mínimo de 6 caracteres</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Confirmar Nova Senha *</label>
                            <input type="password" name="confirmar_senha" minlength="6" required>
                        </div>
                        
                        <button type="submit" class="btn btn-warning btn-block">
                            <i class="fas fa-key"></i> Alterar Senha
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Preferências de Notificação -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-bell"></i> Preferências de Notificação</h3>
                </div>
                <div class="card-body">
                    <div class="notification-preferences">
                        <div class="preference-item">
                            <label class="switch">
                                <input type="checkbox" checked>
                                <span class="slider"></span>
                            </label>
                            <div class="preference-info">
                                <h4>Notificações de Faturas</h4>
                                <p>Receber alertas sobre faturas vencidas</p>
                            </div>
                        </div>
                        
                        <div class="preference-item">
                            <label class="switch">
                                <input type="checkbox" checked>
                                <span class="slider"></span>
                            </label>
                            <div class="preference-info">
                                <h4>Ordens de Serviço</h4>
                                <p>Notificações sobre novas OS e atualizações</p>
                            </div>
                        </div>
                        
                        <div class="preference-item">
                            <label class="switch">
                                <input type="checkbox" checked>
                                <span class="slider"></span>
                            </label>
                            <div class="preference-info">
                                <h4>Estoque Baixo</h4>
                                <p>Alertas quando materiais estão com estoque baixo</p>
                            </div>
                        </div>
                        
                        <div class="preference-item">
                            <label class="switch">
                                <input type="checkbox">
                                <span class="slider"></span>
                            </label>
                            <div class="preference-info">
                                <h4>Relatórios Diários</h4>
                                <p>Receber resumo diário por email</p>
                            </div>
                        </div>
                        
                        <button class="btn btn-info btn-block" disabled>
                            <i class="fas fa-save"></i> Salvar Preferências
                        </button>
                        <small class="text-muted" style="display: block; margin-top: 10px; text-align: center;">
                            Funcionalidade em desenvolvimento
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script>
        // Switch toggle functionality
        document.querySelectorAll('.switch input').forEach(switchEl => {
            switchEl.addEventListener('change', function() {
                // This would save the preference via AJAX in a real implementation
                console.log('Preference changed:', this.checked);
            });
        });
    </script>
    
    <style>
        .profile-avatar {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            padding: 1.5rem;
            background: #f9fafb;
            border-radius: 12px;
            margin-bottom: 1.5rem;
        }
        
        .avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        
        .avatar-info h4 {
            margin: 0 0 0.5rem 0;
            color: #1f2937;
        }
        
        .avatar-info p {
            margin: 0.25rem 0;
            font-size: 0.95rem;
        }
        
        .text-muted {
            color: #6b7280 !important;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e5e7eb;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem;
            background: white;
            border-radius: 8px;
            border-left: 3px solid #667eea;
        }
        
        .stat-item i {
            font-size: 1.5rem;
            color: #667eea;
            min-width: 30px;
        }
        
        .stat-item div small {
            display: block;
            color: #6b7280;
            font-size: 0.85rem;
        }
        
        .stat-item div strong {
            display: block;
            color: #1f2937;
            font-size: 1.1rem;
            margin-top: 0.25rem;
        }
        
        .notification-preferences {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .preference-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: #f9fafb;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .preference-item:hover {
            background: #f3f4f6;
            transform: translateX(5px);
        }
        
        .preference-info h4 {
            margin: 0 0 0.25rem 0;
            color: #1f2937;
            font-size: 1rem;
        }
        
        .preference-info p {
            margin: 0;
            color: #6b7280;
            font-size: 0.9rem;
        }
        
        /* Switch Toggle */
        .switch {
            position: relative;
            display: inline-block;
            width: 52px;
            height: 28px;
        }
        
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }
        
        .slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .slider {
            background-color: #667eea;
        }
        
        input:checked + .slider:before {
            transform: translateX(24px);
        }
    </style>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>