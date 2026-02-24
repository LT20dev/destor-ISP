<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// Período
$inicio = isset($_GET['inicio']) ? $_GET['inicio'] : date('Y-m-01');
$fim = isset($_GET['fim']) ? $_GET['fim'] : date('Y-m-t');

// Dados do relatório
$stmt = $db->prepare("
    SELECT 
        DATE_FORMAT(data_envio, '%Y-%m-%d') as data,
        tipo,
        status,
        COUNT(*) as quantidade
    FROM mensagens
    WHERE data_envio BETWEEN :inicio AND :fim
    GROUP BY DATE_FORMAT(data_envio, '%Y-%m-%d'), tipo, status
    ORDER BY data ASC, tipo ASC
");
$stmt->bindParam(':inicio', $inicio);
$stmt->bindParam(':fim', $fim);
$stmt->execute();
$dados_diarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Resumo geral
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_mensagens,
        COUNT(DISTINCT remetente_id) as remetentes_unicos,
        COUNT(DISTINCT destinatario_id) as destinatarios_unicos,
        SUM(CASE WHEN tipo = 'whatsapp' THEN 1 ELSE 0 END) as whatsapp_count,
        SUM(CASE WHEN tipo = 'email' THEN 1 ELSE 0 END) as email_count,
        SUM(CASE WHEN tipo = 'sistema' THEN 1 ELSE 0 END) as sistema_count,
        SUM(CASE WHEN status = 'enviada' THEN 1 ELSE 0 END) as enviadas,
        SUM(CASE WHEN status = 'entregue' THEN 1 ELSE 0 END) as entregues,
        SUM(CASE WHEN status = 'lida' THEN 1 ELSE 0 END) as lidas,
        SUM(CASE WHEN status = 'falha' THEN 1 ELSE 0 END) as falhas
    FROM mensagens
    WHERE data_envio BETWEEN :inicio AND :fim
");
$stmt->bindParam(':inicio', $inicio);
$stmt->bindParam(':fim', $fim);
$stmt->execute();
$resumo = $stmt->fetch(PDO::FETCH_ASSOC);

// Top 10 destinatários mais mensagens
$stmt = $db->prepare("
    SELECT 
        u.nome,
        COUNT(*) as total_mensagens,
        SUM(CASE WHEN m.status = 'falha' THEN 1 ELSE 0 END) as falhas
    FROM mensagens m
    JOIN usuarios u ON m.destinatario_id = u.id
    WHERE m.data_envio BETWEEN :inicio AND :fim
    GROUP BY u.id, u.nome
    ORDER BY total_mensagens DESC
    LIMIT 10
");
$stmt->bindParam(':inicio', $inicio);
$stmt->bindParam(':fim', $fim);
$stmt->execute();
$top_destinatarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório de Mensagens | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Relatório de Mensagens</h1>
            <a href="mensagens.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Filtro de Período</h3>
            </div>
            <div class="card-body">
                <form method="GET" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data Inicial</label>
                            <input type="date" name="inicio" value="<?php echo $inicio; ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Data Final</label>
                            <input type="date" name="fim" value="<?php echo $fim; ?>" required>
                        </div>
                        <div class="form-group" style="align-self: flex-end;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Filtrar
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Resumo -->
        <div class="dashboard-stats" style="margin-top: 1.5rem;">
            <div class="stat-card">
                <div class="stat-icon message"></div>
                <div class="stat-info">
                    <h3><?php echo $resumo['total_mensagens']; ?></h3>
                    <p>Total de Mensagens</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon check"></div>
                <div class="stat-info">
                    <h3><?php echo $resumo['enviadas']; ?></h3>
                    <p>Enviadas com Sucesso</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon whatsapp"></div>
                <div class="stat-info">
                    <h3><?php echo $resumo['whatsapp_count']; ?></h3>
                    <p>WhatsApp</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon email"></div>
                <div class="stat-info">
                    <h3><?php echo $resumo['email_count']; ?></h3>
                    <p>Email</p>
                </div>
            </div>
        </div>
        
        <!-- Tabela Detalhada -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Detalhamento Diário</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Tipo</th>
                                <th>Status</th>
                                <th>Quantidade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($dados_diarios as $dia): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($dia['data'])); ?></td>
                                <td>
                                    <?php if($dia['tipo'] == 'whatsapp'): ?>
                                        <i class="fab fa-whatsapp" style="color: #25D366;"></i> WhatsApp
                                    <?php elseif($dia['tipo'] == 'email'): ?>
                                        <i class="fas fa-envelope" style="color: #D44646;"></i> Email
                                    <?php else: ?>
                                        <i class="fas fa-bell" style="color: #667eea;"></i> Sistema
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $dia['status']; ?>">
                                        <?php echo ucfirst($dia['status']); ?>
                                    </span>
                                </td>
                                <td><strong><?php echo $dia['quantidade']; ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th colspan="2"></th>
                                <th><strong><?php echo $resumo['total_mensagens']; ?></strong></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                
                <div class="btn-group" style="margin-top: 1rem;">
                    <button class="btn btn-secondary" onclick="window.print()">
                        <i class="fas fa-print"></i> Imprimir
                    </button>
                    <button class="btn btn-success" onclick="exportarExcel()">
                        <i class="fas fa-file-excel"></i> Exportar Excel
                    </button>
                    <button class="btn btn-danger" onclick="exportarPDF()">
                        <i class="fas fa-file-pdf"></i> Exportar PDF
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Top Destinatários -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Top 10 Destinatários (Mais Mensagens Recebidas)</h3>
            </div>
            <div class="card-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Posição</th>
                            <th>Destinatário</th>
                            <th>Total de Mensagens</th>
                            <th>Falhas</th>
                            <th>Taxa de Sucesso</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($top_destinatarios as $index => $dest): ?>
                        <tr>
                            <td><strong><?php echo $index + 1; ?>º</strong></td>
                            <td><?php echo htmlspecialchars($dest['nome']); ?></td>
                            <td><?php echo $dest['total_mensagens']; ?></td>
                            <td><?php echo $dest['falhas']; ?></td>
                            <td>
                                <?php 
                                $taxa = $dest['total_mensagens'] > 0 ? 
                                    (($dest['total_mensagens'] - $dest['falhas']) / $dest['total_mensagens']) * 100 : 0;
                                ?>
                                <span class="badge badge-<?php echo $taxa >= 90 ? 'success' : ($taxa >= 70 ? 'warning' : 'danger'); ?>">
                                    <?php echo number_format($taxa, 1); ?>%
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
        function exportarExcel() {
            alert('Exportação Excel em desenvolvimento');
        }
        
        function exportarPDF() {
            alert('Exportação PDF em desenvolvimento');
        }
    </script>
    
    <style>
        .whatsapp { background: #25D366; color: white; }
        .email { background: #D44646; color: white; }
    </style>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>