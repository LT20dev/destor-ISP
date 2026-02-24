<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('cliente');

$cliente_id = $auth->getPerfilId();

// Obter faturas
$stmt = $db->prepare("
    SELECT * FROM faturas 
    WHERE cliente_id = :id 
    ORDER BY data_vencimento DESC
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$faturas = $stmt->fetchAll();

// Faturas pendentes
$stmt = $db->prepare("
    SELECT * FROM faturas 
    WHERE cliente_id = :id AND status = 'pendente' 
    ORDER BY data_vencimento ASC
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$faturas_pendentes = $stmt->fetchAll();

// Faturas pagas
$stmt = $db->prepare("
    SELECT * FROM faturas 
    WHERE cliente_id = :id AND status = 'pago' 
    ORDER BY data_pagamento DESC 
    LIMIT 5
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$faturas_pagas = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minhas Faturas | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/cliente.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <h1>Minhas Faturas</h1>
        
        <div class="dashboard-grid">
            <!-- Faturas Pendentes -->
            <div class="card">
                <div class="card-header">
                    <h3>Faturas Pendentes</h3>
                </div>
                <div class="card-body">
                    <?php if(count($faturas_pendentes) > 0): ?>
                        <?php foreach($faturas_pendentes as $fatura): ?>
                            <div class="fatura-item">
                                <div class="fatura-info">
                                    <strong>Vencimento:</strong> <?php echo date('d/m/Y', strtotime($fatura['data_vencimento'])); ?><br>
                                    <strong>Valor:</strong> R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?><br>
                                    <strong>Status:</strong> 
                                    <span class="status-badge status-<?php echo $fatura['status']; ?>">
                                        <?php echo ucfirst($fatura['status']); ?>
                                    </span>
                                </div>
                                <div class="fatura-actions">
                                    <?php if($fatura['link_boleto']): ?>
                                        <a href="<?php echo $fatura['link_boleto']; ?>" target="_blank" class="btn btn-sm btn-primary">
                                            <i class="fas fa-file-pdf"></i> Boleto
                                        </a>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-success" onclick="pagarFatura(<?php echo $fatura['id']; ?>)">
                                        <i class="fas fa-money-bill"></i> Pagar
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-center">Nenhuma fatura pendente no momento.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Faturas Pagas -->
            <div class="card">
                <div class="card-header">
                    <h3>Últimas Faturas Pagas</h3>
                </div>
                <div class="card-body">
                    <?php if(count($faturas_pagas) > 0): ?>
                        <ul class="faturas-list">
                            <?php foreach($faturas_pagas as $fatura): ?>
                                <li>
                                    <strong>Data:</strong> <?php echo date('d/m/Y', strtotime($fatura['data_pagamento'])); ?><br>
                                    <strong>Valor:</strong> R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?><br>
                                    <strong>Status:</strong> 
                                    <span class="status-badge status-<?php echo $fatura['status']; ?>">
                                        <?php echo ucfirst($fatura['status']); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-center">Nenhuma fatura paga recentemente.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Histórico Completo -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Histórico de Faturas</h3>
            </div>
            <div class="card-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Data Vencimento</th>
                            <th>Valor</th>
                            <th>Status</th>
                            <th>Data Pagamento</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($faturas as $fatura): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($fatura['data_vencimento'])); ?></td>
                                <td>R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $fatura['status']; ?>">
                                        <?php echo ucfirst($fatura['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $fatura['data_pagamento'] ? date('d/m/Y', strtotime($fatura['data_pagamento'])) : '-'; ?>
                                </td>
                                <td>
                                    <?php if($fatura['link_boleto']): ?>
                                        <a href="<?php echo $fatura['link_boleto']; ?>" target="_blank" class="btn btn-sm btn-primary">
                                            <i class="fas fa-file-pdf"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
        function pagarFatura(faturaId) {
            if(confirm('Deseja pagar esta fatura agora?')) {
                // Aqui você pode redirecionar para uma página de pagamento ou gateway
                alert('Redirecionando para pagamento...');
                // window.location.href = 'pagamento.php?fatura_id=' + faturaId;
            }
        }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>