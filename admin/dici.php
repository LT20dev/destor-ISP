<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_clientes_existe = false;
$tabela_faturas_existe = false;
$tabela_planos_existe = false;
$tabela_exportacoes_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'clientes'");
    $tabela_clientes_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'faturas'");
    $tabela_faturas_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'planos'");
    $tabela_planos_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

try {
    $stmt = $db->query("SHOW TABLES LIKE 'exportacoes_fiscais'");
    $tabela_exportacoes_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
}

if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'gerar_dici') {
    $tipo = $_POST['tipo'] ?? 'assinantes';
    $ano = isset($_POST['ano']) ? (int)$_POST['ano'] : (int)date('Y');
    $mes = isset($_POST['mes']) ? (int)$_POST['mes'] : (int)date('n');
    if($ano < 2000 || $ano > 2100) {
        $ano = (int)date('Y');
    }
    if($mes < 1 || $mes > 12) {
        $mes = (int)date('n');
    }
    
    $inicio = sprintf('%04d-%02d-01', $ano, $mes);
    $fim = date('Y-m-t', strtotime($inicio));
    
    $apenas_ativos = isset($_POST['apenas_ativos']) ? 1 : 0;
    $status_fatura = $_POST['status_fatura'] ?? 'todos';
    
    $dados = [];
    $headers = [];
    
    if($tipo === 'assinantes' && $tabela_clientes_existe && $tabela_planos_existe) {
        $headers = ['cliente_id', 'nome', 'cpf_numero', 'cidade', 'estado', 'status', 'data_cadastro', 'plano', 'velocidade_download', 'velocidade_upload', 'preco'];
        try {
            $sql = "
                SELECT c.id as cliente_id,
                       c.nome,
                       c.cpf,
                       c.cidade,
                       c.estado,
                       c.status,
                       c.data_cadastro,
                       p.nome as plano_nome,
                       p.velocidade_download,
                       p.velocidade_upload,
                       p.preco
                FROM clientes c
                LEFT JOIN clientes_planos cp ON cp.cliente_id = c.id AND cp.status = 'ativo'
                LEFT JOIN planos p ON cp.plano_id = p.id
                WHERE c.data_cadastro BETWEEN :inicio AND :fim
            ";
            if($apenas_ativos && $tabela_clientes_existe) {
                $sql .= " AND c.status = 'ativo'";
            }
            $stmt = $db->prepare($sql);
            $stmt->bindParam(':inicio', $inicio);
            $stmt->bindParam(':fim', $fim);
            $stmt->execute();
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cpf_numero = preg_replace('/[^0-9]/', '', $row['cpf']);
                $dados[] = [
                    $row['cliente_id'],
                    $row['nome'],
                    $cpf_numero,
                    $row['cidade'],
                    $row['estado'],
                    $row['status'],
                    $row['data_cadastro'],
                    $row['plano_nome'],
                    $row['velocidade_download'],
                    $row['velocidade_upload'],
                    $row['preco']
                ];
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao gerar dados de assinantes: ' . $e->getMessage();
        }
    } elseif($tipo === 'faturamento' && $tabela_faturas_existe && $tabela_clientes_existe && $tabela_planos_existe) {
        $headers = ['fatura_id', 'cliente_id', 'cliente_nome', 'plano', 'valor', 'data_vencimento', 'data_pagamento', 'status'];
        try {
            $sql = "
                SELECT f.id as fatura_id,
                       c.id as cliente_id,
                       c.nome as cliente_nome,
                       p.nome as plano_nome,
                       f.valor,
                       f.data_vencimento,
                       f.data_pagamento,
                       f.status
                FROM faturas f
                JOIN clientes c ON f.cliente_id = c.id
                LEFT JOIN planos p ON f.plano_id = p.id
                WHERE f.data_vencimento BETWEEN :inicio AND :fim
            ";
            if($status_fatura === 'pendente_vencido') {
                $sql .= " AND f.status IN ('pendente','vencido')";
            } elseif($status_fatura !== 'todos') {
                $sql .= " AND f.status = :status_fatura";
            }
            $stmt = $db->prepare($sql);
            $stmt->bindParam(':inicio', $inicio);
            $stmt->bindParam(':fim', $fim);
            if($status_fatura !== 'todos' && $status_fatura !== 'pendente_vencido') {
                $stmt->bindParam(':status_fatura', $status_fatura);
            }
            $stmt->execute();
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $dados[] = [
                    $row['fatura_id'],
                    $row['cliente_id'],
                    $row['cliente_nome'],
                    $row['plano_nome'],
                    $row['valor'],
                    $row['data_vencimento'],
                    $row['data_pagamento'],
                    $row['status']
                ];
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao gerar dados de faturamento: ' . $e->getMessage();
        }
    }
    
    if(!empty($headers) && !empty($dados)) {
        if($tabela_exportacoes_existe) {
            $tipo_export = $tipo === 'assinantes' ? 'dici_assinantes' : 'dici_faturamento';
            $filtros = $tipo === 'assinantes'
                ? json_encode(['apenas_ativos' => (bool)$apenas_ativos])
                : json_encode(['status_fatura' => $status_fatura]);
            try {
                $stmtLog = $db->prepare("
                    INSERT INTO exportacoes_fiscais (tipo, formato, ano_referencia, mes_referencia, filtros)
                    VALUES (:tipo, 'csv', :ano, :mes, :filtros)
                ");
                $stmtLog->bindValue(':tipo', $tipo_export);
                $stmtLog->bindValue(':ano', $ano, PDO::PARAM_INT);
                $stmtLog->bindValue(':mes', $mes, PDO::PARAM_INT);
                $stmtLog->bindValue(':filtros', $filtros);
                $stmtLog->execute();
            } catch(PDOException $e) {
            }
        }
        $nome_tipo = $tipo === 'assinantes' ? 'assinantes' : 'faturamento';
        $filename = 'dici_' . $nome_tipo . '_' . $ano . sprintf('%02d', $mes) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, $headers, ';');
        foreach($dados as $linha) {
            fputcsv($output, $linha, ';');
        }
        fclose($output);
        exit();
    } else {
        if(empty($dados)) {
            $_SESSION['error'] = 'Nenhum dado encontrado para o período selecionado ou tabelas necessárias não existem.';
        }
        $extra = '';
        if($tipo === 'assinantes') {
            $extra = '&apenas_ativos=' . $apenas_ativos;
        } elseif($tipo === 'faturamento') {
            $extra = '&status_fatura=' . urlencode($status_fatura);
        }
        header('Location: dici.php?ano=' . $ano . '&mes=' . $mes . '&tipo=' . $tipo . $extra);
        exit();
    }
}

$ano_atual = isset($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');
$mes_atual = isset($_GET['mes']) ? (int)$_GET['mes'] : (int)date('n');
$tipo_atual = $_GET['tipo'] ?? 'assinantes';
$apenas_ativos_atual = isset($_GET['apenas_ativos']) ? (int)$_GET['apenas_ativos'] : 1;
$status_fatura_atual = $_GET['status_fatura'] ?? 'todos';

$historico_dici = [];
if($tabela_exportacoes_existe) {
    try {
        $stmtHist = $db->query("
            SELECT tipo, formato, ano_referencia, mes_referencia, filtros, criado_em
            FROM exportacoes_fiscais
            WHERE tipo IN ('dici_assinantes', 'dici_faturamento')
            ORDER BY criado_em DESC
            LIMIT 10
        ");
        $historico_dici = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerar Arquivo DICI | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-file-export"></i> Gerar Arquivo DICI</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-body">
                <p>Área destinada à geração do arquivo DICI conforme exigências da Anatel. Aqui você poderá configurar períodos, filtros e exportar dados consolidados de assinantes e faturamento em formato CSV.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Parâmetros de Geração</h3>
            </div>
            <div class="card-body">
                <form method="POST" class="form-grid">
                    <input type="hidden" name="action" value="gerar_dici">
                    <div class="form-group">
                        <label>Tipo de Arquivo</label>
                        <select name="tipo">
                            <option value="assinantes" <?php echo $tipo_atual === 'assinantes' ? 'selected' : ''; ?>>Base de Assinantes</option>
                            <option value="faturamento" <?php echo $tipo_atual === 'faturamento' ? 'selected' : ''; ?>>Faturamento (Faturas)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Ano de Referência</label>
                        <input type="number" name="ano" value="<?php echo $ano_atual; ?>" min="2000" max="2100">
                    </div>
                    <div class="form-group">
                        <label>Mês de Referência</label>
                        <select name="mes">
                            <?php for($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $mes_atual === $m ? 'selected' : ''; ?>>
                                    <?php echo sprintf('%02d', $m); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <?php if($tipo_atual === 'assinantes'): ?>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="apenas_ativos" value="1" <?php echo $apenas_ativos_atual ? 'checked' : ''; ?>>
                                Incluir apenas clientes ativos
                            </label>
                        </div>
                    <?php elseif($tipo_atual === 'faturamento'): ?>
                        <div class="form-group">
                            <label>Status das Faturas</label>
                            <select name="status_fatura">
                                <option value="todos" <?php echo $status_fatura_atual === 'todos' ? 'selected' : ''; ?>>Todos os status</option>
                                <option value="pendente" <?php echo $status_fatura_atual === 'pendente' ? 'selected' : ''; ?>>Somente pendentes</option>
                                <option value="pago" <?php echo $status_fatura_atual === 'pago' ? 'selected' : ''; ?>>Somente pagos</option>
                                <option value="vencido" <?php echo $status_fatura_atual === 'vencido' ? 'selected' : ''; ?>>Somente vencidos</option>
                                <option value="cancelado" <?php echo $status_fatura_atual === 'cancelado' ? 'selected' : ''; ?>>Somente cancelados</option>
                                <option value="pendente_vencido" <?php echo $status_fatura_atual === 'pendente_vencido' ? 'selected' : ''; ?>>Pendentes + Vencidos</option>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="form-group" style="align-self: flex-end;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-download"></i> Gerar Arquivo CSV
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Estrutura dos Arquivos</h3>
            </div>
            <div class="card-body">
                <p><strong>Base de Assinantes</strong> (tipo: assinantes)</p>
                <p>Colunas: cliente_id, nome, cpf_numero, cidade, estado, status, data_cadastro, plano, velocidade_download, velocidade_upload, preco</p>
                <hr>
                <p><strong>Faturamento</strong> (tipo: faturamento)</p>
                <p>Colunas: fatura_id, cliente_id, cliente_nome, plano, valor, data_vencimento, data_pagamento, status</p>
                <p>Os arquivos são gerados em CSV com separador ponto e vírgula (;), compatíveis com planilhas e com pré-processamento para DICI.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Histórico de Exportações</h3>
            </div>
            <div class="card-body">
                <?php if($tabela_exportacoes_existe && count($historico_dici) > 0): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Formato</th>
                                    <th>Referência</th>
                                    <th>Filtros</th>
                                    <th>Data/Hora</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($historico_dici as $exp): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($exp['tipo']); ?></td>
                                        <td><?php echo htmlspecialchars($exp['formato']); ?></td>
                                        <td><?php echo sprintf('%02d/%04d', $exp['mes_referencia'], $exp['ano_referencia']); ?></td>
                                        <td><?php echo htmlspecialchars($exp['filtros']); ?></td>
                                        <td><?php echo htmlspecialchars($exp['criado_em']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif(!$tabela_exportacoes_existe): ?>
                    <p>Para registrar o histórico de exportações, crie a tabela <strong>exportacoes_fiscais</strong> no banco de dados com a estrutura abaixo:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.85rem;">CREATE TABLE `exportacoes_fiscais` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tipo` varchar(50) NOT NULL,
  `formato` varchar(10) NOT NULL,
  `ano_referencia` int NOT NULL,
  `mes_referencia` int NOT NULL,
  `filtros` text NULL,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;</pre>
                <?php else: ?>
                    <p>Nenhuma exportação registrada ainda para este módulo.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
