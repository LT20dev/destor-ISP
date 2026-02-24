<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_contas_existe = false;
$tabela_categorias_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'contas_pagar'");
    $tabela_contas_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de contas: ' . $e->getMessage();
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'categorias_financeiras'");
    $tabela_categorias_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

$categorias = [];

if($tabela_categorias_existe) {
    try {
        $stmt = $db->query("SELECT id, nome, tipo FROM categorias_financeiras WHERE ativo = 1 ORDER BY tipo, nome");
        $categorias = $stmt->fetchAll();
    } catch(PDOException $e) {
    }
}

function normalizar_valor_decimal($valor_bruto) {
    $valor = str_replace(['R$', ' '], '', $valor_bruto);
    $valor = str_replace('.', '', $valor);
    $valor = str_replace(',', '.', $valor);
    if($valor === '') {
        return 0;
    }
    return (float)$valor;
}

if($tabela_contas_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $descricao = trim($_POST['descricao'] ?? '');
        $valor = normalizar_valor_decimal($_POST['valor'] ?? '');
        $data_vencimento = $_POST['data_vencimento'] ?? null;
        $categoria_id = isset($_POST['categoria_id']) && $_POST['categoria_id'] !== '' ? (int)$_POST['categoria_id'] : null;
        $status = 'pendente';
        $observacoes = trim($_POST['observacoes'] ?? '');
        
        if($descricao === '' || !$data_vencimento || $valor <= 0) {
            $_SESSION['error'] = 'Preencha descrição, valor e vencimento.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO contas_pagar (descricao, valor, data_vencimento, categoria_id, status, observacoes, criado_em, atualizado_em)
                    VALUES (:descricao, :valor, :data_vencimento, :categoria_id, :status, :observacoes, NOW(), NOW())
                ");
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':valor', $valor);
                $stmt->bindParam(':data_vencimento', $data_vencimento);
                if($categoria_id) {
                    $stmt->bindParam(':categoria_id', $categoria_id, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue(':categoria_id', null, PDO::PARAM_NULL);
                }
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':observacoes', $observacoes);
                $stmt->execute();
                
                $_SESSION['success'] = 'Conta cadastrada com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao cadastrar conta: ' . $e->getMessage();
            }
        }
        
        header('Location: contas_pagar.php');
        exit();
    }
    
    if($action === 'atualizar_status') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $status = $_POST['status'] ?? '';
        $permitidos = ['pendente', 'pago', 'cancelado'];
        
        if($id > 0 && in_array($status, $permitidos, true)) {
            try {
                $extra = '';
                if($status === 'pago') {
                    $extra = ', data_pagamento = CURDATE()';
                }
                $stmt = $db->prepare("UPDATE contas_pagar SET status = :status{$extra}, atualizado_em = NOW() WHERE id = :id");
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Status atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar status: ' . $e->getMessage();
            }
        }
        
        header('Location: contas_pagar.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM contas_pagar WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Conta removida com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover conta: ' . $e->getMessage();
            }
        }
        
        header('Location: contas_pagar.php');
        exit();
    }
}

$status_filter = $_GET['status'] ?? 'pendente';
$periodo_filter = $_GET['periodo'] ?? 'todas';

$contas = [];
$totais = [
    'pendente' => 0,
    'pago' => 0,
    'cancelado' => 0
];

if($tabela_contas_existe) {
    $query = "
        SELECT cp.*, cf.nome as categoria_nome, cf.tipo as categoria_tipo
        FROM contas_pagar cp
        LEFT JOIN categorias_financeiras cf ON cp.categoria_id = cf.id
        WHERE 1=1
    ";
    $params = [];
    
    if($status_filter !== 'todas') {
        $query .= " AND cp.status = :status";
        $params[':status'] = $status_filter;
    }
    
    if($periodo_filter === 'vencidas') {
        $query .= " AND cp.status = 'pendente' AND cp.data_vencimento < CURDATE()";
    } elseif($periodo_filter === 'proximos_7') {
        $query .= " AND cp.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    } elseif($periodo_filter === 'mes') {
        $query .= " AND MONTH(cp.data_vencimento) = MONTH(CURDATE()) AND YEAR(cp.data_vencimento) = YEAR(CURDATE())";
    }
    
    $query .= " ORDER BY cp.data_vencimento ASC, cp.id ASC";
    
    try {
        $stmt = $db->prepare($query);
        foreach($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $contas = $stmt->fetchAll();
        
        foreach($contas as $c) {
            if(isset($totais[$c['status']])) {
                $totais[$c['status']] += (float)$c['valor'];
            }
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar contas: ' . $e->getMessage();
    }
}

$ddl_contas = "CREATE TABLE `contas_pagar` (
  `id` int NOT NULL AUTO_INCREMENT,
  `categoria_id` int NULL,
  `descricao` varchar(255) NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `data_vencimento` date NOT NULL,
  `data_pagamento` date DEFAULT NULL,
  `status` enum('pendente','pago','cancelado') NOT NULL DEFAULT 'pendente',
  `observacoes` text NULL,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contas a Pagar | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-money-check-alt"></i> Contas a Pagar</h1>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Controle de contas a pagar do provedor, permitindo registrar despesas recorrentes e pontuais, definir vencimentos, categorias e acompanhar o fluxo de caixa.</p>
            </div>
        </div>

        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_contas_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o módulo de contas a pagar, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_contas); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3>Nova Conta a Pagar</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Descrição</label>
                                <input type="text" name="descricao" required>
                            </div>
                            <div class="form-group">
                                <label>Valor</label>
                                <input type="text" name="valor" placeholder="Ex: 199,90" required>
                            </div>
                            <div class="form-group">
                                <label>Vencimento</label>
                                <input type="date" name="data_vencimento" required>
                            </div>
                            <div class="form-group">
                                <label>Categoria</label>
                                <select name="categoria_id">
                                    <option value="">Sem categoria</option>
                                    <?php foreach($categorias as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>">
                                            <?php echo htmlspecialchars($cat['nome']); ?> (<?php echo $cat['tipo'] === 'receita' ? 'Receita' : 'Despesa'; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Observações</label>
                            <textarea name="observacoes" rows="2" placeholder="Opcional"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Conta
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Filtros</h3>
                </div>
                <div class="card-body">
                    <form method="GET" class="form-grid">
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" onchange="this.form.submit()">
                                <option value="todas" <?php echo $status_filter === 'todas' ? 'selected' : ''; ?>>Todas</option>
                                <option value="pendente" <?php echo $status_filter === 'pendente' ? 'selected' : ''; ?>>Pendentes</option>
                                <option value="pago" <?php echo $status_filter === 'pago' ? 'selected' : ''; ?>>Pagas</option>
                                <option value="cancelado" <?php echo $status_filter === 'cancelado' ? 'selected' : ''; ?>>Canceladas</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Período</label>
                            <select name="periodo" onchange="this.form.submit()">
                                <option value="todas" <?php echo $periodo_filter === 'todas' ? 'selected' : ''; ?>>Todos</option>
                                <option value="vencidas" <?php echo $periodo_filter === 'vencidas' ? 'selected' : ''; ?>>Vencidas</option>
                                <option value="proximos_7" <?php echo $periodo_filter === 'proximos_7' ? 'selected' : ''; ?>>Próximos 7 dias</option>
                                <option value="mes" <?php echo $periodo_filter === 'mes' ? 'selected' : ''; ?>>Mês atual</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Resumo</h3>
                </div>
                <div class="card-body">
                    <div class="dashboard-stats">
                        <div class="stat-card">
                            <div class="stat-info">
                                <div class="stat-label">Pendentes</div>
                                <div class="stat-value"><?php echo formatarMoeda($totais['pendente']); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-info">
                                <div class="stat-label">Pagas</div>
                                <div class="stat-value"><?php echo formatarMoeda($totais['pago']); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-info">
                                <div class="stat-label">Canceladas</div>
                                <div class="stat-value"><?php echo formatarMoeda($totais['cancelado']); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Lista de Contas</h3>
                </div>
                <div class="card-body">
                    <?php if(count($contas) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Descrição</th>
                                        <th>Categoria</th>
                                        <th>Vencimento</th>
                                        <th>Pagamento</th>
                                        <th>Valor</th>
                                        <th>Status</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($contas as $c): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($c['descricao']); ?></td>
                                            <td><?php echo $c['categoria_nome'] ? htmlspecialchars($c['categoria_nome']) : '-'; ?></td>
                                            <td><?php echo date('d/m/Y', strtotime($c['data_vencimento'])); ?></td>
                                            <td><?php echo $c['data_pagamento'] ? date('d/m/Y', strtotime($c['data_pagamento'])) : '-'; ?></td>
                                            <td><?php echo formatarMoeda($c['valor']); ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $c['status'] === 'pendente' ? 'status-aberta' : ($c['status'] === 'pago' ? 'status-concluida' : 'status-cancelada'); ?>">
                                                    <?php echo ucfirst($c['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="POST" style="display:inline-block">
                                                    <input type="hidden" name="action" value="atualizar_status">
                                                    <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                                    <select name="status" onchange="this.form.submit()">
                                                        <option value="pendente" <?php echo $c['status'] === 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                                                        <option value="pago" <?php echo $c['status'] === 'pago' ? 'selected' : ''; ?>>Pago</option>
                                                        <option value="cancelado" <?php echo $c['status'] === 'cancelado' ? 'selected' : ''; ?>>Cancelado</option>
                                                    </select>
                                                </form>
                                                <form method="POST" style="display:inline-block" onsubmit="return confirm('Confirma excluir esta conta?');">
                                                    <input type="hidden" name="action" value="excluir">
                                                    <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            Nenhuma conta encontrada para os filtros informados.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
