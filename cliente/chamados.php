<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('cliente');

$cliente_id = $auth->getPerfilId();

// Processar formulário de novo chamado
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'abrir_chamado') {
        $tipo = $_POST['tipo'];
        $descricao = $_POST['descricao'];
        $endereco = $_POST['endereco'] ?? '';
        $prioridade = $_POST['prioridade'] ?? 'media';
        
        try {
            $stmt = $db->prepare("
                INSERT INTO ordens_servico (cliente_id, tipo, descricao, endereco, status, prioridade, data_agendamento) 
                VALUES (:cliente_id, :tipo, :descricao, :endereco, 'aberta', :prioridade, NOW())
            ");
            $stmt->bindParam(':cliente_id', $cliente_id);
            $stmt->bindParam(':tipo', $tipo);
            $stmt->bindParam(':descricao', $descricao);
            $stmt->bindParam(':endereco', $endereco);
            $stmt->bindParam(':prioridade', $prioridade);
            $stmt->execute();
            
            $_SESSION['success'] = 'Chamado aberto com sucesso! Em breve entraremos em contato.';
            header('Location: chamados.php');
            exit();
            
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao abrir chamado: ' . $e->getMessage();
        }
    }
}

// Obter chamados do cliente
$stmt = $db->prepare("
    SELECT os.*, t.nome as tecnico_nome 
    FROM ordens_servico os 
    LEFT JOIN tecnicos t ON os.tecnico_id = t.id 
    WHERE os.cliente_id = :id 
    ORDER BY os.data_agendamento DESC
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$chamados = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Chamados | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/cliente.css">
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Meus Chamados</h1>
            <button class="btn btn-primary" onclick="openModal('modalChamado')">
                <i class="fas fa-plus"></i> Novo Chamado
            </button>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(count($chamados) > 0): ?>
            <div class="chamados-list">
                <?php foreach($chamados as $chamado): ?>
                    <div class="chamado-item">
                        <div class="chamado-header">
                            <strong><?php echo ucfirst($chamado['tipo']); ?></strong>
                            <span class="status-badge status-<?php echo $chamado['status']; ?>">
                                <?php echo ucfirst($chamado['status']); ?>
                            </span>
                        </div>
                        <div class="chamado-body">
                            <p><strong>Descrição:</strong> <?php echo $chamado['descricao']; ?></p>
                            <?php if($chamado['endereco']): ?>
                                <p><strong>Endereço:</strong> <?php echo $chamado['endereco']; ?></p>
                            <?php endif; ?>
                            <p><strong>Data:</strong> <?php echo date('d/m/Y H:i', strtotime($chamado['data_agendamento'])); ?></p>
                            <?php if($chamado['tecnico_nome']): ?>
                                <p><strong>Técnico:</strong> <?php echo $chamado['tecnico_nome']; ?></p>
                            <?php endif; ?>
                            <?php if($chamado['observacoes']): ?>
                                <p><strong>Observações:</strong> <?php echo $chamado['observacoes']; ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <p>Você ainda não possui chamados. Clique no botão acima para abrir um novo chamado.</p>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal de Novo Chamado -->
    <div id="modalChamado" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Abrir Novo Chamado</h2>
                <span class="close" onclick="closeModal('modalChamado')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="abrir_chamado">
                <div class="form-group">
                    <label>Tipo de Chamado *</label>
                    <select name="tipo" required>
                        <option value="">Selecione</option>
                        <option value="instalacao">Instalação</option>
                        <option value="manutencao">Manutenção</option>
                        <option value="visita_tecnica">Visita Técnica</option>
                        <option value="suporte">Suporte</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Descrição *</label>
                    <textarea name="descricao" required placeholder="Descreva o problema ou solicitação..."></textarea>
                </div>
                <div class="form-group">
                    <label>Endereço para atendimento</label>
                    <input type="text" name="endereco" placeholder="Deixe em branco se for o endereço cadastrado">
                </div>
                <div class="form-group">
                    <label>Prioridade</label>
                    <select name="prioridade">
                        <option value="baixa">Baixa</option>
                        <option value="media" selected>Média</option>
                        <option value="alta">Alta</option>
                        <option value="urgente">Urgente</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalChamado')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Abrir Chamado</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script>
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
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>