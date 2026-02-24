<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('tecnico');

$tecnico_id = $auth->getPerfilId();

// Estatísticas
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_abertas,
        SUM(CASE WHEN status = 'agendada' THEN 1 ELSE 0 END) as agendadas,
        SUM(CASE WHEN status = 'executando' THEN 1 ELSE 0 END) as executando,
        SUM(CASE WHEN status = 'concluida' THEN 1 ELSE 0 END) as concluidas
    FROM ordens_servico 
    WHERE tecnico_id = :id AND data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
");
$stmt->bindParam(':id', $tecnico_id);
$stmt->execute();
$stats = $stmt->fetch();

// OS Abertas
$stmt = $db->prepare("
    SELECT os.*, c.nome as cliente_nome, c.telefone, c.endereco 
    FROM ordens_servico os 
    JOIN clientes c ON os.cliente_id = c.id 
    WHERE os.tecnico_id = :id AND os.status IN ('aberta', 'agendada', 'executando') 
    ORDER BY os.data_agendamento ASC
");
$stmt->bindParam(':id', $tecnico_id);
$stmt->execute();
$ordens_abertas = $stmt->fetchAll();

// OS Concluídas recentemente
$stmt = $db->prepare("
    SELECT os.*, c.nome as cliente_nome 
    FROM ordens_servico os 
    JOIN clientes c ON os.cliente_id = c.id 
    WHERE os.tecnico_id = :id AND os.status = 'concluida' 
    ORDER BY os.data_execucao DESC 
    LIMIT 5
");
$stmt->bindParam(':id', $tecnico_id);
$stmt->execute();
$ordens_concluidas = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Técnico | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <h1>Dashboard Técnico</h1>
        
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon os"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['total_abertas']; ?></h3>
                    <p>OS Abertas (30 dias)</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['agendadas']; ?></h3>
                    <p>Agendadas</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon technicians"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['executando']; ?></h3>
                    <p>Em Execução</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon clients"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['concluidas']; ?></h3>
                    <p>Concluídas</p>
                </div>
            </div>
        </div>
        
        <div class="dashboard-grid">
            <!-- Ordens de Serviço Abertas -->
            <div class="card">
                <div class="card-header">
                    <h3>Ordens de Serviço Abertas</h3>
                </div>
                <div class="card-body">
                    <?php if(count($ordens_abertas) > 0): ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Cliente</th>
                                    <th>Tipo</th>
                                    <th>Data</th>
                                    <th>Status</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($ordens_abertas as $os): ?>
                                    <tr>
                                        <td><?php echo $os['id']; ?></td>
                                        <td><?php echo $os['cliente_nome']; ?></td>
                                        <td><?php echo ucfirst($os['tipo']); ?></td>
                                        <td><?php echo date('d/m H:i', strtotime($os['data_agendamento'])); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $os['status']; ?>">
                                                <?php echo ucfirst($os['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-info" onclick="viewOS(<?php echo $os['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if($os['status'] == 'agendada'): ?>
                                                <button class="btn btn-sm btn-warning" onclick="iniciarOS(<?php echo $os['id']; ?>)">
                                                    <i class="fas fa-play"></i> Iniciar
                                                </button>
                                            <?php elseif($os['status'] == 'executando'): ?>
                                                <button class="btn btn-sm btn-success" onclick="concluirOS(<?php echo $os['id']; ?>)">
                                                    <i class="fas fa-check"></i> Concluir
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="text-center">Nenhuma ordem de serviço aberta no momento.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Ordens Concluídas -->
            <div class="card">
                <div class="card-header">
                    <h3>Recentemente Concluídas</h3>
                </div>
                <div class="card-body">
                    <?php if(count($ordens_concluidas) > 0): ?>
                        <ul class="chamados-list">
                            <?php foreach($ordens_concluidas as $os): ?>
                                <li>
                                    <strong>OS #<?php echo $os['id']; ?> - <?php echo ucfirst($os['tipo']); ?></strong><br>
                                    <strong>Cliente:</strong> <?php echo $os['cliente_nome']; ?><br>
                                    <strong>Data:</strong> <?php echo date('d/m/Y', strtotime($os['data_execucao'])); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-center">Nenhuma ordem concluída recentemente.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/tecnicos.js"></script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>