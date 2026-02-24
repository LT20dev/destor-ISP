<?php
require_once '../config/database.php';
require_once '../config/asaas.php';
require_once '../config/efi.php';
require_once '../includes/auth.php';

// Verificar se functions.php existe e incluir
if(file_exists('../includes/functions.php')) {
    require_once '../includes/functions.php';
}

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$asaas = new Asaas($db);
$efi = new EfiBank($db);

// Função sanitizar (fallback se não existir em functions.php)
if(!function_exists('sanitizar')) {
    function sanitizar($data) {
        if(is_array($data)) {
            return array_map('sanitizar', $data);
        }
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }
}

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

// Função formatarCPF (fallback)
if(!function_exists('formatarCPF')) {
    function formatarCPF($cpf) {
        $cpf = preg_replace('/[^0-9]/', '', $cpf);
        if(strlen($cpf) === 11) {
            return substr($cpf, 0, 3) . '.' . 
                   substr($cpf, 3, 3) . '.' . 
                   substr($cpf, 6, 3) . '-' . 
                   substr($cpf, 9, 2);
        }
        return $cpf;
    }
}

// Período padrão (últimos 30 dias)
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : '30dias';
$data_inicio = date('Y-m-d', strtotime('-30 days'));
$data_fim = date('Y-m-d');

switch($periodo) {
    case '7dias':
        $data_inicio = date('Y-m-d', strtotime('-7 days'));
        break;
    case 'hoje':
        $data_inicio = date('Y-m-d');
        $data_fim = date('Y-m-d');
        break;
    case 'mes':
        $data_inicio = date('Y-m-01');
        $data_fim = date('Y-m-t');
        break;
    case 'mes_passado':
        $data_inicio = date('Y-m-01', strtotime('-1 month'));
        $data_fim = date('Y-m-t', strtotime('-1 month'));
        break;
    case 'ano':
        $data_inicio = date('Y-01-01');
        $data_fim = date('Y-12-31');
        break;
}

// Estatísticas financeiras
try {
    $stmt = $db->prepare("
        SELECT 
            SUM(CASE WHEN status = 'pendente' THEN valor ELSE 0 END) as total_pendente,
            SUM(CASE WHEN status = 'pago' AND data_pagamento BETWEEN :inicio AND :fim THEN valor ELSE 0 END) as total_recebido,
            SUM(CASE WHEN status = 'vencido' THEN valor ELSE 0 END) as total_vencido,
            COUNT(CASE WHEN status = 'pendente' THEN 1 END) as faturas_pendentes,
            COUNT(CASE WHEN status = 'pago' AND data_pagamento BETWEEN :inicio AND :fim THEN 1 END) as faturas_pagas,
            COUNT(CASE WHEN status = 'vencido' THEN 1 END) as faturas_vencidas
        FROM faturas 
        WHERE data_vencimento BETWEEN :inicio AND :fim
    ");
    $stmt->bindParam(':inicio', $data_inicio);
    $stmt->bindParam(':fim', $data_fim);
    $stmt->execute();
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Valores padrão caso não existam faturas
    if(!$stats) {
        $stats = [
            'total_pendente' => 0,
            'total_recebido' => 0,
            'total_vencido' => 0,
            'faturas_pendentes' => 0,
            'faturas_pagas' => 0,
            'faturas_vencidas' => 0
        ];
    }
} catch(PDOException $e) {
    error_log("Erro ao buscar estatísticas: " . $e->getMessage());
    $stats = [
        'total_pendente' => 0,
        'total_recebido' => 0,
        'total_vencido' => 0,
        'faturas_pendentes' => 0,
        'faturas_pagas' => 0,
        'faturas_vencidas' => 0
    ];
}

// Faturas do período
try {
    $stmt = $db->prepare("
        SELECT f.*, c.nome as cliente_nome, c.telefone, c.email, p.nome as plano_nome
        FROM faturas f
        JOIN clientes c ON f.cliente_id = c.id
        LEFT JOIN planos p ON f.plano_id = p.id
        WHERE f.data_vencimento BETWEEN :inicio AND :fim
        ORDER BY f.data_vencimento DESC, f.status ASC
    ");
    $stmt->bindParam(':inicio', $data_inicio);
    $stmt->bindParam(':fim', $data_fim);
    $stmt->execute();
    $faturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("Erro ao buscar faturas: " . $e->getMessage());
    $faturas = [];
}

// Dados para gráfico de receita mensal (últimos 6 meses)
try {
    $stmt = $db->query("
        SELECT 
            DATE_FORMAT(data_pagamento, '%Y-%m') as mes,
            SUM(valor) as total,
            COUNT(*) as quantidade
        FROM faturas 
        WHERE status = 'pago' 
            AND data_pagamento >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(data_pagamento, '%Y-%m')
        ORDER BY mes ASC
    ");
    $receita_mensal = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("Erro ao buscar receita mensal: " . $e->getMessage());
    $receita_mensal = [];
}

// Clientes com maior valor em aberto
try {
    $stmt = $db->query("
        SELECT 
            c.nome,
            c.id as cliente_id,
            SUM(f.valor) as total_devido,
            COUNT(f.id) as qtd_faturas
        FROM faturas f
        JOIN clientes c ON f.cliente_id = c.id
        WHERE f.status IN ('pendente', 'vencido')
        GROUP BY c.id
        ORDER BY total_devido DESC
        LIMIT 5
    ");
    $maiores_devedores = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("Erro ao buscar maiores devedores: " . $e->getMessage());
    $maiores_devedores = [];
}

// Formas de pagamento mais usadas
try {
    $stmt = $db->query("
        SELECT 
            COALESCE(forma_pagamento, 'N/A') as forma_pagamento,
            COUNT(*) as quantidade,
            SUM(valor) as total
        FROM faturas 
        WHERE status = 'pago' 
            AND data_pagamento >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY forma_pagamento
        ORDER BY quantidade DESC
    ");
    $formas_pagamento = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("Erro ao buscar formas de pagamento: " . $e->getMessage());
    $formas_pagamento = [];
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financeiro | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Controle Financeiro</h1>
            <div class="btn-group">
                <button class="btn btn-primary" onclick="gerarCobrancaEmMassa()">
                    <i class="fas fa-file-invoice-dollar"></i> Gerar Cobranças
                </button>
                <button class="btn btn-success" onclick="receberPagamento()">
                    <i class="fas fa-cash-register"></i> Receber Pagamento
                </button>
                <button class="btn btn-info" onclick="window.location.href='relatorio_financeiro.php'">
                    <i class="fas fa-chart-bar"></i> Relatório Completo
                </button>
            </div>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <!-- Resumo Financeiro -->
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon money"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($stats['total_recebido'], 2, ',', '.'); ?></h3>
                    <p>Recebido (<?php echo $periodo; ?>)</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($stats['total_pendente'], 2, ',', '.'); ?></h3>
                    <p>Pendente</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon offline"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($stats['total_vencido'], 2, ',', '.'); ?></h3>
                    <p>Vencido</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon clients"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['faturas_pagas']; ?> / <?php echo $stats['faturas_pendentes']; ?></h3>
                    <p>Pagas / Pendentes</p>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="filters">
            <select onchange="location.href='?periodo='+this.value">
                <option value="hoje" <?php echo $periodo == 'hoje' ? 'selected' : ''; ?>>Hoje</option>
                <option value="7dias" <?php echo $periodo == '7dias' ? 'selected' : ''; ?>>Últimos 7 dias</option>
                <option value="30dias" <?php echo $periodo == '30dias' ? 'selected' : ''; ?>>Últimos 30 dias</option>
                <option value="mes" <?php echo $periodo == 'mes' ? 'selected' : ''; ?>>Mês atual</option>
                <option value="mes_passado" <?php echo $periodo == 'mes_passado' ? 'selected' : ''; ?>>Mês passado</option>
                <option value="ano" <?php echo $periodo == 'ano' ? 'selected' : ''; ?>>Ano atual</option>
            </select>
            
            <select id="statusFilter" onchange="filterTable()">
                <option value="">Todos os Status</option>
                <option value="pendente">Pendentes</option>
                <option value="pago">Pagas</option>
                <option value="vencido">Vencidas</option>
                <option value="cancelado">Canceladas</option>
            </select>
            
            <input type="text" id="search" placeholder="Buscar cliente ou valor..." onkeyup="filterTable()">
            
            <div class="btn-group">
                <button class="btn btn-secondary" onclick="alert('Exportação em desenvolvimento')">
                    <i class="fas fa-file-excel"></i> Excel
                </button>
                <button class="btn btn-secondary" onclick="alert('Exportação em desenvolvimento')">
                    <i class="fas fa-file-pdf"></i> PDF
                </button>
            </div>
        </div>
        
        <!-- Gráficos -->
        <div class="dashboard-charts">
            <div class="chart-container">
                <h3>Receita Mensal (Últimos 6 meses)</h3>
                <canvas id="receitaChart"></canvas>
            </div>
            
            <div class="chart-container">
                <h3>Formas de Pagamento</h3>
                <canvas id="pagamentoChart"></canvas>
            </div>
        </div>
        
        <!-- Maiores Devedores -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Maiores Devedores</h3>
            </div>
            <div class="card-body">
                <?php if(count($maiores_devedores) > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Faturas em Aberto</th>
                                <th>Valor Total</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($maiores_devedores as $devedor): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($devedor['nome']); ?></td>
                                    <td><?php echo $devedor['qtd_faturas']; ?></td>
                                    <td><strong>R$ <?php echo number_format($devedor['total_devido'], 2, ',', '.'); ?></strong></td>
                                    <td>
                                        <button class="btn btn-sm btn-warning" onclick="alert('WhatsApp em desenvolvimento')">
                                            <i class="fab fa-whatsapp"></i> WhatsApp
                                        </button>
                                        <button class="btn btn-sm btn-danger" onclick="alert('Bloqueio em desenvolvimento')">
                                            <i class="fas fa-lock"></i> Bloquear
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center">Nenhum cliente com faturas em aberto no momento.</p>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Lista de Faturas -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Faturas do Período (<?php echo date('d/m/Y', strtotime($data_inicio)); ?> a <?php echo date('d/m/Y', strtotime($data_fim)); ?>)</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table" id="faturasTable">
                        <thead>
                            <tr>
                                <th><input type="checkbox" id="selectAll" onclick="selecionarTodas()"></th>
                                <th>ID</th>
                                <th>Cliente</th>
                                <th>Plano</th>
                                <th>Vencimento</th>
                                <th>Valor</th>
                                <th>Status</th>
                                <th>Pagamento</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if(count($faturas) > 0):
                                foreach($faturas as $fatura): 
                            ?>
                            <tr data-status="<?php echo $fatura['status']; ?>" data-cliente="<?php echo strtolower($fatura['cliente_nome']); ?>" data-valor="<?php echo $fatura['valor']; ?>">
                                <td><input type="checkbox" class="fatura-checkbox" value="<?php echo $fatura['id']; ?>" data-valor="<?php echo $fatura['valor']; ?>"></td>
                                <td><?php echo $fatura['id']; ?></td>
                                <td><?php echo htmlspecialchars($fatura['cliente_nome']); ?></td>
                                <td><?php echo htmlspecialchars($fatura['plano_nome'] ?? 'Única'); ?></td>
                                <td><?php echo date('d/m/Y', strtotime($fatura['data_vencimento'])); ?></td>
                                <td><strong>R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?></strong></td>
                                <td>
                                    <span class="status-badge status-<?php echo $fatura['status']; ?>">
                                        <?php echo ucfirst($fatura['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if($fatura['status'] == 'pago' && !empty($fatura['data_pagamento'])): ?>
                                        <?php echo date('d/m/Y', strtotime($fatura['data_pagamento'])); ?>
                                    <?php elseif($fatura['status'] == 'vencido'): ?>
                                        <span class="badge badge-danger">Vencido</span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <?php if($fatura['status'] == 'pendente' || $fatura['status'] == 'vencido'): ?>
                                            <button class="btn btn-sm btn-success" title="Receber" onclick="receberPagamento(<?php echo $fatura['id']; ?>)">
                                                <i class="fas fa-money-bill-wave"></i>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if(!empty($fatura['link_boleto'])): ?>
                                            <a href="<?php echo $fatura['link_boleto']; ?>" target="_blank" class="btn btn-sm btn-primary" title="Ver Boleto">
                                                <i class="fas fa-file-pdf"></i>
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if($fatura['status'] == 'pago'): ?>
                                            <button class="btn btn-sm btn-warning" title="Estornar" onclick="alert('Estorno em desenvolvimento')">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if($fatura['status'] != 'pago'): ?>
                                            <button class="btn btn-sm btn-danger" title="Cancelar" onclick="if(confirm('Cancelar esta fatura?')) window.location.href='actions/cancelar_fatura.php?id=<?php echo $fatura['id']; ?>'">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php 
                                endforeach;
                            else:
                            ?>
                            <tr>
                                <td colspan="9" class="text-center">Nenhuma fatura encontrada no período selecionado.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="total-selecionado" id="totalSelecionadoContainer" style="margin-top: 1rem; display: none;">
                    <strong>Total selecionado:</strong> R$ <span id="totalSelecionado">0,00</span>
                    <button class="btn btn-success btn-sm" onclick="receberSelecionadas()" style="margin-left: 1rem;">
                        Receber Selecionadas
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal Receber Pagamento -->
    <div id="modalReceber" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Receber Pagamento</h2>
                <span class="close" onclick="closeModal('modalReceber')">&times;</span>
            </div>
            <form method="POST" action="actions/receber_pagamento.php" id="receberForm">
                <input type="hidden" name="fatura_id" id="receber_fatura_id">
                <div class="form-group">
                    <label>Valor Recebido *</label>
                    <input type="text" name="valor" class="money-mask" required id="receber_valor">
                </div>
                <div class="form-group">
                    <label>Forma de Pagamento *</label>
                    <select name="forma" required>
                        <option value="">Selecione</option>
                        <option value="dinheiro">Dinheiro</option>
                        <option value="cartao_debito">Cartão Débito</option>
                        <option value="cartao_credito">Cartão Crédito</option>
                        <option value="pix">PIX</option>
                        <option value="boleto">Boleto</option>
                        <option value="transferencia">Transferência</option>
                        <option value="deposito">Depósito</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Observações</label>
                    <textarea name="observacoes" rows="3" placeholder="Observações sobre o pagamento..."></textarea>
                </div>
                <div class="form-check">
                    <input type="checkbox" id="desbloquear" name="desbloquear" checked>
                    <label for="desbloquear">Desbloquear cliente automaticamente</label>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalReceber')">Cancelar</button>
                    <button type="submit" class="btn btn-success">Confirmar Recebimento</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Gerar Cobrança em Massa -->
    <div id="modalCobrancaMassa" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Gerar Cobranças em Massa</h2>
                <span class="close" onclick="closeModal('modalCobrancaMassa')">&times;</span>
            </div>
            <form method="POST" action="actions/gerar_cobranca_em_massa.php">
                <div class="form-group">
                    <label>Tipo de Cobrança *</label>
                    <select name="tipo" required>
                        <option value="">Selecione</option>
                        <option value="mensalidade">Mensalidade</option>
                        <option value="instalacao">Taxa de Instalação</option>
                        <option value="manutencao">Manutenção</option>
                        <option value="outros">Outros</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Gateway de Pagamento *</label>
                    <select name="gateway" required>
                        <option value="asaas">Asaas</option>
                        <option value="efi">Efí Bank</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Clientes *</label>
                    <select name="clientes" required>
                        <option value="todos_ativos">Todos os clientes ativos</option>
                        <option value="com_plano">Clientes com plano ativo</option>
                        <option value="sem_fatura">Clientes sem fatura do mês</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Valor Padrão (opcional)</label>
                    <input type="text" name="valor_padrao" class="money-mask" placeholder="Deixar em branco para usar valor do plano">
                </div>
                <div class="form-check">
                    <input type="checkbox" id="enviar_whatsapp" name="enviar_whatsapp" checked>
                    <label for="enviar_whatsapp">Enviar boleto por WhatsApp automaticamente</label>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalCobrancaMassa')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Gerar Cobranças</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        function receberPagamento(faturaId = null) {
            if(faturaId) {
                document.getElementById('receber_fatura_id').value = faturaId;
                openModal('modalReceber');
            } else {
                alert('Selecione pelo menos uma fatura para receber');
            }
        }
        
        function gerarCobrancaEmMassa() {
            openModal('modalCobrancaMassa');
        }
        
        function filterTable() {
            const searchInput = document.getElementById('search').value.toLowerCase();
            const statusFilter = document.getElementById('statusFilter').value;
            const rows = document.querySelectorAll('#faturasTable tbody tr');
            
            let totalSelecionado = 0;
            let temSelecionados = false;
            
            rows.forEach(row => {
                const cliente = row.dataset.cliente;
                const valor = row.dataset.valor;
                const status = row.dataset.status;
                const checkbox = row.querySelector('input[type="checkbox"]');
                
                let show = true;
                
                // Filtro de busca
                if(searchInput && !cliente.includes(searchInput)) {
                    show = false;
                }
                
                // Filtro de status
                if(statusFilter && statusFilter !== status) {
                    show = false;
                }
                
                row.style.display = show ? '' : 'none';
                
                // Calcular total dos selecionados visíveis
                if(show && checkbox && checkbox.checked) {
                    totalSelecionado += parseFloat(valor);
                    temSelecionados = true;
                }
            });
            
            // Atualizar total selecionado
            document.getElementById('totalSelecionado').textContent = totalSelecionado.toFixed(2).replace('.', ',');
            document.getElementById('totalSelecionadoContainer').style.display = temSelecionados ? 'block' : 'none';
        }
        
        function selecionarTodas() {
            const checkboxes = document.querySelectorAll('.fatura-checkbox');
            const checked = document.getElementById('selectAll').checked;
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = checked;
            });
            
            calcularTotais();
        }
        
        function calcularTotais() {
            const checkboxes = document.querySelectorAll('.fatura-checkbox:checked');
            let total = 0;
            
            checkboxes.forEach(checkbox => {
                const valor = parseFloat(checkbox.getAttribute('data-valor'));
                total += valor;
            });
            
            document.getElementById('totalSelecionado').textContent = total.toFixed(2).replace('.', ',');
            document.getElementById('totalSelecionadoContainer').style.display = total > 0 ? 'block' : 'none';
        }
        
        function receberSelecionadas() {
            const checkboxes = document.querySelectorAll('.fatura-checkbox:checked');
            
            if(checkboxes.length === 0) {
                alert('Selecione pelo menos uma fatura');
                return;
            }
            
            const ids = Array.from(checkboxes).map(cb => cb.value).join(',');
            const forma = prompt('Forma de pagamento (dinheiro/cartao/pix/boleto/transferencia):', 'pix');
            
            if(forma) {
                window.location.href = 'actions/receber_selecionadas.php?ids=' + ids + '&forma=' + forma;
            }
        }
        
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        window.onclick = function(event) {
            if(event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // Gráfico de Receita Mensal
        <?php if(count($receita_mensal) > 0): ?>
        const receitaCtx = document.getElementById('receitaChart').getContext('2d');
        new Chart(receitaCtx, {
            type: 'line',
             {
                labels: <?php echo json_encode(array_map(function($item) {
                    $meses = ['01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Abr', '05' => 'Mai', '06' => 'Jun', 
                               '07' => 'Jul', '08' => 'Ago', '09' => 'Set', '10' => 'Out', '11' => 'Nov', '12' => 'Dez'];
                    $parts = explode('-', $item['mes']);
                    return ($meses[$parts[1]] ?? $parts[1]) . '/' . substr($parts[0], 2);
                }, $receita_mensal)); ?>,
                datasets: [{
                    label: 'Receita Mensal (R$)',
                     <?php echo json_encode(array_column($receita_mensal, 'total')); ?>,
                    borderColor: 'rgb(75, 192, 192)',
                    backgroundColor: 'rgba(75, 192, 192, 0.1)',
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'R$ ' + value.toLocaleString('pt-BR');
                            }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'R$ ' + parseFloat(context.parsed.y).toLocaleString('pt-BR') + 
                                       ' (' + context.dataset.data[context.dataIndex] + ' faturas)';
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
        
        // Gráfico de Formas de Pagamento
        <?php if(count($formas_pagamento) > 0): ?>
        const pagamentoCtx = document.getElementById('pagamentoChart').getContext('2d');
        new Chart(pagamentoCtx, {
            type: 'doughnut',
             {
                labels: <?php echo json_encode(array_map(function($item) {
                    return ucfirst(str_replace('_', ' ', $item['forma_pagamento']));
                }, $formas_pagamento)); ?>,
                datasets: [{
                     <?php echo json_encode(array_column($formas_pagamento, 'quantidade')); ?>,
                    backgroundColor: [
                        'rgba(54, 162, 235, 0.8)',
                        'rgba(75, 192, 192, 0.8)',
                        'rgba(255, 206, 86, 0.8)',
                        'rgba(153, 102, 255, 0.8)',
                        'rgba(255, 159, 64, 0.8)',
                        'rgba(255, 99, 132, 0.8)'
                    ],
                    borderWidth: 1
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
        <?php endif; ?>
        
        // Inicializar máscaras
        document.addEventListener('DOMContentLoaded', function() {
            // Máscara de moeda
            const moneyInputs = document.querySelectorAll('.money-mask');
            moneyInputs.forEach(input => {
                input.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\D/g, '');
                    value = (value / 100).toFixed(2) + '';
                    value = value.replace(".", ",");
                    value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
                    
                    if(value.startsWith('.')) {
                        value = '0' + value;
                    }
                    
                    e.target.value = 'R$ ' + value;
                });
            });
        });
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>