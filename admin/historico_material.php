<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if(!isset($_GET['id'])) {
    header('Location: estoque.php');
    exit();
}

$material_id = intval($_GET['id']);

// Obter dados do material
$stmt = $db->prepare("SELECT * FROM materiais WHERE id = :id");
$stmt->bindParam(':id', $material_id);
$stmt->execute();
$material = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$material) {
    header('Location: estoque.php');
    exit();
}

// Obter histórico de movimentações
$stmt = $db->prepare("
    SELECT um.*, os.id as os_id, os.tipo as os_tipo, os.status as os_status,
           c.nome as cliente_nome, t.nome as tecnico_nome
    FROM uso_materiais um
    LEFT JOIN ordens_servico os ON um.ordem_servico_id = os.id
    LEFT JOIN clientes c ON os.cliente_id = c.id
    LEFT JOIN tecnicos t ON os.tecnico_id = t.id
    WHERE um.material_id = :material_id
    ORDER BY um.data_uso DESC
");
$stmt->bindParam(':material_id', $material_id);
$stmt->execute();
$historico = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas do material
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_movimentacoes,
        SUM(quantidade) as total_consumido,
        (SELECT quantidade FROM materiais WHERE id = :material_id) as estoque_atual
    FROM uso_materiais
    WHERE material_id = :material_id
");
$stmt->bindParam(':material_id', $material_id);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico - <?php echo $material['nome']; ?> | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>
                <i class="fas fa-history"></i> 
                Histórico de <?php echo htmlspecialchars($material['nome']); ?>
            </h1>
            <a href="estoque.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
        
        <!-- Informações do Material -->
        <div class="card">
            <div class="card-header">
                <h3>Informações do Material</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <strong>Nome:</strong> <?php echo htmlspecialchars($material['nome']); ?>
                    </div>
                    <div class="form-group">
                        <strong>Tipo:</strong> <?php echo formatarTipo($material['tipo']); ?>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <strong>Estoque Atual:</strong> 
                        <span style="font-size: 1.5rem; font-weight: bold; color: #10b981;">
                            <?php echo $material['quantidade']; ?> <?php echo $material['unidade']; ?>
                        </span>
                    </div>
                    <div class="form-group">
                        <strong>Valor Unitário:</strong> R$ <?php echo number_format($material['valor_unitario'], 2, ',', '.'); ?>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <strong>Total Consumido:</strong> <?php echo $stats['total_consumido'] ?? 0; ?> <?php echo $material['unidade']; ?>
                    </div>
                    <div class="form-group">
                        <strong>Movimentações:</strong> <?php echo $stats['total_movimentacoes']; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Histórico de Movimentações -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Histórico de Movimentações</h3>
            </div>
            <div class="card-body">
                <?php if(count($historico) > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Quantidade</th>
                                <th>OS #</th>
                                <th>Tipo OS</th>
                                <th>Técnico</th>
                                <th>Cliente</th>
                                <th>Status OS</th>
                                <th>Observações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($historico as $mov): ?>
                            <tr>
                                <td><?php echo date('d/m/Y H:i', strtotime($mov['data_uso'])); ?></td>
                                <td><strong><?php echo $mov['quantidade']; ?></strong></td>
                                <td>
                                    <?php if($mov['os_id']): ?>
                                        <a href="ordens_servico.php?os=<?php echo $mov['os_id']; ?>" class="btn btn-sm btn-info">
                                            #<?php echo $mov['os_id']; ?>
                                        </a>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $mov['os_tipo'] ? ucfirst(str_replace('_', ' ', $mov['os_tipo'])) : '-'; ?></td>
                                <td><?php echo $mov['tecnico_nome'] ?? '-'; ?></td>
                                <td><?php echo $mov['cliente_nome'] ?? '-'; ?></td>
                                <td>
                                    <?php if($mov['os_status']): ?>
                                        <span class="status-badge status-<?php echo $mov['os_status']; ?>">
                                            <?php echo ucfirst($mov['os_status']); ?>
                                        </span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $mov['observacoes'] ?? '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center">Nenhuma movimentação registrada para este material.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>