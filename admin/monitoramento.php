<?php
require_once '../config/database.php';
require_once '../config/mikrotik.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');
$mikrotik = new Mikrotik($db);

$realtime_stats = $mikrotik->getRealTimeStats();
$traffic_stats = $mikrotik->getTrafficStats();
$online_users = $mikrotik->getClientesOnline();
$pppoe_users = $mikrotik->getPPPoEUsers();
$dhcp_leases = $mikrotik->getDHCPLeases();

if (!is_array($online_users)) {
    $online_users = [];
}
if (!is_array($pppoe_users)) {
    $pppoe_users = [];
}
if (!is_array($dhcp_leases)) {
    $dhcp_leases = [];
}

usort($online_users, function($a, $b) {
    $ua = strtolower($a['user'] ?? '');
    $ub = strtolower($b['user'] ?? '');
    if ($ua === $ub) {
        $ia = $a['address'] ?? '';
        $ib = $b['address'] ?? '';
        return strcmp($ia, $ib);
    }
    return strcmp($ua, $ub);
});

usort($pppoe_users, function($a, $b) {
    $na = strtolower($a['name'] ?? '');
    $nb = strtolower($b['name'] ?? '');
    return strcmp($na, $nb);
});

usort($dhcp_leases, function($a, $b) {
    $ha = strtolower($a['host-name'] ?? $a['address'] ?? '');
    $hb = strtolower($b['host-name'] ?? $b['address'] ?? '');
    return strcmp($ha, $hb);
});

$mikrotik->atualizarMonitoramento($db, $online_users);

$stmt = $db->query("
    SELECT 
        DATE(ultima_atualizacao) as data,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'online' THEN 1 ELSE 0 END) as online,
        SUM(CASE WHEN status = 'offline' THEN 1 ELSE 0 END) as offline
    FROM monitoramento_mikrotik
    WHERE ultima_atualizacao >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(ultima_atualizacao)
    ORDER BY data ASC
");
$historico = $stmt->fetchAll();

$cpu_usage = isset($realtime_stats['cpu']) ? (float)$realtime_stats['cpu'] : 0;
$mem_used = $realtime_stats['memory']['used'] ?? 0;
$mem_total = $realtime_stats['memory']['total'] ?? 0;
$mem_percent = $mem_total > 0 ? ($mem_used / $mem_total) * 100 : 0;
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoramento | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <div>
                <h1><i class="fas fa-network-wired"></i> Monitoramento em Tempo Real</h1>
                <p style="color: var(--gray-color); margin-top: 0.25rem;">Acompanhe em tempo real o status do seu Mikrotik.</p>
            </div>
            <div class="text-right">
                <span class="badge badge-primary">Atualizado em <?php echo date('d/m/Y H:i'); ?></span>
            </div>
        </div>
        
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon online">
                    <i class="fas fa-user-friends"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo count($online_users); ?></h3>
                    <p>Clientes online</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert">
                    <i class="fas fa-microchip"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($cpu_usage, 0); ?>%</h3>
                    <p>Uso de CPU</p>
                    <div class="progress-bar mt-1">
                        <div class="progress" style="width: <?php echo max(0, min(100, $cpu_usage)); ?>%"></div>
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon money">
                    <i class="fas fa-memory"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($mem_percent, 0); ?>%</h3>
                    <p>Uso de memória</p>
                    <div class="progress-bar mt-1">
                        <div class="progress" style="width: <?php echo max(0, min(100, $mem_percent)); ?>%"></div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="monitoring-charts">
            <div class="chart-container">
                <canvas id="clientesChart"></canvas>
            </div>
            
            <div class="chart-container">
                <canvas id="trafficChart"></canvas>
            </div>
        </div>
        
        <div class="tabs">
            <button class="tab-btn active" onclick="showTab('online')">Clientes Online</button>
            <button class="tab-btn" onclick="showTab('pppoe')">Usuários PPPoE</button>
            <button class="tab-btn" onclick="showTab('dhcp')">DHCP Leases</button>
        </div>
        
        <div id="online-tab" class="tab-content active">
            <table class="table">
                <thead>
                    <tr>
                        <th>IP</th>
                        <th>MAC</th>
                        <th>Usuário</th>
                        <th>Tempo Online</th>
                        <th>Bytes Up/Down</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($online_users as $user): ?>
                    <tr>
                        <td><?php echo $user['address'] ?? '-'; ?></td>
                        <td><?php echo $user['mac-address'] ?? '-'; ?></td>
                        <td><?php echo $user['user'] ?? '-'; ?></td>
                        <td><?php echo $user['uptime'] ?? '-'; ?></td>
                        <td>
                            <?php echo $user['bytes-in'] ?? '0'; ?> / 
                            <?php echo $user['bytes-out'] ?? '0'; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div id="pppoe-tab" class="tab-content">
            <table class="table">
                <thead>
                    <tr>
                        <th>Usuário</th>
                        <th>Perfil</th>
                        <th>Status</th>
                        <th>Última Conexão</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($pppoe_users as $user): ?>
                    <tr>
                        <td><?php echo $user['name']; ?></td>
                        <td><?php echo $user['profile']; ?></td>
                        <td>
                            <?php if(isset($user['disabled']) && $user['disabled'] == 'yes'): ?>
                                <span class="status-inativo">Desativado</span>
                            <?php else: ?>
                                <span class="status-ativo">Ativo</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $user['last-seen'] ?? '-'; ?></td>
                        <td>
                            <button class="btn btn-sm btn-info" onclick="toggleUser('<?php echo $user['name']; ?>')">
                                <?php echo (isset($user['disabled']) && $user['disabled'] == 'yes') ? 'Ativar' : 'Desativar'; ?>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div id="dhcp-tab" class="tab-content">
            <table class="table">
                <thead>
                    <tr>
                        <th>IP</th>
                        <th>MAC</th>
                        <th>Hostname</th>
                        <th>Expira em</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($dhcp_leases as $lease): ?>
                    <tr>
                        <td><?php echo $lease['address']; ?></td>
                        <td><?php echo $lease['mac-address']; ?></td>
                        <td><?php echo $lease['host-name'] ?? '-'; ?></td>
                        <td><?php echo $lease['expires-after'] ?? '-'; ?></td>
                        <td>
                            <?php if($lease['status'] == 'bound'): ?>
                                <span class="status-ativo">Ativo</span>
                            <?php else: ?>
                                <span class="status-inativo"><?php echo $lease['status']; ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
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
        
        function toggleUser(username) {
            if(confirm('Deseja alterar o status deste usuário?')) {
                window.location.href = 'actions/toggle_pppoe.php?username=' + encodeURIComponent(username);
            }
        }
        
        // Gráfico de Clientes Online/Offline
        const ctx1 = document.getElementById('clientesChart').getContext('2d');
        new Chart(ctx1, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($historico, 'data')); ?>,
                datasets: [
                    {
                        label: 'Online',
                        data: <?php echo json_encode(array_column($historico, 'online')); ?>,
                        borderColor: 'rgb(75, 192, 192)',
                        tension: 0.1
                    },
                    {
                        label: 'Offline',
                        data: <?php echo json_encode(array_column($historico, 'offline')); ?>,
                        borderColor: 'rgb(255, 99, 132)',
                        tension: 0.1
                    }
                ]
            }
        });
        
        // Gráfico de Tráfego
        const ctx2 = document.getElementById('trafficChart').getContext('2d');
        new Chart(ctx2, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($traffic_stats, 'name')); ?>,
                datasets: [
                    {
                        label: 'Upload (Bytes)',
                        data: <?php echo json_encode(array_column($traffic_stats, 'tx')); ?>,
                        backgroundColor: 'rgba(54, 162, 235, 0.5)'
                    },
                    {
                        label: 'Download (Bytes)',
                        data: <?php echo json_encode(array_column($traffic_stats, 'rx')); ?>,
                        backgroundColor: 'rgba(75, 192, 192, 0.5)'
                    }
                ]
            }
        });
        
        // Atualizar a cada 30 segundos
        setInterval(function() {
            location.reload();
        }, 30000);
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>
