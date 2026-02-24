<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('tecnico');

$tecnico_id = $auth->getPerfilId();

// Processar ações
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'iniciar_os') {
        $os_id = $_POST['os_id'];
        
        try {
            $stmt = $db->prepare("
                UPDATE ordens_servico 
                SET status = 'executando', 
                    data_execucao = NOW() 
                WHERE id = :id AND tecnico_id = :tecnico_id
            ");
            $stmt->bindParam(':id', $os_id);
            $stmt->bindParam(':tecnico_id', $tecnico_id);
            $stmt->execute();
            
            $_SESSION['success'] = 'Ordem de serviço iniciada com sucesso!';
            
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao iniciar OS: ' . $e->getMessage();
        }
        
        header('Location: ordens_servico.php');
        exit();
        
    } elseif($action === 'concluir_os') {
        $os_id = $_POST['os_id'];
        $observacoes = $_POST['observacoes'] ?? '';
        
        try {
            $stmt = $db->prepare("
                UPDATE ordens_servico 
                SET status = 'concluida', 
                    observacoes = CONCAT(observacoes, '\n', :obs), 
                    data_execucao = NOW() 
                WHERE id = :id AND tecnico_id = :tecnico_id
            ");
            $stmt->bindParam(':obs', $observacoes);
            $stmt->bindParam(':id', $os_id);
            $stmt->bindParam(':tecnico_id', $tecnico_id);
            $stmt->execute();
            
            $_SESSION['success'] = 'Ordem de serviço concluída com sucesso!';
            
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao concluir OS: ' . $e->getMessage();
        }
        
        header('Location: ordens_servico.php');
        exit();
        
    } elseif($action === 'cancelar_os') {
        $os_id = $_POST['os_id'];
        $motivo = $_POST['motivo'] ?? '';
        
        try {
            $stmt = $db->prepare("
                UPDATE ordens_servico 
                SET status = 'cancelada', 
                    observacoes = CONCAT(observacoes, '\nCancelado: ', :motivo) 
                WHERE id = :id AND tecnico_id = :tecnico_id
            ");
            $stmt->bindParam(':motivo', $motivo);
            $stmt->bindParam(':id', $os_id);
            $stmt->bindParam(':tecnico_id', $tecnico_id);
            $stmt->execute();
            
            $_SESSION['success'] = 'Ordem de serviço cancelada!';
            
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao cancelar OS: ' . $e->getMessage();
        }
        
        header('Location: ordens_servico.php');
        exit();
    }
}

// Filtrar por status
$status_filter = $_GET['status'] ?? 'ativas';
$data_filter = $_GET['data'] ?? 'todas';

// Construir query
$query = "
    SELECT os.*, c.nome as cliente_nome, c.telefone, c.endereco, c.bairro, c.cidade, c.estado, c.cep,
           p.nome as plano_nome
    FROM ordens_servico os
    JOIN clientes c ON os.cliente_id = c.id
    LEFT JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    LEFT JOIN planos p ON cp.plano_id = p.id
    WHERE os.tecnico_id = :tecnico_id
";

$params = [':tecnico_id' => $tecnico_id];

// Filtro de status
if($status_filter == 'ativas') {
    $query .= " AND os.status IN ('aberta', 'agendada', 'executando')";
} elseif($status_filter != 'todas') {
    $query .= " AND os.status = :status";
    $params[':status'] = $status_filter;
}

// Filtro de data
if($data_filter == 'hoje') {
    $query .= " AND DATE(os.data_agendamento) = CURDATE()";
} elseif($data_filter == 'semana') {
    $query .= " AND os.data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
} elseif($data_filter == 'mes') {
    $query .= " AND os.data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
}

$query .= " ORDER BY os.data_agendamento DESC";

$stmt = $db->prepare($query);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$ordens = $stmt->fetchAll();

// Obter materiais usados nas OS
function getMateriaisUsados($db, $os_id) {
    $stmt = $db->prepare("
        SELECT um.*, m.nome as material_nome, m.tipo 
        FROM uso_materiais um
        JOIN materiais m ON um.material_id = m.id
        WHERE um.ordem_servico_id = :os_id
    ");
    $stmt->bindParam(':os_id', $os_id);
    $stmt->execute();
    return $stmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ordens de Serviço | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Minhas Ordens de Serviço</h1>
            <div class="btn-group">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
            </div>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <!-- Filtros -->
        <div class="filters">
            <select onchange="location.href='?status='+this.value+'&data=<?php echo $data_filter; ?>'">
                <option value="ativas" <?php echo $status_filter == 'ativas' ? 'selected' : ''; ?>>Ativas</option>
                <option value="todas" <?php echo $status_filter == 'todas' ? 'selected' : ''; ?>>Todas</option>
                <option value="aberta" <?php echo $status_filter == 'aberta' ? 'selected' : ''; ?>>Abertas</option>
                <option value="agendada" <?php echo $status_filter == 'agendada' ? 'selected' : ''; ?>>Agendadas</option>
                <option value="executando" <?php echo $status_filter == 'executando' ? 'selected' : ''; ?>>Executando</option>
                <option value="concluida" <?php echo $status_filter == 'concluida' ? 'selected' : ''; ?>>Concluídas</option>
                <option value="cancelada" <?php echo $status_filter == 'cancelada' ? 'selected' : ''; ?>>Canceladas</option>
            </select>
            
            <select onchange="location.href='?status=<?php echo $status_filter; ?>&data='+this.value">
                <option value="todas" <?php echo $data_filter == 'todas' ? 'selected' : ''; ?>>Todo Período</option>
                <option value="hoje" <?php echo $data_filter == 'hoje' ? 'selected' : ''; ?>>Hoje</option>
                <option value="semana" <?php echo $data_filter == 'semana' ? 'selected' : ''; ?>>Última Semana</option>
                <option value="mes" <?php echo $data_filter == 'mes' ? 'selected' : ''; ?>>Último Mês</option>
            </select>
        </div>
        
        <!-- Lista de Ordens de Serviço -->
        <div class="card">
            <div class="card-header">
                <h3>Lista de Ordens</h3>
            </div>
            <div class="card-body">
                <?php if(count($ordens) > 0): ?>
                    <div class="ordens-list">
                        <?php foreach($ordens as $os): ?>
                            <div class="ordem-item <?php echo $os['status']; ?>">
                                <div class="ordem-header">
                                    <div class="ordem-info">
                                        <h4>
                                            OS #<?php echo $os['id']; ?> - 
                                            <span class="tipo-<?php echo $os['tipo']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $os['tipo'])); ?>
                                            </span>
                                        </h4>
                                        <p><strong>Cliente:</strong> <?php echo $os['cliente_nome']; ?></p>
                                        <p><strong>Plano:</strong> <?php echo $os['plano_nome'] ?? 'Não informado'; ?></p>
                                    </div>
                                    <div class="ordem-meta">
                                        <span class="status-badge status-<?php echo $os['status']; ?>">
                                            <?php echo ucfirst($os['status']); ?>
                                        </span>
                                        <span class="priority-badge priority-<?php echo $os['prioridade']; ?>">
                                            <?php echo ucfirst($os['prioridade']); ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="ordem-details">
                                    <div class="detail-row">
                                        <div class="detail-item">
                                            <i class="fas fa-calendar"></i>
                                            <span>
                                                <strong>Agendamento:</strong><br>
                                                <?php echo date('d/m/Y H:i', strtotime($os['data_agendamento'])); ?>
                                            </span>
                                        </div>
                                        <?php if($os['data_execucao']): ?>
                                        <div class="detail-item">
                                            <i class="fas fa-clock"></i>
                                            <span>
                                                <strong>Execução:</strong><br>
                                                <?php echo date('d/m/Y H:i', strtotime($os['data_execucao'])); ?>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="detail-row">
                                        <div class="detail-item full-width">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span>
                                                <strong>Endereço:</strong><br>
                                                <?php echo $os['endereco']; ?>, 
                                                <?php echo $os['bairro']; ?> - 
                                                <?php echo $os['cidade']; ?>/<?php echo $os['estado']; ?>
                                                <?php echo $os['cep'] ? ' - CEP: ' . $os['cep'] : ''; ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-row">
                                        <div class="detail-item full-width">
                                            <i class="fas fa-phone"></i>
                                            <span>
                                                <strong>Telefone:</strong> <?php echo formatarTelefone($os['telefone']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-row">
                                        <div class="detail-item full-width">
                                            <i class="fas fa-sticky-note"></i>
                                            <span>
                                                <strong>Descrição:</strong><br>
                                                <?php echo nl2br($os['descricao']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <?php if($os['observacoes']): ?>
                                    <div class="detail-row">
                                        <div class="detail-item full-width observacoes">
                                            <i class="fas fa-comment"></i>
                                            <span>
                                                <strong>Observações:</strong><br>
                                                <?php echo nl2br($os['observacoes']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <!-- Materiais Usados -->
                                    <?php
                                    $materiais = getMateriaisUsados($db, $os['id']);
                                    if(count($materiais) > 0):
                                    ?>
                                    <div class="detail-row">
                                        <div class="detail-item full-width">
                                            <i class="fas fa-box"></i>
                                            <span>
                                                <strong>Materiais Utilizados:</strong><br>
                                                <ul class="materiais-list">
                                                    <?php foreach($materiais as $material): ?>
                                                        <li>
                                                            <?php echo $material['quantidade']; ?>x 
                                                            <?php echo $material['material_nome']; ?>
                                                            (<?php echo $material['tipo']; ?>)
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="ordem-actions">
                                    <?php if($os['status'] == 'agendada'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="action" value="iniciar_os">
                                            <input type="hidden" name="os_id" value="<?php echo $os['id']; ?>">
                                            <button type="submit" class="btn btn-warning btn-sm">
                                                <i class="fas fa-play"></i> Iniciar Serviço
                                            </button>
                                        </form>
                                        
                                    <?php elseif($os['status'] == 'executando'): ?>
                                        <button class="btn btn-success btn-sm" onclick="concluirOS(<?php echo $os['id']; ?>)">
                                            <i class="fas fa-check"></i> Concluir Serviço
                                        </button>
                                        
                                    <?php elseif($os['status'] == 'aberta' || $os['status'] == 'agendada'): ?>
                                        <button class="btn btn-danger btn-sm" onclick="cancelarOS(<?php echo $os['id']; ?>)">
                                            <i class="fas fa-times"></i> Cancelar
                                        </button>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-info btn-sm" onclick="viewMap('<?php echo $os['endereco']; ?>, <?php echo $os['bairro']; ?> - <?php echo $os['cidade']; ?>')">
                                        <i class="fas fa-map"></i> Ver Mapa
                                    </button>
                                    
                                    <a href="https://wa.me/55<?php echo preg_replace('/[^0-9]/', '', $os['telefone']); ?>" 
                                       target="_blank" class="btn btn-success btn-sm">
                                        <i class="fab fa-whatsapp"></i> WhatsApp
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        <p>Nenhuma ordem de serviço encontrada com os filtros selecionados.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Modal Concluir OS -->
    <div id="modalConcluir" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Concluir Ordem de Serviço</h2>
                <span class="close" onclick="closeModal('modalConcluir')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="concluir_os">
                <input type="hidden" name="os_id" id="concluir_os_id">
                <div class="form-group">
                    <label>Observações sobre o serviço realizado</label>
                    <textarea name="observacoes" rows="5" placeholder="Descreva o que foi feito, materiais utilizados, etc..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalConcluir')">Cancelar</button>
                    <button type="submit" class="btn btn-success">Concluir OS</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Cancelar OS -->
    <div id="modalCancelar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Cancelar Ordem de Serviço</h2>
                <span class="close" onclick="closeModal('modalCancelar')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="cancelar_os">
                <input type="hidden" name="os_id" id="cancelar_os_id">
                <div class="form-group">
                    <label>Motivo do Cancelamento *</label>
                    <textarea name="motivo" rows="4" required placeholder="Informe o motivo do cancelamento..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalCancelar')">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Confirmar Cancelamento</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/tecnicos.js"></script>
    <script>
        function concluirOS(osId) {
            document.getElementById('concluir_os_id').value = osId;
            openModal('modalConcluir');
        }
        
        function cancelarOS(osId) {
            document.getElementById('cancelar_os_id').value = osId;
            openModal('modalCancelar');
        }
        
        function viewMap(endereco) {
            window.open('https://www.google.com/maps/search/' + encodeURIComponent(endereco), '_blank');
        }
        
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

<style>
.ordens-list {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

.ordem-item {
    background: white;
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    border-left: 4px solid #667eea;
    transition: all 0.3s;
}

.ordem-item:hover {
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.ordem-item.agendada { border-left-color: #f59e0b; }
.ordem-item.executando { border-left-color: #3b82f6; }
.ordem-item.concluida { border-left-color: #10b981; }
.ordem-item.cancelada { border-left-color: #ef4444; }

.ordem-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid #f3f4f6;
}

.ordem-info h4 {
    margin-bottom: 0.5rem;
    color: #1f2937;
    font-size: 1.25rem;
}

.tipo-instalacao { color: #667eea; font-weight: 600; }
.tipo-manutencao { color: #f59e0b; font-weight: 600; }
.tipo-visita_tecnica { color: #3b82f6; font-weight: 600; }
.tipo-suporte { color: #8b5cf6; font-weight: 600; }

.ordem-info p {
    margin: 0.25rem 0;
    color: #4b5563;
    font-size: 0.95rem;
}

.ordem-meta {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
}

.priority-badge {
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.priority-baixa { background: #dbeafe; color: #1e40af; }
.priority-media { background: #ffedd5; color: #c2410c; }
.priority-alta { background: #fed7aa; color: #9a3412; }
.priority-urgente { background: #fecaca; color: #991b1b; }

.ordem-details {
    margin-bottom: 1.5rem;
}

.detail-row {
    display: flex;
    gap: 1rem;
    margin-bottom: 1rem;
    flex-wrap: wrap;
}

.detail-item {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    flex: 1;
    background: #f9fafb;
    padding: 1rem;
    border-radius: 8px;
}

.detail-item.full-width {
    flex: 0 0 100%;
}

.detail-item i {
    color: #667eea;
    font-size: 1.25rem;
    margin-top: 4px;
}

.detail-item span {
    font-size: 0.95rem;
    line-height: 1.6;
}

.detail-item.observacoes {
    background: #fffbeb;
    border-left: 3px solid #f59e0b;
}

.materiais-list {
    list-style: none;
    padding: 0;
    margin: 0.5rem 0 0 0;
}

.materiais-list li {
    padding: 0.5rem 0;
    border-bottom: 1px solid #f3f4f6;
}

.materiais-list li:last-child {
    border-bottom: none;
}

.ordem-actions {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
    padding-top: 1rem;
    border-top: 2px solid #f3f4f6;
}

@media (max-width: 768px) {
    .detail-row {
        flex-direction: column;
    }
    
    .ordem-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .ordem-meta {
        width: 100%;
        margin-top: 1rem;
    }
}
</style>