<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// Período
$inicio = $_GET['inicio'] ?? date('Y-m-01');
$fim = $_GET['fim'] ?? date('Y-m-t');

// Dados do relatório
$stmt = $db->prepare("
    SELECT 
        DATE_FORMAT(data_vencimento, '%Y-%m-%d') as data,
        SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END) as recebido,
        SUM(CASE WHEN status IN ('pendente', 'vencido') THEN valor ELSE 0 END) as pendente,
        COUNT(CASE WHEN status = 'pago' THEN 1 END) as qtd_pagas,
        COUNT(CASE WHEN status IN ('pendente', 'vencido') THEN 1 END) as qtd_pendentes
    FROM faturas
    WHERE data_vencimento BETWEEN :inicio AND :fim
    GROUP BY DATE_FORMAT(data_vencimento, '%Y-%m-%d')
    ORDER BY data ASC
");
$stmt->bindParam(':inicio', $inicio);
$stmt->bindParam(':fim', $fim);
$stmt->execute();
$dados_diarios = $stmt->fetchAll();

// Resumo geral
$stmt = $db->prepare("
    SELECT 
        SUM(valor) as total_gerado,
        SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END) as total_recebido,
        SUM(CASE WHEN status IN ('pendente', 'vencido') THEN valor ELSE 0 END) as total_pendente,
        COUNT(*) as total_faturas,
        COUNT(CASE WHEN status = 'pago' THEN 1 END) as faturas_pagas,
        COUNT(CASE WHEN status IN ('pendente', 'vencido') THEN 1 END) as faturas_pendentes,
        AVG(CASE WHEN status = 'pago' THEN valor ELSE NULL END) as ticket_medio
    FROM faturas
    WHERE data_vencimento BETWEEN :inicio AND :fim
");
$stmt->bindParam(':inicio', $inicio);
$stmt->bindParam(':fim', $fim);
$stmt->execute();
$resumo = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório Financeiro | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Relatório Financeiro Detalhado</h1>
            <a href="financeiro.php" class="btn btn-secondary">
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
                <div class="stat-icon money"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($resumo['total_recebido'], 2, ',', '.'); ?></h3>
                    <p>Total Recebido</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($resumo['total_pendente'], 2, ',', '.'); ?></h3>
                    <p>Total Pendente</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon clients"></div>
                <div class="stat-info">
                    <h3><?php echo $resumo['faturas_pagas']; ?> / <?php echo $resumo['total_faturas']; ?></h3>
                    <p>Taxa de Pagamento</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon online"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($resumo['ticket_medio'], 2, ',', '.'); ?></h3>
                    <p>Ticket Médio</p>
                </div>
            </div>
        </div>
        
        <!-- Gráfico -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Evolução Diária</h3>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="evolucaoChart"></canvas>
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
                                <th>Recebido</th>
                                <th>Pendente</th>
                                <th>Faturas Pagas</th>
                                <th>Faturas Pendentes</th>
                                <th>Total do Dia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($dados_diarios as $dia): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($dia['data'])); ?></td>
                                <td>R$ <?php echo number_format($dia['recebido'], 2, ',', '.'); ?></td>
                                <td>R$ <?php echo number_format($dia['pendente'], 2, ',', '.'); ?></td>
                                <td><?php echo $dia['qtd_pagas']; ?></td>
                                <td><?php echo $dia['qtd_pendentes']; ?></td>
                                <td><strong>R$ <?php echo number_format($dia['recebido'] + $dia['pendente'], 2, ',', '.'); ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th>R$ <?php echo number_format($resumo['total_recebido'], 2, ',', '.'); ?></th>
                                <th>R$ <?php echo number_format($resumo['total_pendente'], 2, ',', '.'); ?></th>
                                <th><?php echo $resumo['faturas_pagas']; ?></th>
                                <th><?php echo $resumo['faturas_pendentes']; ?></th>
                                <th><strong>R$ <?php echo number_format($resumo['total_gerado'], 2, ',', '.'); ?></strong></th>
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
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Gráfico de evolução
        <?php if(count($dados_diarios) > 0): ?>
        const ctx = document.getElementById('evolucaoChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
             {
                labels: <?php echo json_encode(array_map(function($item) {
                    return date('d/m', strtotime($item['data']));
                }, $dados_diarios)); ?>,
                datasets: [
                    {
                        label: 'Recebido',
                         <?php echo json_encode(array_column($dados_diarios, 'recebido')); ?>,
                        borderColor: 'rgb(16, 185, 129)',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        fill: true,
                        tension: 0.3
                    },
                    {
                        label: 'Pendente',
                         <?php echo json_encode(array_column($dados_diarios, 'pendente')); ?>,
                        borderColor: 'rgb(248, 113, 113)',
                        backgroundColor: 'rgba(248, 113, 113, 0.1)',
                        fill: true,
                        tension: 0.3
                    }
                ]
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
                }
            }
        });
        <?php endif; ?>
        
        function exportarExcel() {
            window.location.href = 'actions/exportar_relatorio.php?inicio=<?php echo $inicio; ?>&fim=<?php echo $fim; ?>&formato=excel';
        }
        
        function exportarPDF() {
            window.location.href = 'actions/exportar_relatorio.php?inicio=<?php echo $inicio; ?>&fim=<?php echo $fim; ?>&formato=pdf';
        }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>