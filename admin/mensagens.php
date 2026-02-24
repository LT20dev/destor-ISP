<?php
require_once '../config/database.php';
require_once '../config/whatsapp.php';
require_once '../config/email.php';
require_once '../includes/auth.php';

// Verificar se functions.php existe e incluir
if(file_exists('../includes/functions.php')) {
    require_once '../includes/functions.php';
}

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$whatsapp = new WhatsApp($db);
$email = new Email($db);

// Função formatarTelefone (fallback)
if(!function_exists('formatarTelefone')) {
    function formatarTelefone($telefone) {
        $telefone = preg_replace('/[^0-9]/', '', $telefone);
        if(strlen($telefone) == 11) {
            return '(' . substr($telefone, 0, 2) . ') ' . 
                   substr($telefone, 2, 1) . ' ' . 
                   substr($telefone, 3, 4) . '-' . 
                   substr($telefone, 7, 4);
        }
        return $telefone;
    }
}

// Processar envio de mensagem
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'enviar_mensagem') {
        $tipo = isset($_POST['tipo']) ? $_POST['tipo'] : 'whatsapp';
        $destinatarios = isset($_POST['destinatarios']) ? $_POST['destinatarios'] : '';
        $assunto = isset($_POST['assunto']) ? $_POST['assunto'] : '';
        $mensagem = isset($_POST['mensagem']) ? $_POST['mensagem'] : '';
        
        if(empty($mensagem)) {
            $_SESSION['error'] = 'A mensagem não pode estar vazia';
        } else {
            try {
                $db->beginTransaction();
                
                $enviadas = 0;
                $falhas = 0;
                
                // Processar destinatários
                if($destinatarios == 'todos') {
                    $stmt = $db->query("SELECT id, nome, email, telefone FROM usuarios WHERE status = 'ativo'");
                    $destinos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } elseif($destinatarios == 'clientes_ativos') {
                    $stmt = $db->query("
                        SELECT u.id, c.nome, u.email, c.telefone 
                        FROM clientes c 
                        JOIN usuarios u ON c.usuario_id = u.id 
                        WHERE c.status = 'ativo'
                    ");
                    $destinos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } elseif($destinatarios == 'clientes_atrasados') {
                    $stmt = $db->query("
                        SELECT u.id, c.nome, u.email, c.telefone 
                        FROM clientes c 
                        JOIN usuarios u ON c.usuario_id = u.id 
                        JOIN faturas f ON c.id = f.cliente_id 
                        WHERE f.status = 'vencido' 
                        GROUP BY c.id
                    ");
                    $destinos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } elseif($destinatarios == 'tecnicos') {
                    $stmt = $db->query("
                        SELECT u.id, t.nome, u.email, t.telefone 
                        FROM tecnicos t 
                        JOIN usuarios u ON t.usuario_id = u.id 
                        WHERE t.status = 'ativo'
                    ");
                    $destinos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    // Destinatários específicos (IDs separados por vírgula)
                    $ids = explode(',', $destinatarios);
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $stmt = $db->prepare("
                        SELECT id, nome, email, telefone 
                        FROM usuarios 
                        WHERE id IN ($placeholders) AND status = 'ativo'
                    ");
                    $stmt->execute($ids);
                    $destinos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
                
                // Enviar mensagens
                foreach($destinos as $destino) {
                    try {
                        if($tipo == 'whatsapp') {
                            $resultado = $whatsapp->enviarMensagem($destino['telefone'], $mensagem);
                            $status = $resultado['success'] ? 'enviada' : 'falha';
                        } elseif($tipo == 'email') {
                            $resultado = $email->enviar($destino['email'], $assunto, $mensagem, $destino['nome']);
                            $status = $resultado['success'] ? 'enviada' : 'falha';
                        } else {
                            // Mensagem interna
                            $stmt = $db->prepare("
                                INSERT INTO mensagens (remetente_id, destinatario_id, tipo, assunto, mensagem, status) 
                                VALUES (:remetente, :destinatario, 'sistema', :assunto, :mensagem, 'enviada')
                            ");
                            $stmt->bindParam(':remetente', $_SESSION['user_id']);
                            $stmt->bindParam(':destinatario', $destino['id']);
                            $stmt->bindParam(':assunto', $assunto);
                            $stmt->bindParam(':mensagem', $mensagem);
                            $stmt->execute();
                            $status = 'enviada';
                        }
                        
                        if($status == 'enviada') {
                            $enviadas++;
                        } else {
                            $falhas++;
                        }
                        
                    } catch(Exception $e) {
                        $falhas++;
                        error_log("Erro ao enviar mensagem para {$destino['nome']}: " . $e->getMessage());
                    }
                }
                
                $db->commit();
                
                $_SESSION['success'] = "Mensagens enviadas com sucesso! {$enviadas} enviadas, {$falhas} falhas.";
                
            } catch(Exception $e) {
                $db->rollBack();
                $_SESSION['error'] = "Erro ao enviar mensagens: " . $e->getMessage();
                error_log("Erro ao enviar mensagens em massa: " . $e->getMessage());
            }
        }
        
        header('Location: mensagens.php');
        exit();
    }
}

// Obter mensagens enviadas recentemente
$stmt = $db->query("
    SELECT m.*, u.nome as remetente_nome,
           (SELECT nome FROM usuarios WHERE id = m.destinatario_id) as destinatario_nome
    FROM mensagens m
    JOIN usuarios u ON m.remetente_id = u.id
    WHERE m.tipo IN ('whatsapp', 'email', 'sistema')
    ORDER BY m.data_envio DESC
    LIMIT 50
");
$mensagens_enviadas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obter templates de mensagem
$stmt = $db->query("
    SELECT * FROM configuracoes 
    WHERE chave LIKE 'template_%' 
    ORDER BY chave
");
$templates = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas
$stmt = $db->query("
    SELECT 
        COUNT(*) as total_mensagens,
        SUM(CASE WHEN status = 'enviada' THEN 1 ELSE 0 END) as enviadas,
        SUM(CASE WHEN status = 'entregue' THEN 1 ELSE 0 END) as entregues,
        SUM(CASE WHEN status = 'lida' THEN 1 ELSE 0 END) as lidas,
        SUM(CASE WHEN status = 'falha' THEN 1 ELSE 0 END) as falhas,
        COUNT(DISTINCT CASE WHEN tipo = 'whatsapp' THEN remetente_id END) as whatsapp_count,
        COUNT(DISTINCT CASE WHEN tipo = 'email' THEN remetente_id END) as email_count,
        COUNT(DISTINCT CASE WHEN tipo = 'sistema' THEN remetente_id END) as sistema_count
    FROM mensagens 
    WHERE data_envio >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mensagens | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Central de Mensagens</h1>
            <button class="btn btn-primary" onclick="openModal('modalMensagem')">
                <i class="fas fa-paper-plane"></i> Nova Mensagem
            </button>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <!-- Estatísticas -->
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon message"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['total_mensagens']; ?></h3>
                    <p>Mensagens (30 dias)</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon check"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['enviadas']; ?></h3>
                    <p>Enviadas</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon eye"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['lidas']; ?></h3>
                    <p>Lidas</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['falhas']; ?></h3>
                    <p>Falhas</p>
                </div>
            </div>
        </div>
        
        <!-- Abas -->
        <div class="tabs">
            <button class="tab-btn active" onclick="showTab('nova')">Nova Mensagem</button>
            <button class="tab-btn" onclick="showTab('enviadas')">Mensagens Enviadas</button>
            <button class="tab-btn" onclick="showTab('templates')">Templates</button>
            <button class="tab-btn" onclick="showTab('agendadas')">Agendadas</button>
        </div>
        
        <!-- Nova Mensagem -->
        <div id="nova-tab" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <h3>Enviar Nova Mensagem</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="" id="mensagemForm">
                        <input type="hidden" name="action" value="enviar_mensagem">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>Tipo de Mensagem *</label>
                                <select name="tipo" id="tipoMensagem" required onchange="toggleFields()">
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="email">Email</option>
                                    <option value="sistema">Mensagem Interna</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Destinatários *</label>
                                <select name="destinatarios" id="destinatarios" required>
                                    <option value="">Selecione</option>
                                    <option value="todos">Todos os Usuários</option>
                                    <option value="clientes_ativos">Clientes Ativos</option>
                                    <option value="clientes_atrasados">Clientes com Atraso</option>
                                    <option value="tecnicos">Técnicos</option>
                                    <option value="personalizado">Selecionar Manualmente</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group" id="emailAssunto" style="display: none;">
                            <label>Assunto *</label>
                            <input type="text" name="assunto" placeholder="Assunto do email">
                        </div>
                        
                        <div class="form-group">
                            <label>Mensagem *</label>
                            <textarea name="mensagem" id="mensagem" rows="8" required placeholder="Digite sua mensagem aqui..."></textarea>
                            <small id="contadorCaracteres" style="float: right; color: #666;">0/1000</small>
                        </div>
                        
                        <div class="form-group">
                            <label><input type="checkbox" id="usarTemplate"> Usar Template</label>
                            <select id="templateSelect" style="display: none; margin-top: 10px;" onchange="usarTemplate()">
                                <option value="">Selecione um template</option>
                                <option value="boas_vindas">Boas Vindas</option>
                                <option value="vencimento">Aviso de Vencimento</option>
                                <option value="atraso">Aviso de Atraso</option>
                                <option value="instalacao">Confirmação de Instalação</option>
                                <option value="manutencao">Confirmação de Manutenção</option>
                            </select>
                        </div>
                        
                        <div class="form-check" style="margin-top: 15px;">
                            <input type="checkbox" id="agendar" name="agendar">
                            <label for="agendar">Agendar Envio</label>
                        </div>
                        
                        <div id="agendamentoFields" style="display: none; margin-top: 15px;">
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Data de Envio</label>
                                    <input type="date" name="data_agendamento">
                                </div>
                                <div class="form-group">
                                    <label>Hora</label>
                                    <input type="time" name="hora_agendamento">
                                </div>
                            </div>
                        </div>
                        
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" onclick="limparFormulario()">
                                <i class="fas fa-eraser"></i> Limpar
                            </button>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i> Enviar Mensagem
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Mensagens Enviadas -->
        <div id="enviadas-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Últimas Mensagens Enviadas</h3>
                </div>
                <div class="card-body">
                    <div class="filters">
                        <select onchange="filterMensagens(this.value)">
                            <option value="">Todos os Tipos</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="email">Email</option>
                            <option value="sistema">Sistema</option>
                        </select>
                        <select onchange="filterMensagensStatus(this.value)">
                            <option value="">Todos os Status</option>
                            <option value="enviada">Enviadas</option>
                            <option value="entregue">Entregues</option>
                            <option value="lida">Lidas</option>
                            <option value="falha">Falhas</option>
                        </select>
                        <input type="text" id="searchMensagens" placeholder="Buscar..." onkeyup="searchMensagens()">
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table" id="mensagensTable">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Tipo</th>
                                    <th>Remetente</th>
                                    <th>Destinatário</th>
                                    <th>Assunto</th>
                                    <th>Status</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(count($mensagens_enviadas) > 0): ?>
                                    <?php foreach($mensagens_enviadas as $msg): ?>
                                    <tr data-tipo="<?php echo $msg['tipo']; ?>" data-status="<?php echo $msg['status']; ?>" data-destinatario="<?php echo strtolower($msg['destinatario_nome'] ?? ''); ?>">
                                        <td><?php echo date('d/m/Y H:i', strtotime($msg['data_envio'])); ?></td>
                                        <td>
                                            <?php if($msg['tipo'] == 'whatsapp'): ?>
                                                <i class="fab fa-whatsapp" style="color: #25D366;"></i> WhatsApp
                                            <?php elseif($msg['tipo'] == 'email'): ?>
                                                <i class="fas fa-envelope" style="color: #D44646;"></i> Email
                                            <?php else: ?>
                                                <i class="fas fa-bell" style="color: #667eea;"></i> Sistema
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($msg['remetente_nome']); ?></td>
                                        <td><?php echo htmlspecialchars($msg['destinatario_nome'] ?? 'Múltiplos'); ?></td>
                                        <td><?php echo htmlspecialchars($msg['assunto']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $msg['status']; ?>">
                                                <?php echo ucfirst($msg['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-info" onclick="verDetalhes(<?php echo $msg['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-warning" onclick="reenviarMensagem(<?php echo $msg['id']; ?>)">
                                                <i class="fas fa-redo"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center">Nenhuma mensagem enviada recentemente.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="btn-group" style="margin-top: 1rem;">
                        <button class="btn btn-secondary" onclick="window.location.href='relatorio_mensagens.php'">
                            <i class="fas fa-file-pdf"></i> Relatório Completo
                        </button>
                        <button class="btn btn-success" onclick="exportarMensagens()">
                            <i class="fas fa-file-excel"></i> Exportar Excel
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Templates -->
        <div id="templates-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Templates de Mensagem</h3>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        <strong>Dica:</strong> Use [NOME], [DATA], [VALOR] como placeholders que serão substituídos automaticamente.
                    </div>
                    
                    <div class="templates-grid">
                        <div class="template-card">
                            <h4><i class="fas fa-hand-sparkles"></i> Boas Vindas</h4>
                            <p class="template-preview">Olá [NOME]! Seja bem-vindo à nossa provedora. Sua instalação está agendada para [DATA].</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('boas_vindas')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                        
                        <div class="template-card">
                            <h4><i class="fas fa-calendar-check"></i> Aviso de Vencimento</h4>
                            <p class="template-preview">Olá [NOME]! Sua fatura está vencendo em [DATA]. Valor: R$ [VALOR].</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('vencimento')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                        
                        <div class="template-card">
                            <h4><i class="fas fa-exclamation-triangle"></i> Aviso de Atraso</h4>
                            <p class="template-preview">Olá [NOME]! Seu pagamento está atrasado. Por favor, regularize sua situação.</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('atraso')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                        
                        <div class="template-card">
                            <h4><i class="fas fa-tools"></i> Confirmação de Instalação</h4>
                            <p class="template-preview">Olá [NOME]! Sua instalação foi concluída com sucesso. Qualquer dúvida, entre em contato.</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('instalacao')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                        
                        <div class="template-card">
                            <h4><i class="fas fa-wrench"></i> Confirmação de Manutenção</h4>
                            <p class="template-preview">Olá [NOME]! Sua manutenção foi realizada. Agradecemos pela preferência.</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('manutencao')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                        
                        <div class="template-card">
                            <h4><i class="fas fa-bullhorn"></i> Promoção</h4>
                            <p class="template-preview">Olá [NOME]! Temos uma promoção especial para você. Entre em contato e saiba mais!</p>
                            <button class="btn btn-sm btn-primary" onclick="usarTemplateDireto('promocao')">
                                <i class="fas fa-magic"></i> Usar Template
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Mensagens Agendadas -->
        <div id="agendadas-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Mensagens Agendadas</h3>
                </div>
                <div class="card-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-clock"></i>
                        <strong>Atenção:</strong> Configure um cron job para enviar mensagens agendadas automaticamente.
                    </div>
                    
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data/Hora</th>
                                <th>Tipo</th>
                                <th>Destinatários</th>
                                <th>Assunto</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="text-center">Nenhuma mensagem agendada no momento.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/mensagens.js"></script>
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
            
            // Adicionar active ao botão
            event.target.classList.add('active');
        }
        
        function toggleFields() {
            const tipo = document.getElementById('tipoMensagem').value;
            const assuntoField = document.getElementById('emailAssunto');
            
            if(tipo === 'email') {
                assuntoField.style.display = 'block';
            } else {
                assuntoField.style.display = 'none';
            }
        }
        
        function usarTemplate() {
            const template = document.getElementById('templateSelect').value;
            const templates = {
                'boas_vindas': 'Olá [NOME]! Seja bem-vindo à nossa provedora. Sua instalação está agendada para [DATA].',
                'vencimento': 'Olá [NOME]! Sua fatura está vencendo em [DATA]. Valor: R$ [VALOR].',
                'atraso': 'Olá [NOME]! Seu pagamento está atrasado. Por favor, regularize sua situação.',
                'instalacao': 'Olá [NOME]! Sua instalação foi concluída com sucesso. Qualquer dúvida, entre em contato.',
                'manutencao': 'Olá [NOME]! Sua manutenção foi realizada. Agradecemos pela preferência.',
                'promocao': 'Olá [NOME]! Temos uma promoção especial para você. Entre em contato e saiba mais!'
            };
            
            if(templates[template]) {
                document.getElementById('mensagem').value = templates[template];
                contarCaracteres();
            }
        }
        
        function usarTemplateDireto(template) {
            showTab('nova');
            document.getElementById('templateSelect').value = template;
            usarTemplate();
            document.getElementById('usarTemplate').checked = true;
            document.getElementById('templateSelect').style.display = 'block';
        }
        
        function contarCaracteres() {
            const mensagem = document.getElementById('mensagem').value;
            const contador = document.getElementById('contadorCaracteres');
            const limite = 1000;
            
            contador.textContent = `${mensagem.length}/${limite}`;
            
            if(mensagem.length > limite) {
                contador.style.color = 'red';
            } else {
                contador.style.color = '#666';
            }
        }
        
        document.getElementById('mensagem').addEventListener('input', contarCaracteres);
        
        function limparFormulario() {
            document.getElementById('mensagemForm').reset();
            document.getElementById('contadorCaracteres').textContent = '0/1000';
            document.getElementById('contadorCaracteres').style.color = '#666';
        }
        
        function filterMensagens(tipo) {
            const rows = document.querySelectorAll('#mensagensTable tbody tr');
            rows.forEach(row => {
                if(tipo === '' || row.dataset.tipo === tipo) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        function filterMensagensStatus(status) {
            const rows = document.querySelectorAll('#mensagensTable tbody tr');
            rows.forEach(row => {
                if(status === '' || row.dataset.status === status) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        function searchMensagens() {
            const search = document.getElementById('searchMensagens').value.toLowerCase();
            const rows = document.querySelectorAll('#mensagensTable tbody tr');
            
            rows.forEach(row => {
                const destinatario = row.dataset.destinatario;
                if(search === '' || destinatario.includes(search)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        function verDetalhes(id) {
            alert('Visualizar detalhes da mensagem #' + id + ' - Em desenvolvimento');
        }
        
        function reenviarMensagem(id) {
            if(confirm('Reenviar esta mensagem?')) {
                alert('Reenviando mensagem #' + id + ' - Em desenvolvimento');
            }
        }
        
        function exportarMensagens() {
            alert('Exportação de mensagens em desenvolvimento');
        }
        
        // Inicializar
        document.addEventListener('DOMContentLoaded', function() {
            toggleFields();
            
            // Checkbox de template
            document.getElementById('usarTemplate').addEventListener('change', function() {
                document.getElementById('templateSelect').style.display = this.checked ? 'block' : 'none';
            });
            
            // Checkbox de agendamento
            document.getElementById('agendar').addEventListener('change', function() {
                document.getElementById('agendamentoFields').style.display = this.checked ? 'block' : 'none';
            });
        });
    </script>
    
    <style>
        .message { background: #10b981; color: white; }
        .check { background: #3b82f6; color: white; }
        .eye { background: #8b5cf6; color: white; }
        
        .templates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .template-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 1.5rem;
            transition: all 0.3s;
        }
        
        .template-card:hover {
            border-color: #667eea;
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.15);
        }
        
        .template-card h4 {
            margin-bottom: 1rem;
            color: #1f2937;
            font-size: 1.1rem;
        }
        
        .template-card h4 i {
            margin-right: 0.5rem;
        }
        
        .template-preview {
            background: #f9fafb;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.95rem;
            line-height: 1.6;
            color: #4b5563;
            border-left: 3px solid #667eea;
        }
        
        .template-card .btn {
            width: 100%;
        }
    </style>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>