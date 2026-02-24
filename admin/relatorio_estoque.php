<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// Obter todos os materiais
$stmt = $db->query("
    SELECT m.*, 
           (SELECT COUNT(*) FROM uso_materiais um WHERE um.material_id = m.id) as total_usos,
           (SELECT SUM(um.quantidade) FROM uso_materiais um WHERE um.material_id = m.id) as total_consumido
    FROM materiais m
    ORDER BY m.tipo, m.nome
");
$materiais = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas gerais
$stmt = $db->query("
    SELECT 
        COUNT(*) as total_itens,
        SUM(quantidade) as total_quantidade,
        SUM(quantidade * valor_unitario) as valor_total,
        AVG(valor_unitario) as media_valor,
        MIN(quantidade) as menor_quantidade,
        MAX(quantidade) as maior_quantidade
    FROM materiais
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório de Estoque | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h2>Relatório de Estoque Completo</h2>
                <p style="margin-top: 10px; font-size: 0.9rem;">
                    Data: <?php echo date('d/m/Y H:i'); ?><br>
                    Período: Todos os materiais cadastrados
                </p>
            </div>
            <div class="card-body">
                <!-- Resumo Geral -->
                <div class="dashboard-stats">
                    <div class="stat-card">
                        <div class="stat-icon boxes"></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['total_itens']; ?></h3>
                            <p>Total de Itens</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon clients"></div>
                        <div class="stat-info">
                            <h3><?php echo $stats['total_quantidade']; ?></h3>
                            <p>Unidades em Estoque</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon money"></div>
                        <div class="stat-info">
                            <h3>R$ <?php echo number_format($stats['valor_total'], 2, ',', '.'); ?></h3>
                            <p>Valor Total</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon alert"></div>
                        <div class="stat-info">
                            <h3><?php echo number_format($stats['media_valor'], 2, ',', '.'); ?></h3>
                            <p>Média por Item</p>
                        </div>
                    </div>
                </div>
                
                <!-- Tabela Detalhada -->
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Material</th>
                            <th>Tipo</th>
                            <th>Quantidade</th>
                            <th>Unidade</th>
                            <th>Valor Unitário</th>
                            <th>Valor Total</th>
                            <th>Usos</th>
                            <th>Consumido</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($materiais as $material): ?>
                        <tr>
                            <td><?php echo $material['id']; ?></td>
                            <td><?php echo htmlspecialchars($material['nome']); ?></td>
                            <td><?php echo formatarTipo($material['tipo']); ?></td>
                            <td><strong><?php echo $material['quantidade']; ?></strong></td>
                            <td><?php echo $material['unidade']; ?></td>
                            <td>R$ <?php echo number_format($material['valor_unitario'], 2, ',', '.'); ?></td>
                            <td><strong>R$ <?php echo number_format($material['quantidade'] * $material['valor_unitario'], 2, ',', '.'); ?></strong></td>
                            <td><?php echo $material['total_usos']; ?></td>
                            <td><?php echo $material['total_consumido'] ?? 0; ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $material['status']; ?>">
                                    <?php echo ucfirst($material['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6" style="text-align: right;">Total Geral:</th>
                            <th><strong>R$ <?php echo number_format($stats['valor_total'], 2, ',', '.'); ?></strong></th>
                            <th colspan="3"></th>
                        </tr>
                    </tfoot>
                </table>
                
                <div class="no-print" style="margin-top: 20px;">
                    <button class="btn btn-secondary" onclick="window.print()">
                        <i class="fas fa-print"></i> Imprimir Relatório
                    </button>
                    <button class="btn btn-success" onclick="exportarExcel()">
                        <i class="fas fa-file-excel"></i> Exportar Excel
                    </button>
                    <a href="estoque.php" class="btn btn-primary">
                        <i class="fas fa-arrow-left"></i> Voltar ao Estoque
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function exportarExcel() {
            alert('Funcionalidade de exportação em desenvolvimento');
        }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>