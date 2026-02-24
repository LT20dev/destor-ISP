<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
if(file_exists('../includes/functions.php')) {
    require_once '../includes/functions.php';
}

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_setores_existe = false;
$ordens_tem_setor = false;
$setores = [];

try {
    $stmt = $db->query("SHOW TABLES LIKE 'setores'");
    $tabela_setores_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

if($tabela_setores_existe) {
    try {
        $stmt = $db->query("SHOW COLUMNS FROM ordens_servico LIKE 'setor_id'");
        $ordens_tem_setor = $stmt && $stmt->rowCount() > 0;
    } catch(PDOException $e) {
    }
}

if($tabela_setores_existe) {
    try {
        $stmt = $db->query("SELECT id, nome FROM setores WHERE ativo = 1 ORDER BY nome ASC");
        $setores = $stmt->fetchAll();
    } catch(PDOException $e) {
    }
}

if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'atribuir_tecnico') {
        $os_id = isset($_POST['os_id']) ? (int)$_POST['os_id'] : 0;
        $tecnico_id = isset($_POST['tecnico_id']) && $_POST['tecnico_id'] !== '' ? (int)$_POST['tecnico_id'] : null;
        
        if($os_id > 0) {
            try {
                if($tecnico_id) {
                    $stmt = $db->prepare("UPDATE ordens_servico SET tecnico_id = :tecnico_id WHERE id = :id");
                    $stmt->bindParam(':tecnico_id', $tecnico_id, PDO::PARAM_INT);
                } else {
                    $stmt = $db->prepare("UPDATE ordens_servico SET tecnico_id = NULL WHERE id = :id");
                }
                $stmt->bindParam(':id', $os_id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Técnico atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar técnico: ' . $e->getMessage();
            }
        }
        
        header('Location: chamados.php');
        exit();
    }
    
    if($action === 'atribuir_setor' && $ordens_tem_setor) {
        $os_id = isset($_POST['os_id']) ? (int)$_POST['os_id'] : 0;
        $setor_id = isset($_POST['setor_id']) && $_POST['setor_id'] !== '' ? (int)$_POST['setor_id'] : null;
        
        if($os_id > 0) {
            try {
                if($setor_id) {
                    $stmt = $db->prepare("UPDATE ordens_servico SET setor_id = :setor_id WHERE id = :id");
                    $stmt->bindParam(':setor_id', $setor_id, PDO::PARAM_INT);
                } else {
                    $stmt = $db->prepare("UPDATE ordens_servico SET setor_id = NULL WHERE id = :id");
                }
                $stmt->bindParam(':id', $os_id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Setor atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar setor: ' . $e->getMessage();
            }
        }
        
        header('Location: chamados.php');
        exit();
    }
    
    if($action === 'atualizar_status') {
        $os_id = isset($_POST['os_id']) ? (int)$_POST['os_id'] : 0;
        $novo_status = $_POST['status'] ?? '';
        
        $status_permitidos = ['aberta', 'agendada', 'executando', 'concluida', 'cancelada'];
        
        if($os_id > 0 && in_array($novo_status, $status_permitidos, true)) {
            try {
                $extra = '';
                if($novo_status === 'executando' || $novo_status === 'concluida') {
                    $extra = ', data_execucao = NOW()';
                }
                
                $stmt = $db->prepare("UPDATE ordens_servico SET status = :status{$extra} WHERE id = :id");
                $stmt->bindParam(':status', $novo_status);
                $stmt->bindParam(':id', $os_id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Status do chamado atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar status: ' . $e->getMessage();
            }
        }
        
        header('Location: chamados.php');
        exit();
    }
}

$status_filter = $_GET['status'] ?? 'abertas';
$tipo_filter = $_GET['tipo'] ?? 'todos';
$prioridade_filter = $_GET['prioridade'] ?? 'todas';
$data_filter = $_GET['data'] ?? 'todas';
$setor_filter = $_GET['setor'] ?? 'todos';

$stmt = $db->query("SELECT id, nome FROM tecnicos WHERE status = 'ativo' ORDER BY nome ASC");
$tecnicos = $stmt->fetchAll();

$query = "
    SELECT os.*, 
           c.nome as cliente_nome, 
           c.telefone as cliente_telefone,
           c.cidade as cliente_cidade,
           c.estado as cliente_estado,
           t.nome as tecnico_nome".
           ($ordens_tem_setor && $tabela_setores_existe ? ", s.nome as setor_nome" : "") ."
    FROM ordens_servico os
    JOIN clientes c ON os.cliente_id = c.id
    LEFT JOIN tecnicos t ON os.tecnico_id = t.id".
    ($ordens_tem_setor && $tabela_setores_existe ? " LEFT JOIN setores s ON os.setor_id = s.id" : "") ."
    WHERE 1=1
";

$params = [];

if($status_filter === 'abertas') {
    $query .= " AND os.status IN ('aberta', 'agendada', 'executando')";
} elseif($status_filter !== 'todas') {
    $query .= " AND os.status = :status";
    $params[':status'] = $status_filter;
}

if($tipo_filter !== 'todos') {
    $query .= " AND os.tipo = :tipo";
    $params[':tipo'] = $tipo_filter;
}

if($prioridade_filter !== 'todas') {
    $query .= " AND os.prioridade = :prioridade";
    $params[':prioridade'] = $prioridade_filter;
}

if($ordens_tem_setor && $tabela_setores_existe && $setor_filter !== 'todos') {
    if($setor_filter === 'sem_setor') {
        $query .= " AND os.setor_id IS NULL";
    } else {
        $query .= " AND os.setor_id = :setor_id";
        $params[':setor_id'] = (int)$setor_filter;
    }
}

if($data_filter === 'hoje') {
    $query .= " AND DATE(os.data_agendamento) = CURDATE()";
} elseif($data_filter === 'semana') {
    $query .= " AND os.data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
} elseif($data_filter === 'mes') {
    $query .= " AND os.data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
}

$query .= " ORDER BY os.data_agendamento DESC";

$stmt = $db->prepare($query);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$chamados = $stmt->fetchAll();

$totais = [
    'aberta' => 0,
    'agendada' => 0,
    'executando' => 0,
    'concluida' => 0,
    'cancelada' => 0,
    'urgentes_ativas' => 0
];

foreach($chamados as $c) {
    if(isset($totais[$c['status']])) {
        $totais[$c['status']]++;
    }
    if($c['prioridade'] === 'urgente' && in_array($c['status'], ['aberta', 'agendada', 'executando'])) {
        $totais['urgentes_ativas']++;
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chamados | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-headset"></i> Chamados</h1>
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
        
        <div class="chamados-summary">
            <div class="summary-card summary-open">
                <span class="label">Abertos</span>
                <span class="value"><?php echo $totais['aberta'] + $totais['agendada'] + $totais['executando']; ?></span>
            </div>
            <div class="summary-card summary-urgent">
                <span class="label">Urgentes</span>
                <span class="value"><?php echo $totais['urgentes_ativas']; ?></span>
            </div>
            <div class="summary-card summary-done">
                <span class="label">Concluídos</span>
                <span class="value"><?php echo $totais['concluida']; ?></span>
            </div>
            <div class="summary-card summary-cancelled">
                <span class="label">Cancelados</span>
                <span class="value"><?php echo $totais['cancelada']; ?></span>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Lista de Chamados</h3>
            </div>
            <div class="card-body">
                <div class="filters">
                    <select onchange="location.href='?status='+this.value+'&tipo=<?php echo $tipo_filter; ?>&prioridade=<?php echo $prioridade_filter; ?>&data=<?php echo $data_filter; ?>&setor=<?php echo $setor_filter; ?>'">
                        <option value="abertas" <?php echo $status_filter === 'abertas' ? 'selected' : ''; ?>>Abertas</option>
                        <option value="todas" <?php echo $status_filter === 'todas' ? 'selected' : ''; ?>>Todas</option>
                        <option value="aberta" <?php echo $status_filter === 'aberta' ? 'selected' : ''; ?>>Somente abertas</option>
                        <option value="agendada" <?php echo $status_filter === 'agendada' ? 'selected' : ''; ?>>Agendadas</option>
                        <option value="executando" <?php echo $status_filter === 'executando' ? 'selected' : ''; ?>>Executando</option>
                        <option value="concluida" <?php echo $status_filter === 'concluida' ? 'selected' : ''; ?>>Concluídas</option>
                        <option value="cancelada" <?php echo $status_filter === 'cancelada' ? 'selected' : ''; ?>>Canceladas</option>
                    </select>
                    
                    <select onchange="location.href='?status=<?php echo $status_filter; ?>&tipo='+this.value+'&prioridade=<?php echo $prioridade_filter; ?>&data=<?php echo $data_filter; ?>&setor=<?php echo $setor_filter; ?>'">
                        <option value="todos" <?php echo $tipo_filter === 'todos' ? 'selected' : ''; ?>>Todos os tipos</option>
                        <option value="instalacao" <?php echo $tipo_filter === 'instalacao' ? 'selected' : ''; ?>>Instalação</option>
                        <option value="manutencao" <?php echo $tipo_filter === 'manutencao' ? 'selected' : ''; ?>>Manutenção</option>
                        <option value="visita_tecnica" <?php echo $tipo_filter === 'visita_tecnica' ? 'selected' : ''; ?>>Visita técnica</option>
                        <option value="suporte" <?php echo $tipo_filter === 'suporte' ? 'selected' : ''; ?>>Suporte</option>
                    </select>
                    
                    <select onchange="location.href='?status=<?php echo $status_filter; ?>&tipo=<?php echo $tipo_filter; ?>&prioridade='+this.value+'&data=<?php echo $data_filter; ?>&setor=<?php echo $setor_filter; ?>'">
                        <option value="todas" <?php echo $prioridade_filter === 'todas' ? 'selected' : ''; ?>>Todas prioridades</option>
                        <option value="baixa" <?php echo $prioridade_filter === 'baixa' ? 'selected' : ''; ?>>Baixa</option>
                        <option value="media" <?php echo $prioridade_filter === 'media' ? 'selected' : ''; ?>>Média</option>
                        <option value="alta" <?php echo $prioridade_filter === 'alta' ? 'selected' : ''; ?>>Alta</option>
                        <option value="urgente" <?php echo $prioridade_filter === 'urgente' ? 'selected' : ''; ?>>Urgente</option>
                    </select>
                    
                    <select onchange="location.href='?status=<?php echo $status_filter; ?>&tipo=<?php echo $tipo_filter; ?>&prioridade=<?php echo $prioridade_filter; ?>&data='+this.value+'&setor=<?php echo $setor_filter; ?>'">
                        <option value="todas" <?php echo $data_filter === 'todas' ? 'selected' : ''; ?>>Todo período</option>
                        <option value="hoje" <?php echo $data_filter === 'hoje' ? 'selected' : ''; ?>>Hoje</option>
                        <option value="semana" <?php echo $data_filter === 'semana' ? 'selected' : ''; ?>>Última semana</option>
                        <option value="mes" <?php echo $data_filter === 'mes' ? 'selected' : ''; ?>>Último mês</option>
                    </select>
                    
                    <?php if($ordens_tem_setor && $tabela_setores_existe): ?>
                    <select onchange="location.href='?status=<?php echo $status_filter; ?>&tipo=<?php echo $tipo_filter; ?>&prioridade=<?php echo $prioridade_filter; ?>&data=<?php echo $data_filter; ?>&setor='+this.value">
                        <option value="todos" <?php echo $setor_filter === 'todos' ? 'selected' : ''; ?>>Todos os setores</option>
                        <option value="sem_setor" <?php echo $setor_filter === 'sem_setor' ? 'selected' : ''; ?>>Sem setor definido</option>
                        <?php foreach($setores as $setor): ?>
                            <option value="<?php echo $setor['id']; ?>" <?php echo (string)$setor_filter === (string)$setor['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($setor['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </div>
                
                <?php if(count($chamados) > 0): ?>
                    <div class="ordens-list">
                        <?php foreach($chamados as $os): ?>
                            <div class="ordem-item <?php echo htmlspecialchars($os['status']); ?>">
                                <div class="ordem-header">
                                    <div class="ordem-info">
                                        <h4>
                                            OS #<?php echo $os['id']; ?> -
                                            <span class="tipo-<?php echo htmlspecialchars($os['tipo']); ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $os['tipo'])); ?>
                                            </span>
                                        </h4>
                                        <p><strong>Cliente:</strong> <?php echo htmlspecialchars($os['cliente_nome']); ?></p>
                                        <p><strong>Técnico:</strong> <?php echo $os['tecnico_nome'] ? htmlspecialchars($os['tecnico_nome']) : 'Não atribuído'; ?></p>
                                        <?php if($ordens_tem_setor && $tabela_setores_existe): ?>
                                            <p><strong>Setor:</strong> <?php echo isset($os['setor_nome']) && $os['setor_nome'] ? htmlspecialchars($os['setor_nome']) : 'Não definido'; ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ordem-meta">
                                        <span class="status-badge status-<?php echo htmlspecialchars($os['status']); ?>">
                                            <?php echo ucfirst($os['status']); ?>
                                        </span>
                                        <span class="priority-badge priority-<?php echo htmlspecialchars($os['prioridade']); ?>">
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
                                                <?php echo $os['data_agendamento'] ? date('d/m/Y H:i', strtotime($os['data_agendamento'])) : '-'; ?>
                                            </span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-clock"></i>
                                            <span>
                                                <strong>Execução:</strong><br>
                                                <?php echo $os['data_execucao'] ? date('d/m/Y H:i', strtotime($os['data_execucao'])) : '-'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-row">
                                        <div class="detail-item">
                                            <i class="fas fa-globe-americas"></i>
                                            <span>
                                                <strong>Cidade/UF:</strong><br>
                                                <?php echo htmlspecialchars($os['cliente_cidade']); ?>/<?php echo htmlspecialchars($os['cliente_estado']); ?>
                                            </span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-phone"></i>
                                            <span>
                                                <strong>Telefone:</strong><br>
                                                <?php echo function_exists('formatarTelefone') ? formatarTelefone($os['cliente_telefone']) : htmlspecialchars($os['cliente_telefone']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="detail-row">
                                        <div class="detail-item full-width">
                                            <i class="fas fa-sticky-note"></i>
                                            <span>
                                                <strong>Descrição:</strong><br>
                                                <?php echo nl2br(htmlspecialchars($os['descricao'])); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <?php if($os['observacoes']): ?>
                                        <div class="detail-row">
                                            <div class="detail-item full-width observacoes">
                                                <i class="fas fa-comment"></i>
                                                <span>
                                                    <strong>Observações:</strong><br>
                                                    <?php echo nl2br(htmlspecialchars($os['observacoes'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="ordem-admin-actions">
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="action" value="atribuir_tecnico">
                                        <input type="hidden" name="os_id" value="<?php echo $os['id']; ?>">
                                        <label>
                                            Técnico:
                                            <select name="tecnico_id">
                                                <option value="">Sem técnico</option>
                                                <?php foreach($tecnicos as $tec): ?>
                                                    <option value="<?php echo $tec['id']; ?>" <?php echo $os['tecnico_id'] == $tec['id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($tec['nome']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <button type="submit" class="btn btn-secondary btn-sm">Salvar</button>
                                    </form>
                                    
                                    <?php if($ordens_tem_setor && $tabela_setores_existe): ?>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="action" value="atribuir_setor">
                                        <input type="hidden" name="os_id" value="<?php echo $os['id']; ?>">
                                        <label>
                                            Setor:
                                            <select name="setor_id">
                                                <option value="">Sem setor</option>
                                                <?php foreach($setores as $setor): ?>
                                                    <option value="<?php echo $setor['id']; ?>" <?php echo isset($os['setor_id']) && $os['setor_id'] == $setor['id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($setor['nome']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <button type="submit" class="btn btn-secondary btn-sm">Salvar</button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="action" value="atualizar_status">
                                        <input type="hidden" name="os_id" value="<?php echo $os['id']; ?>">
                                        <label>
                                            Status:
                                            <select name="status">
                                                <option value="aberta" <?php echo $os['status'] === 'aberta' ? 'selected' : ''; ?>>Aberta</option>
                                                <option value="agendada" <?php echo $os['status'] === 'agendada' ? 'selected' : ''; ?>>Agendada</option>
                                                <option value="executando" <?php echo $os['status'] === 'executando' ? 'selected' : ''; ?>>Executando</option>
                                                <option value="concluida" <?php echo $os['status'] === 'concluida' ? 'selected' : ''; ?>>Concluída</option>
                                                <option value="cancelada" <?php echo $os['status'] === 'cancelada' ? 'selected' : ''; ?>>Cancelada</option>
                                            </select>
                                        </label>
                                        <button type="submit" class="btn btn-primary btn-sm">Atualizar</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        Nenhum chamado encontrado com os filtros selecionados.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>

<style>
.chamados-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.summary-card {
    padding: 1rem 1.25rem;
    border-radius: 0.75rem;
    background: white;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
}

.summary-card .label {
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #6b7280;
}

.summary-card .value {
    font-size: 1.6rem;
    font-weight: 700;
}

.summary-open {
    border-left: 4px solid #3b82f6;
}

.summary-urgent {
    border-left: 4px solid #ef4444;
}

.summary-done {
    border-left: 4px solid #10b981;
}

.summary-cancelled {
    border-left: 4px solid #9ca3af;
}

.ordens-list {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    margin-top: 1rem;
}

.ordem-item {
    background: white;
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    border-left: 4px solid #64748b;
    transition: all 0.25s ease;
}

.ordem-item:hover {
    box-shadow: 0 6px 20px rgba(15,23,42,0.12);
    transform: translateY(-1px);
}

.ordem-item.aberta { border-left-color: #3b82f6; }
.ordem-item.agendada { border-left-color: #f59e0b; }
.ordem-item.executando { border-left-color: #6366f1; }
.ordem-item.concluida { border-left-color: #10b981; }
.ordem-item.cancelada { border-left-color: #ef4444; }

.ordem-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 1.25rem;
    padding-bottom: 0.9rem;
    border-bottom: 1px solid #e5e7eb;
}

.ordem-info h4 {
    margin: 0 0 0.4rem 0;
    color: #111827;
    font-size: 1.1rem;
}

.ordem-info p {
    margin: 0.15rem 0;
    color: #4b5563;
    font-size: 0.92rem;
}

.tipo-instalacao { color: #2563eb; font-weight: 600; }
.tipo-manutencao { color: #f97316; font-weight: 600; }
.tipo-visita_tecnica { color: #6366f1; font-weight: 600; }
.tipo-suporte { color: #8b5cf6; font-weight: 600; }

.ordem-meta {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.4rem;
}

.status-badge {
    padding: 0.2rem 0.7rem;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: capitalize;
}

.status-aberta { background: #dbeafe; color: #1d4ed8; }
.status-agendada { background: #fef3c7; color: #b45309; }
.status-executando { background: #e0f2fe; color: #0369a1; }
.status-concluida { background: #dcfce7; color: #15803d; }
.status-cancelada { background: #fee2e2; color: #b91c1c; }

.priority-badge {
    padding: 0.2rem 0.7rem;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 600;
}

.priority-baixa { background: #eef2ff; color: #4f46e5; }
.priority-media { background: #ffedd5; color: #ea580c; }
.priority-alta { background: #fee2e2; color: #b91c1c; }
.priority-urgente { background: #fef2f2; color: #991b1b; box-shadow: 0 0 0 1px rgba(185,28,28,0.3); }

.ordem-details {
    margin-top: 0.5rem;
}

.detail-row {
    display: flex;
    gap: 1rem;
    margin-bottom: 0.8rem;
    flex-wrap: wrap;
}

.detail-item {
    display: flex;
    align-items: flex-start;
    gap: 0.6rem;
    flex: 1;
    background: #f9fafb;
    padding: 0.9rem;
    border-radius: 0.6rem;
}

.detail-item.full-width {
    flex: 0 0 100%;
}

.detail-item i {
    color: #6366f1;
    font-size: 1.1rem;
    margin-top: 2px;
}

.detail-item span {
    font-size: 0.9rem;
    line-height: 1.5;
}

.detail-item.observacoes {
    background: #fffbeb;
    border-left: 3px solid #f59e0b;
}

.ordem-admin-actions {
    margin-top: 1rem;
    padding-top: 0.75rem;
    border-top: 1px dashed #e5e7eb;
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.ordem-admin-actions .inline-form {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
}

.ordem-admin-actions label {
    font-size: 0.85rem;
    color: #4b5563;
    display: flex;
    align-items: center;
    gap: 0.25rem;
}

.ordem-admin-actions select {
    padding: 0.25rem 0.5rem;
    border-radius: 0.4rem;
    border: 1px solid #d1d5db;
    font-size: 0.85rem;
}

@media (max-width: 768px) {
    .ordem-admin-actions {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 768px) {
    .ordem-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.6rem;
    }
    
    .ordem-meta {
        align-items: flex-start;
    }
    
    .detail-row {
        flex-direction: column;
    }
}
</style>
