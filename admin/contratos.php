<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_contratos_existe = false;
$tabela_clientes_existe = false;
$tabela_modelos_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'contratos'");
    $tabela_contratos_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de contratos: ' . $e->getMessage();
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'clientes'");
    $tabela_clientes_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'modelos_contrato'");
    $tabela_modelos_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

$clientes = [];
$modelos = [];
$contrato_visualizacao = null;
$conteudo_contrato_renderizado = null;
$planos_visualizacao = [];
$clientes_sem_contrato = [];
$total_clientes_sem_contrato = 0;

if($tabela_clientes_existe) {
    try {
        $stmt = $db->query("SELECT id, nome, cpf, cidade, estado FROM clientes WHERE status = 'ativo' ORDER BY nome ASC");
        $clientes = $stmt->fetchAll();
    } catch(PDOException $e) {
    }
}

if($tabela_modelos_existe) {
    try {
        $stmt = $db->query("SELECT id, nome, tipo, versao FROM modelos_contrato WHERE ativo = 1 ORDER BY nome ASC, versao DESC");
        $modelos = $stmt->fetchAll();
    } catch(PDOException $e) {
    }
}

if($tabela_contratos_existe && $tabela_clientes_existe) {
    try {
        $stmt = $db->query("
            SELECT COUNT(*) as total
            FROM clientes cli
            LEFT JOIN contratos ct ON ct.cliente_id = cli.id
            WHERE cli.status = 'ativo' AND ct.id IS NULL
        ");
        $rowCountClientes = $stmt->fetch();
        if($rowCountClientes) {
            $total_clientes_sem_contrato = (int)$rowCountClientes['total'];
        }
    } catch(PDOException $e) {
    }
    
    try {
        $stmt = $db->query("
            SELECT cli.id, cli.nome, cli.cidade, cli.estado
            FROM clientes cli
            LEFT JOIN contratos ct ON ct.cliente_id = cli.id
            WHERE cli.status = 'ativo' AND ct.id IS NULL
            ORDER BY cli.nome ASC
            LIMIT 10
        ");
        $clientes_sem_contrato = $stmt->fetchAll();
    } catch(PDOException $e) {
    }
}

function preencher_modelo_contrato($conteudo, $dados) {
    $endereco_completo = '';
    if(!empty($dados['endereco'])) {
        $partes = [];
        $partes[] = $dados['endereco'];
        if(!empty($dados['bairro'])) {
            $partes[] = $dados['bairro'];
        }
        $localidade = [];
        if(!empty($dados['cidade'])) {
            $localidade[] = $dados['cidade'];
        }
        if(!empty($dados['estado'])) {
            $localidade[] = $dados['estado'];
        }
        if(!empty($localidade)) {
            $partes[] = implode(' - ', $localidade);
        }
        if(!empty($dados['cep'])) {
            $partes[] = 'CEP ' . $dados['cep'];
        }
        $endereco_completo = implode(', ', $partes);
    }
    
    $velocidade_plano = '';
    if(!empty($dados['plano_velocidade_download']) && !empty($dados['plano_velocidade_upload'])) {
        $velocidade_plano = $dados['plano_velocidade_download'] . ' Mbps / ' . $dados['plano_velocidade_upload'] . ' Mbps';
    }
    
    $valor_plano = '';
    if(isset($dados['plano_preco'])) {
        $valor_plano = formatarMoeda($dados['plano_preco']);
    }
    
    $placeholders = [
        '{{NOME_CLIENTE}}' => $dados['nome'] ?? '',
        '{{CPF_CLIENTE}}' => $dados['cpf'] ?? '',
        '{{ENDERECO_CLIENTE}}' => $endereco_completo,
        '{{CIDADE_CLIENTE}}' => $dados['cidade'] ?? '',
        '{{ESTADO_CLIENTE}}' => $dados['estado'] ?? '',
        '{{DATA_INICIO_CONTRATO}}' => !empty($dados['data_inicio']) ? date('d/m/Y', strtotime($dados['data_inicio'])) : '',
        '{{DATA_FIM_CONTRATO}}' => !empty($dados['data_fim']) ? date('d/m/Y', strtotime($dados['data_fim'])) : '',
        '{{NOME_PLANO}}' => $dados['plano_nome'] ?? '',
        '{{VELOCIDADE_DOWNLOAD}}' => isset($dados['plano_velocidade_download']) ? $dados['plano_velocidade_download'] . ' Mbps' : '',
        '{{VELOCIDADE_UPLOAD}}' => isset($dados['plano_velocidade_upload']) ? $dados['plano_velocidade_upload'] . ' Mbps' : '',
        '{{VELOCIDADE_PLANO}}' => $velocidade_plano,
        '{{VALOR_PLANO}}' => $valor_plano,
    ];
    
    return strtr($conteudo, $placeholders);
}

if($tabela_contratos_existe && isset($_GET['visualizar'])) {
    $id_visualizar = (int)$_GET['visualizar'];
    $plano_visualizacao_id = isset($_GET['plano_id']) ? (int)$_GET['plano_id'] : 0;
    if($id_visualizar > 0) {
        try {
            $sql = "
                SELECT c.id, c.data_inicio, c.data_fim, c.status,
                       cli.id as cliente_id,
                       cli.nome, cli.cpf, cli.endereco, cli.bairro, cli.cidade, cli.estado, cli.cep,
                       m.nome as modelo_nome, m.versao, m.conteudo,
                       cp.id as cliente_plano_id, cp.data_contratacao, cp.data_vencimento,
                       p.nome as plano_nome, p.velocidade_download as plano_velocidade_download,
                       p.velocidade_upload as plano_velocidade_upload, p.preco as plano_preco
                FROM contratos c
                JOIN clientes cli ON c.cliente_id = cli.id
                JOIN modelos_contrato m ON c.modelo_id = m.id
                LEFT JOIN clientes_planos cp ON cp.cliente_id = cli.id AND cp.status = 'ativo'";
            if($plano_visualizacao_id > 0) {
                $sql .= " AND cp.id = :plano_id";
            }
            $sql .= "
                LEFT JOIN planos p ON p.id = cp.plano_id
                WHERE c.id = :id
                ORDER BY cp.data_contratacao DESC
                LIMIT 1
            ";
            $stmt = $db->prepare($sql);
            if($plano_visualizacao_id > 0) {
                $stmt->bindParam(':plano_id', $plano_visualizacao_id, PDO::PARAM_INT);
            }
            $stmt->bindParam(':id', $id_visualizar, PDO::PARAM_INT);
            $stmt->execute();
            $contrato_visualizacao = $stmt->fetch();
            if($contrato_visualizacao && !empty($contrato_visualizacao['conteudo'])) {
                $conteudo_contrato_renderizado = preencher_modelo_contrato($contrato_visualizacao['conteudo'], $contrato_visualizacao);
            }
            if($contrato_visualizacao) {
                $stmtPlanos = $db->prepare("
                    SELECT cp.id, cp.data_contratacao, cp.data_vencimento,
                           p.nome, p.velocidade_download, p.velocidade_upload
                    FROM clientes_planos cp
                    JOIN planos p ON p.id = cp.plano_id
                    WHERE cp.cliente_id = :cliente_id AND cp.status = 'ativo'
                    ORDER BY cp.data_contratacao DESC
                ");
                $stmtPlanos->bindParam(':cliente_id', $contrato_visualizacao['cliente_id'], PDO::PARAM_INT);
                $stmtPlanos->execute();
                $planos_visualizacao = $stmtPlanos->fetchAll();
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao carregar contrato para visualização: ' . $e->getMessage();
        }
    }
}

if($tabela_contratos_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $cliente_id = isset($_POST['cliente_id']) ? (int)$_POST['cliente_id'] : 0;
        $modelo_id = isset($_POST['modelo_id']) ? (int)$_POST['modelo_id'] : 0;
        $data_inicio = $_POST['data_inicio'] ?? null;
        $data_fim = $_POST['data_fim'] ?? null;
        $status = $_POST['status'] ?? 'ativo';
        $observacoes = trim($_POST['observacoes'] ?? '');
        
        if($cliente_id <= 0 || $modelo_id <= 0 || !$data_inicio) {
            $_SESSION['error'] = 'Selecione cliente, modelo e data de início.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO contratos (cliente_id, modelo_id, data_inicio, data_fim, status, observacoes, criado_em, atualizado_em)
                    VALUES (:cliente_id, :modelo_id, :data_inicio, :data_fim, :status, :observacoes, NOW(), NOW())
                ");
                $stmt->bindParam(':cliente_id', $cliente_id, PDO::PARAM_INT);
                $stmt->bindParam(':modelo_id', $modelo_id, PDO::PARAM_INT);
                $stmt->bindParam(':data_inicio', $data_inicio);
                if($data_fim) {
                    $stmt->bindParam(':data_fim', $data_fim);
                } else {
                    $stmt->bindValue(':data_fim', null, PDO::PARAM_NULL);
                }
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':observacoes', $observacoes);
                $stmt->execute();
                
                $_SESSION['success'] = 'Contrato criado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao criar contrato: ' . $e->getMessage();
            }
        }
        
        header('Location: contratos.php');
        exit();
    }
    
    if($action === 'atualizar_status') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $status = $_POST['status'] ?? '';
        $permitidos = ['ativo', 'encerrado', 'cancelado'];
        
        if($id > 0 && in_array($status, $permitidos, true)) {
            try {
                $stmt = $db->prepare("UPDATE contratos SET status = :status, atualizado_em = NOW() WHERE id = :id");
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Status do contrato atualizado.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar status: ' . $e->getMessage();
            }
        }
        
        header('Location: contratos.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM contratos WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Contrato removido com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover contrato: ' . $e->getMessage();
            }
        }
        
        header('Location: contratos.php');
        exit();
    }
}

$status_filter = $_GET['status'] ?? 'ativos';

$contratos = [];

if($tabela_contratos_existe) {
    $resumo_contratos = [
        'total' => 0,
        'ativo' => 0,
        'encerrado' => 0,
        'cancelado' => 0,
    ];
    
    try {
        $stmtResumo = $db->query("SELECT status, COUNT(*) as total FROM contratos GROUP BY status");
        $rowsResumo = $stmtResumo->fetchAll();
        foreach($rowsResumo as $rowR) {
            $status = $rowR['status'];
            $total = (int)$rowR['total'];
            if(isset($resumo_contratos[$status])) {
                $resumo_contratos[$status] = $total;
                $resumo_contratos['total'] += $total;
            }
        }
    } catch(PDOException $e) {
    }
    
    $query = "
        SELECT c.id, c.cliente_id, cli.nome as cliente_nome, cli.cidade, cli.estado,
               c.modelo_id, m.nome as modelo_nome, m.versao,
               c.data_inicio, c.data_fim, c.status, c.observacoes, c.criado_em
        FROM contratos c
        JOIN clientes cli ON c.cliente_id = cli.id
        LEFT JOIN modelos_contrato m ON c.modelo_id = m.id
        WHERE 1=1
    ";
    
    $params = [];
    
    if($status_filter === 'ativos') {
        $query .= " AND c.status = 'ativo'";
    } elseif($status_filter === 'encerrados') {
        $query .= " AND c.status = 'encerrado'";
    } elseif($status_filter === 'cancelados') {
        $query .= " AND c.status = 'cancelado'";
    }
    
    $query .= " ORDER BY cli.nome ASC, c.data_inicio DESC";
    
    try {
        $stmt = $db->prepare($query);
        foreach($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $contratos = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar contratos: ' . $e->getMessage();
    }
}

$ddl_contratos = "CREATE TABLE `contratos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cliente_id` int NOT NULL,
  `modelo_id` int NOT NULL,
  `data_inicio` date NOT NULL,
  `data_fim` date DEFAULT NULL,
  `status` enum('ativo','encerrado','cancelado') NOT NULL DEFAULT 'ativo',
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
    <title>Contratos | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-file-contract"></i> Contratos</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_contratos_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o módulo de contratos, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_contratos); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Total de contratos</label>
                            <div style="font-size:1.4rem;font-weight:600;"><?php echo $resumo_contratos['total']; ?></div>
                        </div>
                        <div class="form-group">
                            <label>Ativos / Encerrados / Cancelados</label>
                            <div>
                                <span class="status-badge status-aberta"><?php echo $resumo_contratos['ativo']; ?> ativos</span>
                                <span class="status-badge status-concluida" style="margin-left:0.5rem;"><?php echo $resumo_contratos['encerrado']; ?> encerrados</span>
                                <span class="status-badge status-cancelada" style="margin-left:0.5rem;"><?php echo $resumo_contratos['cancelado']; ?> cancelados</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Clientes ativos sem contrato</label>
                            <div style="font-size:1.1rem;font-weight:500;"><?php echo $total_clientes_sem_contrato; ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <?php if($contrato_visualizacao && $conteudo_contrato_renderizado !== null): ?>
                <div class="card">
                    <div class="card-header">
                        <h3>Visualização de Contrato</h3>
                    </div>
                    <div class="card-body">
                        <p>
                            <strong>Cliente:</strong>
                            <?php echo htmlspecialchars($contrato_visualizacao['nome']); ?>
                            |
                            <strong>Modelo:</strong>
                            <?php echo htmlspecialchars($contrato_visualizacao['modelo_nome']); ?>
                            <?php if(!empty($contrato_visualizacao['versao'])): ?>
                                v<?php echo htmlspecialchars($contrato_visualizacao['versao']); ?>
                            <?php endif; ?>
                            |
                            <strong>Período:</strong>
                            <?php echo !empty($contrato_visualizacao['data_inicio']) ? date('d/m/Y', strtotime($contrato_visualizacao['data_inicio'])) : '—'; ?>
                            -
                            <?php echo !empty($contrato_visualizacao['data_fim']) ? date('d/m/Y', strtotime($contrato_visualizacao['data_fim'])) : 'Indeterminado'; ?>
                        </p>
                        <?php if(count($planos_visualizacao) > 0): ?>
                            <div class="form-group" style="margin-bottom: 0.75rem;">
                                <label>Plano usado nos dados do contrato</label>
                                <select onchange="mudarPlanoContrato(this.value)" style="min-width: 260px;">
                                    <?php foreach($planos_visualizacao as $pl): ?>
                                        <option value="<?php echo $pl['id']; ?>">
                                            <?php echo htmlspecialchars($pl['nome']); ?>
                                            (<?php echo (int)$pl['velocidade_download']; ?> / <?php echo (int)$pl['velocidade_upload']; ?> Mbps)
                                            <?php if(!empty($pl['data_contratacao'])): ?>
                                                - desde <?php echo date('d/m/Y', strtotime($pl['data_contratacao'])); ?>
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="contrato-preview-actions" style="margin-bottom: 1rem;">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">
                                <i class="fas fa-print"></i> Imprimir
                            </button>
                        </div>
                        <div class="contrato-preview" style="background: #ffffff; padding: 1.5rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; max-height: 60vh; overflow: auto; font-family: serif; font-size: 0.95rem; line-height: 1.6;">
                            <?php echo nl2br($conteudo_contrato_renderizado); ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <div class="card">
                <div class="card-header">
                    <h3>Novo Contrato</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Cliente</label>
                                <select name="cliente_id" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach($clientes as $cli): ?>
                                        <option value="<?php echo $cli['id']; ?>" <?php echo isset($_GET['cliente_id']) && (int)$_GET['cliente_id'] === (int)$cli['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cli['nome']); ?> (<?php echo htmlspecialchars($cli['cidade']); ?>/<?php echo htmlspecialchars($cli['estado']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Modelo de Contrato</label>
                                <select name="modelo_id" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach($modelos as $m): ?>
                                        <option value="<?php echo $m['id']; ?>">
                                            <?php echo htmlspecialchars($m['nome']); ?> v<?php echo htmlspecialchars($m['versao']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Data de Início</label>
                                <input type="date" name="data_inicio" required>
                            </div>
                            <div class="form-group">
                                <label>Data de Fim</label>
                                <input type="date" name="data_fim">
                            </div>
                            <div class="form-group">
                                <label>Status</label>
                                <select name="status">
                                    <option value="ativo">Ativo</option>
                                    <option value="encerrado">Encerrado</option>
                                    <option value="cancelado">Cancelado</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Observações</label>
                            <textarea name="observacoes" rows="2" placeholder="Informações adicionais sobre o contrato."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Contrato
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
                                <option value="todos" <?php echo $status_filter === 'todos' ? 'selected' : ''; ?>>Todos</option>
                                <option value="ativos" <?php echo $status_filter === 'ativos' ? 'selected' : ''; ?>>Ativos</option>
                                <option value="encerrados" <?php echo $status_filter === 'encerrados' ? 'selected' : ''; ?>>Encerrados</option>
                                <option value="cancelados" <?php echo $status_filter === 'cancelados' ? 'selected' : ''; ?>>Cancelados</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
            
            <?php if(count($clientes_sem_contrato) > 0): ?>
                <div class="card">
                    <div class="card-header">
                        <h3>Clientes Ativos Sem Contrato</h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Cidade/UF</th>
                                        <th>Ação</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($clientes_sem_contrato as $cs): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($cs['nome']); ?></td>
                                            <td><?php echo htmlspecialchars($cs['cidade']); ?>/<?php echo htmlspecialchars($cs['estado']); ?></td>
                                            <td>
                                                <a href="contratos.php?cliente_id=<?php echo $cs['id']; ?>" class="btn btn-primary btn-sm">
                                                    Criar contrato
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header">
                    <h3>Contratos Cadastrados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($contratos) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Modelo</th>
                                        <th>Início</th>
                                        <th>Fim</th>
                                        <th>Status</th>
                                        <th>Criado em</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($contratos as $c): ?>
                                        <tr>
                                            <td>
                                                <?php echo htmlspecialchars($c['cliente_nome']); ?><br>
                                                <small><?php echo htmlspecialchars($c['cidade']); ?>/<?php echo htmlspecialchars($c['estado']); ?></small>
                                            </td>
                                            <td>
                                                <?php echo $c['modelo_nome'] ? htmlspecialchars($c['modelo_nome']) : '—'; ?>
                                                <?php if($c['modelo_nome']): ?>
                                                    <small>v<?php echo htmlspecialchars($c['versao']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('d/m/Y', strtotime($c['data_inicio'])); ?></td>
                                            <td><?php echo $c['data_fim'] ? date('d/m/Y', strtotime($c['data_fim'])) : '—'; ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $c['status'] === 'ativo' ? 'status-aberta' : ($c['status'] === 'encerrado' ? 'status-concluida' : 'status-cancelada'); ?>">
                                                    <?php echo ucfirst($c['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $c['criado_em'] ? date('d/m/Y H:i', strtotime($c['criado_em'])) : '—'; ?></td>
                                            <td>
                                                <a href="contratos.php?visualizar=<?php echo $c['id']; ?>&status=<?php echo urlencode($status_filter); ?>" class="btn btn-secondary btn-sm">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <form method="POST" style="display:inline-block">
                                                    <input type="hidden" name="action" value="atualizar_status">
                                                    <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                                    <select name="status" onchange="this.form.submit()">
                                                        <option value="ativo" <?php echo $c['status'] === 'ativo' ? 'selected' : ''; ?>>Ativo</option>
                                                        <option value="encerrado" <?php echo $c['status'] === 'encerrado' ? 'selected' : ''; ?>>Encerrado</option>
                                                        <option value="cancelado" <?php echo $c['status'] === 'cancelado' ? 'selected' : ''; ?>>Cancelado</option>
                                                    </select>
                                                </form>
                                                <form method="POST" style="display:inline-block" onsubmit="return confirm('Confirma excluir este contrato?');">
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
                            Nenhum contrato encontrado para o filtro selecionado.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <script>
        function mudarPlanoContrato(planoId) {
            var url = 'contratos.php?visualizar=<?php echo $contrato_visualizacao ? (int)$contrato_visualizacao['id'] : 0; ?>&status=<?php echo urlencode($status_filter); ?>';
            if(planoId) {
                url += '&plano_id=' + encodeURIComponent(planoId);
            }
            window.location.href = url;
        }
    </script>
