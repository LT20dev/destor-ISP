<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// ============================================
// ESTATÍSTICAS COMPLETAS
// ============================================

// Estatísticas principais
$stmt = $db->query("
    SELECT 
        (SELECT COUNT(*) FROM clientes WHERE status = 'ativo') as clientes_ativos,
        (SELECT COUNT(*) FROM clientes WHERE status IN ('inativo', 'bloqueado')) as clientes_inativos,
        (SELECT COUNT(*) FROM clientes WHERE status = 'bloqueado') as clientes_bloqueados,
        (SELECT COUNT(*) FROM tecnicos WHERE status = 'ativo') as tecnicos_ativos,
        (SELECT COUNT(*) FROM tecnicos WHERE status = 'ferias') as tecnicos_ferias,
        (SELECT COUNT(*) FROM ordens_servico WHERE status = 'aberta') as os_abertas,
        (SELECT COUNT(*) FROM ordens_servico WHERE status = 'agendada') as os_agendadas,
        (SELECT COUNT(*) FROM ordens_servico WHERE status = 'executando') as os_executando,
        (SELECT COUNT(*) FROM faturas WHERE status = 'pendente') as faturas_pendentes,
        (SELECT COUNT(*) FROM faturas WHERE status = 'vencido') as faturas_vencidas,
        (SELECT COUNT(*) FROM faturas WHERE status = 'pago' AND data_pagamento >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) as faturas_pagas_30d,
        (SELECT COUNT(*) FROM monitoramento_mikrotik WHERE status = 'online') as clientes_online,
        (SELECT COUNT(*) FROM monitoramento_mikrotik WHERE status = 'offline') as clientes_offline
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Financeiro - mês atual
$inicio_mes = date('Y-m-01');
$fim_mes = date('Y-m-t');

$stmt = $db->prepare("
    SELECT 
        SUM(CASE WHEN status = 'pago' AND data_pagamento BETWEEN :inicio AND :fim THEN valor ELSE 0 END) as recebido_mes,
        SUM(CASE WHEN status = 'pendente' AND data_vencimento BETWEEN :inicio AND :fim THEN valor ELSE 0 END) as pendente_total,
        SUM(CASE WHEN status = 'vencido' AND data_vencimento BETWEEN :inicio AND :fim THEN valor ELSE 0 END) as vencido_total,
        COUNT(CASE WHEN status = 'pendente' AND data_vencimento BETWEEN :inicio AND :fim THEN 1 END) as qtd_pendentes,
        COUNT(CASE WHEN status = 'vencido' AND data_vencimento BETWEEN :inicio AND :fim THEN 1 END) as qtd_vencidas,
        AVG(CASE WHEN status = 'pago' AND data_pagamento BETWEEN :inicio AND :fim THEN valor ELSE NULL END) as ticket_medio
    FROM faturas
");
$stmt->bindParam(':inicio', $inicio_mes);
$stmt->bindParam(':fim', $fim_mes);
$stmt->execute();
$financeiro = $stmt->fetch(PDO::FETCH_ASSOC);

// Total de clientes (ativos + inativos/bloqueados)
$stats['total_clientes'] = (int)(($stats['clientes_ativos'] ?? 0) + ($stats['clientes_inativos'] ?? 0));

// Total de assinantes (clientes com plano ativo)
$stmt = $db->query("
    SELECT COUNT(DISTINCT cp.cliente_id) as total_assinantes
    FROM clientes_planos cp
    JOIN clientes c ON cp.cliente_id = c.id
    WHERE cp.status = 'ativo'
      AND c.status = 'ativo'
");
$assinantesRow = $stmt->fetch(PDO::FETCH_ASSOC);
$stats['total_assinantes'] = (int)($assinantesRow['total_assinantes'] ?? 0);

// Assinaturas que precisam de faturas (sem fatura de mensalidade no mês)
$mes_atual_inicio = date('Y-m-01');
$stmt = $db->prepare("
    SELECT COUNT(DISTINCT c.id) as assinaturas_sem_fatura
    FROM clientes c
    JOIN usuarios u ON c.usuario_id = u.id
    JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    JOIN planos p ON cp.plano_id = p.id
    WHERE c.status = 'ativo'
      AND c.id NOT IN (
          SELECT cliente_id FROM faturas 
          WHERE data_vencimento >= :mes_inicio
            AND tipo = 'mensalidade'
      )
");
$stmt->bindParam(':mes_inicio', $mes_atual_inicio);
$stmt->execute();
$assinaturasSemFaturaRow = $stmt->fetch(PDO::FETCH_ASSOC);
$stats['assinaturas_sem_fatura'] = (int)($assinaturasSemFaturaRow['assinaturas_sem_fatura'] ?? 0);

// Chamados (ordens de serviço) em aberto e concluídos
$stmt = $db->query("
    SELECT 
        SUM(CASE WHEN status IN ('aberta','agendada','executando') THEN 1 ELSE 0 END) as chamados_abertos,
        SUM(CASE WHEN status = 'concluida' THEN 1 ELSE 0 END) as chamados_concluidos
    FROM ordens_servico
");
$chamados_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Dados para gráfico de receita (últimos 6 meses)
$stmt = $db->query("
    SELECT 
        DATE_FORMAT(data_pagamento, '%Y-%m') as mes,
        SUM(valor) as total_receita,
        COUNT(*) as qtd_faturas,
        AVG(valor) as media_ticket
    FROM faturas 
    WHERE status = 'pago' 
        AND data_pagamento >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(data_pagamento, '%Y-%m')
    ORDER BY mes ASC
");
$receita_mensal = $stmt->fetchAll(PDO::FETCH_ASSOC);

// OS por status (últimos 30 dias)
$stmt = $db->query("
    SELECT 
        status,
        COUNT(*) as quantidade,
        SUM(CASE WHEN prioridade = 'urgente' THEN 1 ELSE 0 END) as urgentes
    FROM ordens_servico 
    WHERE data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY status
");
$os_por_status = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Técnicos com mais OS abertas
$stmt = $db->query("
    SELECT 
        t.nome,
        t.id,
        COUNT(os.id) as os_abertas,
        SUM(CASE WHEN os.status = 'agendada' THEN 1 ELSE 0 END) as agendadas,
        SUM(CASE WHEN os.status = 'executando' THEN 1 ELSE 0 END) as executando
    FROM tecnicos t
    LEFT JOIN ordens_servico os ON t.id = os.tecnico_id 
        AND os.status IN ('aberta', 'agendada', 'executando')
    WHERE t.status = 'ativo'
    GROUP BY t.id, t.nome
    ORDER BY os_abertas DESC
    LIMIT 5
");
$top_tecnicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Clientes com maior valor em aberto
$stmt = $db->query("
    SELECT 
        c.nome,
        c.id,
        SUM(f.valor) as total_devido,
        COUNT(f.id) as qtd_faturas,
        MAX(f.data_vencimento) as proximo_vencimento
    FROM faturas f
    JOIN clientes c ON f.cliente_id = c.id
    WHERE f.status IN ('pendente', 'vencido')
    GROUP BY c.id, c.nome
    ORDER BY total_devido DESC
    LIMIT 5
");
$maiores_devedores = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ordens de serviço recentes
$stmt = $db->query("
    SELECT os.*, c.nome as cliente_nome, c.telefone, t.nome as tecnico_nome,
           p.nome as plano_nome
    FROM ordens_servico os
    LEFT JOIN clientes c ON os.cliente_id = c.id
    LEFT JOIN tecnicos t ON os.tecnico_id = t.id
    LEFT JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    LEFT JOIN planos p ON cp.plano_id = p.id
    ORDER BY os.data_agendamento DESC
    LIMIT 10
");
$ordens_recentes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Alertas importantes
$alertas = [];

// Clientes bloqueados
if($stats['clientes_bloqueados'] > 0) {
    $alertas[] = [
        'tipo' => 'warning',
        'titulo' => 'Clientes Bloqueados',
        'mensagem' => "{$stats['clientes_bloqueados']} clientes estão bloqueados por inadimplência.",
        'icone' => 'fa-lock'
    ];
}

// Faturas vencidas
if($stats['faturas_vencidas'] > 0) {
    $alertas[] = [
        'tipo' => 'danger',
        'titulo' => 'Faturas Vencidas',
        'mensagem' => "{$stats['faturas_vencidas']} faturas estão vencidas. Total: R$ " . number_format($financeiro['vencido_total'], 2, ',', '.'),
        'icone' => 'fa-exclamation-triangle'
    ];
}

// OS urgentes
$stmt = $db->query("
    SELECT COUNT(*) as urgentes 
    FROM ordens_servico 
    WHERE status IN ('aberta', 'agendada') 
        AND prioridade = 'urgente'
");
$urgentes = $stmt->fetch(PDO::FETCH_ASSOC);
if($urgentes['urgentes'] > 0) {
    $alertas[] = [
        'tipo' => 'danger',
        'titulo' => 'Ordens Urgentes',
        'mensagem' => "{$urgentes['urgentes']} ordens de serviço com prioridade URGENTE aguardando atendimento.",
        'icone' => 'fa-bolt'
    ];
}

// Estoque baixo
$stmt = $db->query("
    SELECT COUNT(*) as baixo_estoque 
    FROM materiais 
    WHERE quantidade <= 5 AND quantidade > 0
");
$estoque_baixo = $stmt->fetch(PDO::FETCH_ASSOC);
if($estoque_baixo['baixo_estoque'] > 0) {
    $alertas[] = [
        'tipo' => 'warning',
        'titulo' => 'Estoque Baixo',
        'mensagem' => "{$estoque_baixo['baixo_estoque']} materiais estão com estoque baixo.",
        'icone' => 'fa-boxes'
    ];
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Admin | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <!-- Bem-vindo -->
        <div class="welcome-banner">
            <div class="welcome-content">
                <h1><i class="fas fa-tachometer-alt"></i> Dashboard Administrativo</h1>
                <p>Bem-vindo, <strong><?php echo $_SESSION['user_nome']; ?></strong>! Aqui está o resumo das atividades de hoje.</p>
                <span class="data-atual"><?php echo date('d/m/Y H:i'); ?></span>
            </div>
        </div>
        
        <!-- Alertas -->
        <?php if(count($alertas) > 0): ?>
        <div class="alerts-container">
            <?php foreach($alertas as $alerta): ?>
            <div class="alert alert-<?php echo $alerta['tipo']; ?> alert-dismissible">
                <i class="fas <?php echo $alerta['icone']; ?>"></i>
                <div class="alert-content">
                    <strong><?php echo $alerta['titulo']; ?></strong>
                    <p><?php echo $alerta['mensagem']; ?></p>
                </div>
                <button class="alert-close" onclick="this.parentElement.style.display='none'">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        
        <div class="dashboard-layout">
            <div class="dashboard-modules">
                <div class="dashboard-section">
                    <h2><i class="fas fa-th-large"></i> Módulos do Sistema</h2>
                    <div class="modules-grid">
                <div class="card">
                    <div class="card-header">
                        <h3>Clientes</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="clientes.php" class="btn">
                                <i class="fas fa-users"></i>
                                <span>Clientes</span>
                            </a>
                            <a href="clientes.php" class="btn">
                                <i class="fas fa-file-signature"></i>
                                <span>Assinaturas</span>
                            </a>
                            <a href="monitoramento.php" class="btn">
                                <i class="fas fa-plug"></i>
                                <span>Clientes Conectados</span>
                            </a>
                            <a href="modelos_contrato.php" class="btn">
                                <i class="fas fa-copy"></i>
                                <span>Modelos de Contrato</span>
                            </a>
                            <a href="contratos.php" class="btn">
                                <i class="fas fa-file-contract"></i>
                                <span>Contratos</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Administração</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="dici.php" class="btn">
                                <i class="fas fa-file-export"></i>
                                <span>Gerar Arquivo DICI</span>
                            </a>
                            <a href="cargos.php" class="btn">
                                <i class="fas fa-briefcase"></i>
                                <span>Cargos</span>
                            </a>
                            <a href="chamados.php" class="btn">
                                <i class="fas fa-headset"></i>
                                <span>Chamados</span>
                            </a>
                            <a href="setores.php" class="btn">
                                <i class="fas fa-layer-group"></i>
                                <span>Setores</span>
                            </a>
                            <a href="config.php" class="btn">
                                <i class="fas fa-building"></i>
                                <span>Dados do Provedor</span>
                            </a>
                            <a href="usuarios.php" class="btn">
                                <i class="fas fa-user-shield"></i>
                                <span>Usuários</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Sistema</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="historico_atividades.php" class="btn">
                                <i class="fas fa-history"></i>
                                <span>Histórico de Atividades</span>
                            </a>
                            <a href="funcionalidades.php" class="btn">
                                <i class="fas fa-list-check"></i>
                                <span>Funcionalidades</span>
                            </a>
                            <a href="config.php" class="btn">
                                <i class="fab fa-whatsapp"></i>
                                <span>Configurações do WhatsApp</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Financeiro</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="financeiro_categorias.php" class="btn">
                                <i class="fas fa-tags"></i>
                                <span>Categorias</span>
                            </a>
                            <a href="contas_pagar.php" class="btn">
                                <i class="fas fa-money-check-alt"></i>
                                <span>Contas a Pagar</span>
                            </a>
                            <a href="financeiro.php" class="btn">
                                <i class="fas fa-file-invoice-dollar"></i>
                                <span>Faturas - Asaas</span>
                            </a>
                            <a href="financeiro.php" class="btn">
                                <i class="fas fa-file-invoice"></i>
                                <span>Faturas - EfíBank</span>
                            </a>
                            <a href="config.php" class="btn">
                                <i class="fas fa-credit-card"></i>
                                <span>Plataformas de Recebimento</span>
                            </a>
                            <a href="relatorio_financeiro.php" class="btn">
                                <i class="fas fa-chart-bar"></i>
                                <span>Relatórios</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Rede</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="config.php" class="btn">
                                <i class="fas fa-server"></i>
                                <span>Servidores/Mikrotik's</span>
                            </a>
                            <a href="olts.php" class="btn">
                                <i class="fas fa-broadcast-tower"></i>
                                <span>OLT's</span>
                            </a>
                            <a href="monitoramento.php" class="btn">
                                <i class="fas fa-network-wired"></i>
                                <span>Interfaces</span>
                            </a>
                            <a href="ip_pools.php" class="btn">
                                <i class="fas fa-project-diagram"></i>
                                <span>IP Pools</span>
                            </a>
                            <a href="planos_rede.php" class="btn">
                                <i class="fas fa-layer-group"></i>
                                <span>Planos</span>
                            </a>
                            <a href="logs_mikrotik.php" class="btn">
                                <i class="fas fa-scroll"></i>
                                <span>Logs dos Mikrotik's</span>
                            </a>
                            <a href="monitoramento.php" class="btn">
                                <i class="fas fa-eye"></i>
                                <span>Monitoramento das Interfaces</span>
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h3>Fiscal</h3>
                    </div>
                    <div class="card-body">
                        <div class="module-links">
                            <a href="config.php" class="btn">
                                <i class="fas fa-file-invoice"></i>
                                <span>Configurações Fiscais</span>
                            </a>
                            <a href="nfcoms.php" class="btn">
                                <i class="fas fa-file-contract"></i>
                                <span>NFComs</span>
                            </a>
                        </div>
                    </div>
                </div>
                    </div>
                </div>
            </div>
            
            <div class="dashboard-main">
                <!-- Resumo Financeiro -->
        <div class="dashboard-section">
            <h2><i class="fas fa-chart-line"></i> Resumo Financeiro (Mês atual)</h2>
                    <div class="dashboard-stats financeiro-stats">
                        <div class="stat-card">
                            <div class="stat-icon money"></div>
                            <div class="stat-info">
                        <h3>R$ <?php echo number_format($financeiro['recebido_mes'] ?? 0, 2, ',', '.'); ?></h3>
                        <p>Recebido no mês</p>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon alert"></div>
                            <div class="stat-info">
                                <h3>R$ <?php echo number_format($financeiro['pendente_total'] ?? 0, 2, ',', '.'); ?></h3>
                        <p>Em aberto (mês)</p>
                                <small class="stat-detail"><?php echo $financeiro['qtd_pendentes']; ?> faturas</small>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon offline"></div>
                            <div class="stat-info">
                                <h3>R$ <?php echo number_format($financeiro['vencido_total'] ?? 0, 2, ',', '.'); ?></h3>
                        <p>Inadimplentes (mês)</p>
                                <small class="stat-detail"><?php echo $financeiro['qtd_vencidas']; ?> faturas</small>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon clients"></div>
                            <div class="stat-info">
                                <h3>R$ <?php echo number_format($financeiro['ticket_medio'] ?? 0, 2, ',', '.'); ?></h3>
                                <p>Ticket Médio</p>
                                <small class="stat-detail"><?php echo $stats['faturas_pagas_30d']; ?> pagas</small>
                            </div>
                        </div>
                
                <div class="stat-card">
                    <div class="stat-icon alert"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['assinaturas_sem_fatura'] ?? 0; ?></h3>
                        <p>Assinaturas sem fatura</p>
                        <small class="stat-detail">Clientes com plano sem cobrança no mês</small>
                    </div>
                </div>
                    </div>
                </div>
                
                <!-- Estatísticas Gerais -->
        <div class="dashboard-section">
            <h2><i class="fas fa-chart-bar"></i> Estatísticas Gerais</h2>
            <div class="dashboard-stats">
                <div class="stat-card">
                    <div class="stat-icon clients"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_clientes'] ?? 0; ?></h3>
                        <p>Total de Clientes</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon clients"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['total_assinantes'] ?? 0; ?></h3>
                        <p>Total de Assinantes</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon online"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['clientes_online']; ?></h3>
                        <p>Clientes Online</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon offline"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['clientes_offline']; ?></h3>
                        <p>Clientes Offline</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon alert"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['clientes_bloqueados']; ?></h3>
                        <p>Clientes Bloqueados</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon os"></div>
                    <div class="stat-info">
                        <h3><?php echo $chamados_stats['chamados_abertos'] ?? 0; ?></h3>
                        <p>Chamados em Aberto</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon tools"></div>
                    <div class="stat-info">
                        <h3><?php echo $chamados_stats['chamados_concluidos'] ?? 0; ?></h3>
                        <p>Chamados Concluídos</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon technicians"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['tecnicos_ativos']; ?></h3>
                        <p>Técnicos Ativos</p>
                        <small class="stat-detail"><?php echo $stats['tecnicos_ferias']; ?> em férias</small>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon os"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['os_abertas']; ?></h3>
                        <p>OS Abertas</p>
                        <small class="stat-detail"><?php echo $stats['os_agendadas']; ?> agendadas</small>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon tools"></div>
                    <div class="stat-info">
                        <h3><?php echo $stats['os_executando']; ?></h3>
                        <p>OS em Execução</p>
                    </div>
                </div>
            </div>
        </div>
                
                <!-- Gráficos -->
                <div class="dashboard-section">
                    <h2><i class="fas fa-chart-pie"></i> Análises e Gráficos</h2>
                    <div class="dashboard-charts">
                        <div class="chart-container">
                            <h3><i class="fas fa-calendar-alt"></i> Receita Mensal (Últimos 6 meses)</h3>
                            <canvas id="receitaChart"></canvas>
                        </div>
                        
                        <div class="chart-container">
                            <h3><i class="fas fa-tasks"></i> Status das Ordens de Serviço</h3>
                            <canvas id="osStatusChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Top Técnicos -->
                <div class="dashboard-section">
                    <h2><i class="fas fa-user-cog"></i> Top 5 Técnicos (OS em aberto)</h2>
                    <div class="top-list">
                <?php foreach($top_tecnicos as $index => $tecnico): ?>
                <div class="list-item">
                    <div class="list-rank"><?php echo $index + 1; ?></div>
                    <div class="list-info">
                        <h4><?php echo htmlspecialchars($tecnico['nome']); ?></h4>
                        <div class="list-stats">
                            <span><i class="fas fa-tasks"></i> <?php echo $tecnico['os_abertas']; ?> OS totais</span>
                            <span><i class="fas fa-clock"></i> <?php echo $tecnico['agendadas']; ?> agendadas</span>
                            <span><i class="fas fa-play"></i> <?php echo $tecnico['executando']; ?> em execução</span>
                        </div>
                    </div>
                    <a href="tecnicos.php" class="btn btn-sm btn-info">Ver Perfil</a>
                </div>
                <?php endforeach; ?>
            </div>
                </div>
                
                <!-- Maiores Devedores -->
                <div class="dashboard-section">
                    <h2><i class="fas fa-exclamation-triangle"></i> Maiores Devedores</h2>
                    <div class="top-list">
                <?php foreach($maiores_devedores as $index => $devedor): ?>
                <div class="list-item alert-item">
                    <div class="list-rank"><?php echo $index + 1; ?></div>
                    <div class="list-info">
                        <h4><?php echo htmlspecialchars($devedor['nome']); ?></h4>
                        <div class="list-stats">
                            <span><i class="fas fa-file-invoice-dollar"></i> R$ <?php echo number_format($devedor['total_devido'], 2, ',', '.'); ?> total</span>
                            <span><i class="fas fa-list"></i> <?php echo $devedor['qtd_faturas']; ?> faturas</span>
                            <span><i class="fas fa-calendar"></i> Próximo: <?php echo date('d/m', strtotime($devedor['proximo_vencimento'])); ?></span>
                        </div>
                    </div>
                    <div class="btn-group">
                        <button class="btn btn-sm btn-warning" onclick="alert('WhatsApp em desenvolvimento')">
                            <i class="fab fa-whatsapp"></i>
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="alert('Bloquear em desenvolvimento')">
                            <i class="fas fa-lock"></i>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
                </div>
                
                <!-- Ordens de Serviço Recentes -->
                <div class="dashboard-section">
                    <h2><i class="fas fa-history"></i> Ordens de Serviço Recentes</h2>
                    <div class="card">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Cliente</th>
                                            <th>Plano</th>
                                            <th>Tipo</th>
                                            <th>Técnico</th>
                                            <th>Data/Hora</th>
                                            <th>Status</th>
                                            <th>Prioridade</th>
                                            <th>Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($ordens_recentes as $os): ?>
                                        <tr>
                                            <td><strong>#<?php echo $os['id']; ?></strong></td>
                                            <td><?php echo htmlspecialchars($os['cliente_nome']); ?></td>
                                            <td><small><?php echo htmlspecialchars($os['plano_nome'] ?? '-'); ?></small></td>
                                            <td>
                                                <span class="badge badge-<?php echo $os['tipo'] == 'instalacao' ? 'primary' : ($os['tipo'] == 'manutencao' ? 'warning' : 'info'); ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $os['tipo'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $os['tecnico_nome'] ?? '<span class="text-muted">Não atribuído</span>'; ?></td>
                                            <td><?php echo date('d/m H:i', strtotime($os['data_agendamento'])); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $os['status']; ?>">
                                                    <?php echo ucfirst($os['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="priority-badge priority-<?php echo $os['prioridade']; ?>">
                                                    <?php echo ucfirst($os['prioridade']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="ordens_servico.php?id=<?php echo $os['id']; ?>" class="btn btn-sm btn-info">
                                                    <i class="fas fa-eye"></i> Ver
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function moduloEmDesenvolvimento(nome) {
            alert('Módulo "' + nome + '" ainda está em desenvolvimento.');
        }
        
        // Gráfico de Receita Mensal
        <?php if(count($receita_mensal) > 0): ?>
        const receitaCtx = document.getElementById('receitaChart').getContext('2d');
        new Chart(receitaCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_map(function($item) {
                    $meses = ['01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Abr', '05' => 'Mai', '06' => 'Jun',
                               '07' => 'Jul', '08' => 'Ago', '09' => 'Set', '10' => 'Out', '11' => 'Nov', '12' => 'Dez'];
                    $parts = explode('-', $item['mes']);
                    return ($meses[$parts[1]] ?? $parts[1]) . '/' . substr($parts[0], 2);
                }, $receita_mensal)); ?>,
                datasets: [{
                    label: 'Receita (R$)',
                    data: <?php echo json_encode(array_column($receita_mensal, 'total_receita')); ?>,
                    borderColor: 'rgb(54, 162, 235)',
                    backgroundColor: 'rgba(54, 162, 235, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: 'rgb(54, 162, 235)',
                    pointBorderColor: '#fff',
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderColor: 'rgb(54, 162, 235)'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const index = context.dataIndex;
                                const qtd = <?php echo json_encode(array_column($receita_mensal, 'qtd_faturas')); ?>[index];
                                const media = <?php echo json_encode(array_column($receita_mensal, 'media_ticket')); ?>[index];
                                return [
                                    `Receita: R$ ${context.parsed.y.toLocaleString('pt-BR')}`,
                                    `Faturas: ${qtd}`,
                                    `Ticket Médio: R$ ${parseFloat(media).toFixed(2)}`
                                ];
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'R$ ' + value.toLocaleString('pt-BR');
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
        
        // Gráfico de Status das OS
        <?php if(count($os_por_status) > 0): ?>
        const osStatusCtx = document.getElementById('osStatusChart').getContext('2d');
        new Chart(osStatusCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_map(function($item) {
                    return ucfirst($item['status']);
                }, $os_por_status)); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($os_por_status, 'quantidade')); ?>,
                    backgroundColor: [
                        'rgba(245, 158, 11, 0.8)',  // agendada
                        'rgba(59, 130, 246, 0.8)',  // executando
                        'rgba(16, 185, 129, 0.8)',  // concluida
                        'rgba(248, 113, 113, 0.8)', // aberta
                        'rgba(107, 114, 128, 0.8)'  // cancelada
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const index = context.dataIndex;
                                const urgentes = <?php echo json_encode(array_column($os_por_status, 'urgentes')); ?>[index];
                                return [
                                    `${context.label}: ${context.parsed}`,
                                    `Urgentes: ${urgentes}`
                                ];
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>

<style>
.welcome-banner {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 2rem;
    border-radius: 12px;
    margin-bottom: 2rem;
    box-shadow: 0 4px 20px rgba(102, 126, 234, 0.3);
}

.welcome-content h1 {
    font-size: 2rem;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 10px;
}

.welcome-content h1 i {
    font-size: 2rem;
}

.welcome-content p {
    font-size: 1.1rem;
    opacity: 0.95;
    margin-bottom: 0.5rem;
}

.data-atual {
    display: inline-block;
    background: rgba(255, 255, 255, 0.2);
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.9rem;
    margin-top: 1rem;
}

.alerts-container {
    margin-bottom: 2rem;
}

.alert {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem 1.5rem;
    border-radius: 8px;
    margin-bottom: 1rem;
    border-left: 4px solid;
}

.alert i {
    font-size: 1.5rem;
    min-width: 30px;
}

.alert-content strong {
    display: block;
    margin-bottom: 0.25rem;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border-left-color: #10b981;
}

.alert-warning {
    background: #ffedd5;
    color: #9a3412;
    border-left-color: #f59e0b;
}

.alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border-left-color: #ef4444;
}

.alert-info {
    background: #dbeafe;
    color: #1e40af;
    border-left-color: #3b82f6;
}

.alert-dismissible {
    position: relative;
    padding-right: 3rem;
}

.alert-close {
    position: absolute;
    right: 1rem;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    font-size: 1.2rem;
    cursor: pointer;
    color: inherit;
    opacity: 0.7;
    transition: opacity 0.3s;
}

.alert-close:hover {
    opacity: 1;
}

.dashboard-section {
    margin-bottom: 2.5rem;
}

.dashboard-section h2 {
    font-size: 1.5rem;
    color: #1f2937;
    margin-bottom: 1.5rem;
    padding-bottom: 0.75rem;
    border-bottom: 2px solid #e5e7eb;
    display: flex;
    align-items: center;
    gap: 10px;
}

.dashboard-section h2 i {
    color: #667eea;
}

.financeiro-stats {
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}

.stat-detail {
    display: block;
    font-size: 0.85rem;
    color: #6b7280;
    margin-top: 0.25rem;
}

.top-list {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.list-item {
    background: white;
    padding: 1.25rem;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 1.5rem;
    transition: all 0.3s;
    border-left: 4px solid #667eea;
}

.list-item:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
}

.list-item.alert-item {
    border-left-color: #ef4444;
}

.list-rank {
    background: #667eea;
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1.25rem;
    flex-shrink: 0;
}

.list-info {
    flex: 1;
}

.list-info h4 {
    margin: 0 0 0.5rem 0;
    color: #1f2937;
    font-size: 1.1rem;
}

.list-stats {
    display: flex;
    gap: 1.5rem;
    flex-wrap: wrap;
    font-size: 0.9rem;
    color: #6b7280;
}

.list-stats span {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.list-stats i {
    color: #667eea;
    font-size: 0.9rem;
}

.table-responsive {
    overflow-x: auto;
}

.badge {
    display: inline-block;
    padding: 0.375rem 0.875rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.badge-primary {
    background: #dbeafe;
    color: #1e40af;
}

.badge-warning {
    background: #ffedd5;
    color: #c2410c;
}

.badge-info {
    background: #dbeafe;
    color: #1e40af;
}

.priority-badge {
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.priority-baixa {
    background: #dbeafe;
    color: #1e40af;
}

.priority-media {
    background: #ffedd5;
    color: #c2410c;
}

.priority-alta {
    background: #fed7aa;
    color: #9a3412;
}

.priority-urgente {
    background: #fecaca;
    color: #991b1b;
    font-weight: 700;
}

.tools {
    background: #10b981;
    color: white;
}
.modules-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.module-links {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.module-links .btn {
    background: #f3f4f6;
    color: #111827;
}

.module-links .btn:hover {
    background: #e5e7eb;
}
.dashboard-layout {
    display: block;
}

.dashboard-modules {
    margin-bottom: 2rem;
}

@media (max-width: 768px) {
    .dashboard-layout {
        display: flex;
        gap: 1.5rem;
        align-items: flex-start;
    }
    
    .dashboard-modules {
        width: 230px;
        flex-shrink: 0;
        margin-bottom: 0;
    }
    
    .modules-grid {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    
    .modules-grid .card {
        box-shadow: none;
    }
    
    .dashboard-main {
        flex: 1;
    }
}
</style>
