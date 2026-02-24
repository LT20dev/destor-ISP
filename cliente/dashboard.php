<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('cliente');

$cliente_id = $auth->getPerfilId();

// Dados do cliente
$stmt = $db->prepare("
    SELECT c.*, u.email, cp.plano_id, p.nome as plano_nome, p.velocidade_download, p.velocidade_upload, p.preco
    FROM clientes c
    JOIN usuarios u ON c.usuario_id = u.id
    LEFT JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    LEFT JOIN planos p ON cp.plano_id = p.id
    WHERE c.id = :id
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$cliente = $stmt->fetch();

// Faturas pendentes
$stmt = $db->prepare("
    SELECT * FROM faturas 
    WHERE cliente_id = :id AND status = 'pendente' 
    ORDER BY data_vencimento ASC
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$faturas_pendentes = $stmt->fetchAll();

// Últimas faturas pagas
$stmt = $db->prepare("
    SELECT * FROM faturas 
    WHERE cliente_id = :id AND status = 'pago' 
    ORDER BY data_pagamento DESC 
    LIMIT 3
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$faturas_pagas = $stmt->fetchAll();

// Chamados abertos
$stmt = $db->prepare("
    SELECT * FROM ordens_servico 
    WHERE cliente_id = :id AND status IN ('aberta', 'agendada', 'executando') 
    ORDER BY data_agendamento DESC
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$chamados_abertos = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Painel | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/cliente.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="welcome-section">
            <h1>Bem-vindo, <?php echo $cliente['nome']; ?>!</h1>
            <p>Seu plano atual: <strong><?php echo $cliente['plano_nome'] ?? 'Nenhum plano contratado'; ?></strong></p>
        </div>
        
        <div class="dashboard-grid">
            <div class="card">
                <div class="card-header">
                    <h3>Meu Plano</h3>
                </div>
                <div class="card-body">
                    <?php if($cliente['plano_id']): ?>
                        <div class="plano-info">
                            <p><strong>Velocidade:</strong> <?php echo $cliente['velocidade_download']; ?>Mbps Download / <?php echo $cliente['velocidade_upload']; ?>Mbps Upload</p>
                            <p><strong>Valor Mensal:</strong> R$ <?php echo number_format($cliente['preco'], 2, ',', '.'); ?></p>
                            <p><strong>Status:</strong> <span class="status-ativo">Ativo</span></p>
                        </div>
                        
                        <a href="planos.php" class="btn btn-secondary">Ver Outros Planos</a>
                    <?php else: ?>
                        <p>Você ainda não possui um plano contratado.</p>
                        <a href="planos.php" class="btn btn-primary">Contratar Plano</a>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Teste de Velocidade</h3>
                </div>
                <div class="card-body">
                    <p>Clique no botão abaixo para testar sua velocidade de internet:</p>
                    <a href="https://fast.com/pt/" target="_blank" class="btn btn-success btn-block">
                        <i class="fas fa-tachometer-alt"></i> Testar Velocidade
                    </a>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Faturas Pendentes</h3>
                </div>
                <div class="card-body">
                    <?php if(count($faturas_pendentes) > 0): ?>
                        <ul class="faturas-list">
                            <?php foreach($faturas_pendentes as $fatura): ?>
                                <li>
                                    <strong>Vencimento:</strong> <?php echo date('d/m/Y', strtotime($fatura['data_vencimento'])); ?><br>
                                    <strong>Valor:</strong> R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?><br>
                                    <a href="<?php echo $fatura['link_boleto']; ?>" target="_blank" class="btn btn-sm btn-primary">Pagar</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>Nenhuma fatura pendente no momento.</p>
                    <?php endif; ?>
                </div>
            </div>
            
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
                                    <strong>Valor:</strong> R$ <?php echo number_format($fatura['valor'], 2, ',', '.'); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>Nenhuma fatura paga recentemente.</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Meus Chamados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($chamados_abertos) > 0): ?>
                        <ul class="chamados-list">
                            <?php foreach($chamados_abertos as $chamado): ?>
                                <li>
                                    <strong>Tipo:</strong> <?php echo ucfirst($chamado['tipo']); ?><br>
                                    <strong>Status:</strong> 
                                    <span class="status-badge status-<?php echo $chamado['status']; ?>">
                                        <?php echo ucfirst($chamado['status']); ?>
                                    </span><br>
                                    <strong>Data:</strong> <?php echo date('d/m/Y H:i', strtotime($chamado['data_agendamento'])); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <a href="chamados.php" class="btn btn-primary btn-block">Abrir Novo Chamado</a>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Desbloqueio em Confiança</h3>
                </div>
                <div class="card-body">
                    <p>Se você está com dificuldades para pagar sua fatura, entre em contato conosco para solicitar um desbloqueio temporário.</p>
                    <button class="btn btn-warning btn-block" onclick="solicitarDesbloqueio()">
                        <i class="fas fa-unlock"></i> Solicitar Desbloqueio
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function solicitarDesbloqueio() {
            if(confirm('Deseja solicitar um desbloqueio em confiança?')) {
                // Aqui você pode implementar a lógica para enviar a solicitação
                alert('Solicitação enviada! Entraremos em contato em breve.');
            }
        }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>