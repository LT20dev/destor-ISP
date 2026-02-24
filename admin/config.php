<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// Processar salvamento de configurações
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'save_config') {
        $configs_to_save = [
            'mikrotik_host' => $_POST['mikrotik_host'] ?? '',
            'mikrotik_user' => $_POST['mikrotik_user'] ?? '',
            'mikrotik_password' => $_POST['mikrotik_password'] ?? '',
            'mikrotik_api_token' => $_POST['mikrotik_api_token'] ?? '',
            'asaas_api_key' => $_POST['asaas_api_key'] ?? '',
            'efi_client_id' => $_POST['efi_client_id'] ?? '',
            'efi_client_secret' => $_POST['efi_client_secret'] ?? '',
            'webhook_secret' => $_POST['webhook_secret'] ?? '',
            'whatsapp_token' => $_POST['whatsapp_token'] ?? '',
            'whatsapp_phone_id' => $_POST['whatsapp_phone_id'] ?? '',
            'email_smtp_host' => $_POST['email_smtp_host'] ?? '',
            'email_smtp_port' => $_POST['email_smtp_port'] ?? '',
            'email_username' => $_POST['email_username'] ?? '',
            'email_password' => $_POST['email_password'] ?? '',
            'empresa_nome' => $_POST['empresa_nome'] ?? 'Provedor LT20',
            'empresa_cnpj' => $_POST['empresa_cnpj'] ?? '',
            'empresa_endereco' => $_POST['empresa_endereco'] ?? '',
            'empresa_telefone' => $_POST['empresa_telefone'] ?? '',
            'empresa_email' => $_POST['empresa_email'] ?? '',
            'dias_vencimento' => $_POST['dias_vencimento'] ?? '10',
            'taxa_multa' => $_POST['taxa_multa'] ?? '2.00',
            'taxa_juros' => $_POST['taxa_juros'] ?? '1.00',
            'plano_padrao' => $_POST['plano_padrao'] ?? ''
        ];
        
        try {
            $db->beginTransaction();
            
            foreach($configs_to_save as $chave => $valor) {
                $stmt = $db->prepare("
                    INSERT INTO configuracoes (chave, valor) 
                    VALUES (:chave, :valor)
                    ON DUPLICATE KEY UPDATE valor = :valor
                ");
                $stmt->bindParam(':chave', $chave);
                $stmt->bindParam(':valor', $valor);
                $stmt->execute();
            }
            
            $db->commit();
            $_SESSION['success'] = 'Configurações salvas com sucesso!';
            
        } catch(PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = 'Erro ao salvar configurações: ' . $e->getMessage();
            error_log("Erro ao salvar configurações: " . $e->getMessage());
        }
        
        header('Location: config.php');
        exit();
    }
}

// Obter todas as configurações
$stmt = $db->query("SELECT chave, valor FROM configuracoes");
$configs_db = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Obter planos para seleção
$stmt = $db->query("SELECT id, nome FROM planos WHERE status = 'ativo' ORDER BY preco ASC");
$planos = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-cog"></i> Configurações do Sistema</h1>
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
        
        <div class="tabs">
            <button class="tab-btn active" onclick="showTab('geral')">
                <i class="fas fa-building"></i> Geral
            </button>
            <button class="tab-btn" onclick="showTab('mikrotik')">
                <i class="fas fa-network-wired"></i> Mikrotik
            </button>
            <button class="tab-btn" onclick="showTab('pagamento')">
                <i class="fas fa-credit-card"></i> Pagamento
            </button>
            <button class="tab-btn" onclick="showTab('comunicacao')">
                <i class="fas fa-comments"></i> Comunicação
            </button>
            <button class="tab-btn" onclick="showTab('email')">
                <i class="fas fa-envelope"></i> Email
            </button>
        </div>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="save_config">
            
            <!-- Configurações Gerais -->
            <div id="geral-tab" class="tab-content active">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-info-circle"></i> Informações da Empresa</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Nome da Empresa *</label>
                                <input type="text" name="empresa_nome" value="<?php echo $configs_db['empresa_nome'] ?? 'Provedor LT20'; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>CNPJ</label>
                                <input type="text" name="empresa_cnpj" class="cnpj-mask" value="<?php echo $configs_db['empresa_cnpj'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Endereço</label>
                                <input type="text" name="empresa_endereco" value="<?php echo $configs_db['empresa_endereco'] ?? ''; ?>">
                            </div>
                            <div class="form-group">
                                <label>Telefone</label>
                                <input type="text" name="empresa_telefone" class="phone-mask" value="<?php echo $configs_db['empresa_telefone'] ?? ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Email de Contato</label>
                            <input type="email" name="empresa_email" value="<?php echo $configs_db['empresa_email'] ?? ''; ?>">
                        </div>
                    </div>
                </div>
                
                <div class="card" style="margin-top: 1.5rem;">
                    <div class="card-header">
                        <h3><i class="fas fa-file-invoice-dollar"></i> Configurações Financeiras</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Dias para Vencimento</label>
                                <input type="number" name="dias_vencimento" value="<?php echo $configs_db['dias_vencimento'] ?? '10'; ?>" min="1" max="60">
                                <small class="text-muted">Dias após a data de emissão para vencimento da fatura</small>
                            </div>
                            <div class="form-group">
                                <label>Plano Padrão</label>
                                <select name="plano_padrao">
                                    <option value="">Nenhum</option>
                                    <?php foreach($planos as $plano): ?>
                                        <option value="<?php echo $plano['id']; ?>" <?php echo ($configs_db['plano_padrao'] ?? '') == $plano['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($plano['nome']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Plano sugerido para novos clientes</small>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Taxa de Multa (%)</label>
                                <input type="number" name="taxa_multa" step="0.01" value="<?php echo $configs_db['taxa_multa'] ?? '2.00'; ?>">
                                <small class="text-muted">Multa por atraso no pagamento</small>
                            </div>
                            <div class="form-group">
                                <label>Juros Mensal (%)</label>
                                <input type="number" name="taxa_juros" step="0.01" value="<?php echo $configs_db['taxa_juros'] ?? '1.00'; ?>">
                                <small class="text-muted">Juros mensais sobre valor em atraso</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Configurações Mikrotik -->
            <div id="mikrotik-tab" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-server"></i> Configurações do Mikrotik</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>Atenção:</strong> Certifique-se de que a API do Mikrotik está habilitada e que o IP do servidor está autorizado.
                        </div>
                        
                        <div class="form-group">
                            <label>Host/IP do Mikrotik *</label>
                            <input type="text" name="mikrotik_host" value="<?php echo $configs_db['mikrotik_host'] ?? ''; ?>" placeholder="192.168.88.1" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Usuário API *</label>
                            <input type="text" name="mikrotik_user" value="<?php echo $configs_db['mikrotik_user'] ?? ''; ?>" placeholder="admin" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Senha API *</label>
                            <input type="password" name="mikrotik_password" value="<?php echo $configs_db['mikrotik_password'] ?? ''; ?>" placeholder="••••••••" required>
                            <small class="text-muted">Recomendado: criar um usuário específico para API com permissões limitadas</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Token da API de Monitoramento</label>
                            <input type="text" name="mikrotik_api_token" value="<?php echo $configs_db['mikrotik_api_token'] ?? ''; ?>" placeholder="Opcional, protege a URL da API de monitoramento">
                            <small class="text-muted">Se definido, a API api/mikrotik/monitoramento.php exigirá ?token=valor</small>
                        </div>
                        
                        <div class="alert alert-info" style="margin-top: 1rem;">
                            <strong>Exemplo de URL:</strong><br>
                            https://seu-dominio.com/api/mikrotik/monitoramento.php?action=status&amp;token=SEU_TOKEN
                        </div>
                        
                        <div class="form-check" style="margin-top: 1rem;">
                            <input type="checkbox" id="testConnection">
                            <label for="testConnection">Testar conexão após salvar</label>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Configurações de Pagamento -->
            <div id="pagamento-tab" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-credit-card"></i> Gateway Asaas</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Importante:</strong> Obtenha sua API Key em: <a href="https://www.asaas.com/api" target="_blank" style="color: #c2410c; text-decoration: underline;">asaas.com/api</a>
                        </div>
                        
                        <div class="form-group">
                            <label>API Key Asaas *</label>
                            <input type="password" name="asaas_api_key" value="<?php echo $configs_db['asaas_api_key'] ?? ''; ?>" placeholder="Insira sua API Key">
                            <small class="text-muted">Chave de API para integração com Asaas</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Segredo do Webhook de Pagamento</label>
                            <input type="password" name="webhook_secret" value="<?php echo $configs_db['webhook_secret'] ?? ''; ?>" placeholder="Segredo compartilhado com os gateways">
                            <small class="text-muted">Se definido, o webhook api/pagamento/webhook.php exigirá o parâmetro secret na URL</small>
                        </div>
                        
                        <div class="alert alert-info" style="margin-top: 1rem;">
                            <strong>Exemplos de URL do webhook:</strong><br>
                            Asaas: https://seu-dominio.com/api/pagamento/webhook.php?gateway=asaas&amp;secret=SEU_SEGREDO<br>
                            Efí: https://seu-dominio.com/api/pagamento/webhook.php?gateway=efi&amp;secret=SEU_SEGREDO
                        </div>
                    </div>
                </div>
                
                <div class="card" style="margin-top: 1.5rem;">
                    <div class="card-header">
                        <h3><i class="fas fa-credit-card"></i> Gateway Efí Bank</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Importante:</strong> Obtenha Client ID e Client Secret em: <a href="https://dev.efipay.com.br" target="_blank" style="color: #c2410c; text-decoration: underline;">dev.efipay.com.br</a>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Client ID *</label>
                                <input type="text" name="efi_client_id" value="<?php echo $configs_db['efi_client_id'] ?? ''; ?>" placeholder="Client ID">
                            </div>
                            <div class="form-group">
                                <label>Client Secret *</label>
                                <input type="password" name="efi_client_secret" value="<?php echo $configs_db['efi_client_secret'] ?? ''; ?>" placeholder="Client Secret">
                            </div>
                        </div>
                        
                        <div class="form-check" style="margin-top: 1rem;">
                            <input type="checkbox" id="efiSandbox" <?php echo strpos($configs_db['efi_client_id'] ?? '', 'sandbox') !== false ? 'checked' : ''; ?>>
                            <label for="efiSandbox">Modo Sandbox (Teste)</label>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Configurações de Comunicação -->
            <div id="comunicacao-tab" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fab fa-whatsapp"></i> WhatsApp Business API</h3>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>Configuração:</strong> Você precisa ter uma conta no <a href="https://developers.facebook.com/" target="_blank" style="color: #3b82f6; text-decoration: underline;">Meta for Developers</a> e configurar o WhatsApp Business API.
                        </div>
                        
                        <div class="form-group">
                            <label>Access Token *</label>
                            <input type="password" name="whatsapp_token" value="<?php echo $configs_db['whatsapp_token'] ?? ''; ?>" placeholder="EAA...">
                            <small class="text-muted">Token de acesso permanente do WhatsApp Business API</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Phone Number ID *</label>
                            <input type="text" name="whatsapp_phone_id" value="<?php echo $configs_db['whatsapp_phone_id'] ?? ''; ?>" placeholder="123456789012345">
                            <small class="text-muted">ID do número de telefone configurado no WhatsApp Business</small>
                        </div>
                        
                        <div class="alert alert-success" style="margin-top: 1rem;">
                            <i class="fas fa-check-circle"></i>
                            <strong>Dica:</strong> Use templates aprovados para mensagens transacionais e evite bloqueios.
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Configurações de Email -->
            <div id="email-tab" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-envelope"></i> Configurações SMTP</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group">
                                <label>SMTP Host *</label>
                                <input type="text" name="email_smtp_host" value="<?php echo $configs_db['email_smtp_host'] ?? ''; ?>" placeholder="smtp.gmail.com">
                            </div>
                            <div class="form-group">
                                <label>SMTP Port *</label>
                                <input type="number" name="email_smtp_port" value="<?php echo $configs_db['email_smtp_port'] ?? '587'; ?>" placeholder="587">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Usuário SMTP *</label>
                                <input type="email" name="email_username" value="<?php echo $configs_db['email_username'] ?? ''; ?>" placeholder="seuemail@provedor.com">
                            </div>
                            <div class="form-group">
                                <label>Senha SMTP *</label>
                                <input type="password" name="email_password" value="<?php echo $configs_db['email_password'] ?? ''; ?>" placeholder="••••••••">
                            </div>
                        </div>
                        
                        <div class="alert alert-info" style="margin-top: 1rem;">
                            <strong>Configurações comuns:</strong><br>
                            Gmail: smtp.gmail.com:587 (requer senha de app)<br>
                            Outlook: smtp.office365.com:587<br>
                            Hostgator: smtp.hostgator.com.br:465
                        </div>
                        
                        <button type="button" class="btn btn-secondary" onclick="testarEmail()" style="margin-top: 1rem;">
                            <i class="fas fa-envelope"></i> Testar Configuração
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="form-footer" style="margin-top: 2rem; text-align: right;">
                <button type="reset" class="btn btn-secondary">
                    <i class="fas fa-undo"></i> Limpar
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Salvar Todas as Configurações
                </button>
            </div>
        </form>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script>
        function showTab(tabName) {
            // Esconder todos os tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remover active de todos os botões
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Mostrar tab selecionado
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // Adicionar active ao botão clicado
            event.target.closest('.tab-btn').classList.add('active');
        }
        
        function testarEmail() {
            alert('Funcionalidade de teste de email em desenvolvimento.\n\nEm uma versão completa, enviaria um email de teste para o endereço configurado.');
        }
        
        // Máscara CNPJ
        document.addEventListener('DOMContentLoaded', function() {
            const cnpjInputs = document.querySelectorAll('.cnpj-mask');
            cnpjInputs.forEach(input => {
                input.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\D/g, '');
                    
                    if(value.length > 14) {
                        value = value.substring(0, 14);
                    }
                    
                    if(value.length > 2 && value.length <= 5) {
                        value = value.replace(/(\d{2})(\d)/, '$1.$2');
                    } else if(value.length > 5 && value.length <= 8) {
                        value = value.replace(/(\d{2})(\d{3})(\d)/, '$1.$2.$3');
                    } else if(value.length > 8 && value.length <= 12) {
                        value = value.replace(/(\d{2})(\d{3})(\d{3})(\d)/, '$1.$2.$3/$4');
                    } else if(value.length > 12) {
                        value = value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d)/, '$1.$2.$3/$4-$5');
                    }
                    
                    e.target.value = value;
                });
            });
        });
    </script>
    
    <style>
        .form-footer {
            padding: 1.5rem;
            background: #f9fafb;
            border-radius: 12px;
            margin-top: 2rem;
        }
        
        .text-muted {
            color: #6b7280 !important;
            font-size: 0.85rem;
            display: block;
            margin-top: 0.25rem;
        }
        
        .form-check {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            background: #f9fafb;
            border-radius: 8px;
            margin-top: 0.5rem;
        }
        
        .form-check input {
            width: auto;
            margin: 0;
        }
    </style>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>
