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
$empresa_nome = '';
$empresa_cnpj = '';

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

try {
    $stmt = $db->query("SELECT chave, valor FROM configuracoes WHERE chave IN ('empresa_nome', 'empresa_cnpj')");
    $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $empresa_nome = $configs['empresa_nome'] ?? '';
    $empresa_cnpj = $configs['empresa_cnpj'] ?? '';
} catch(PDOException $e) {
}

if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'gerar_nfcoms') {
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
    
    $status_fatura = $_POST['status_fatura'] ?? 'pago_vencido';
    $estado = trim($_POST['estado'] ?? '');
    $formato = $_POST['formato'] ?? 'csv';
    
    $headers = [
        'tipo_registro',
        'cliente_id',
        'cliente_nome',
        'cpf_numero',
        'cidade',
        'estado',
        'plano',
        'velocidade_download',
        'velocidade_upload',
        'valor',
        'data_vencimento',
        'data_pagamento',
        'status',
        'ano_referencia',
        'mes_referencia',
        'tipo_servico',
        'empresa_nome',
        'empresa_cnpj'
    ];
    
    $dados = [];
    
    if($tabela_faturas_existe && $tabela_clientes_existe && $tabela_planos_existe) {
        try {
            $sql = "
                SELECT f.id as fatura_id,
                       c.id as cliente_id,
                       c.nome as cliente_nome,
                       c.cpf,
                       c.cidade,
                       c.estado,
                       p.nome as plano_nome,
                       p.velocidade_download,
                       p.velocidade_upload,
                       f.valor,
                       f.data_vencimento,
                       f.data_pagamento,
                       f.status
                FROM faturas f
                JOIN clientes c ON f.cliente_id = c.id
                LEFT JOIN planos p ON f.plano_id = p.id
                WHERE f.data_vencimento BETWEEN :inicio AND :fim
            ";
            
            $params = [
                ':inicio' => $inicio,
                ':fim' => $fim
            ];
            
            if($status_fatura === 'pago_vencido') {
                $sql .= " AND f.status IN ('pago','vencido')";
            } elseif($status_fatura !== 'todos') {
                $sql .= " AND f.status = :status_fatura";
                $params[':status_fatura'] = $status_fatura;
            }
            
            if($estado !== '') {
                $sql .= " AND c.estado = :estado";
                $params[':estado'] = strtoupper($estado);
            }
            
            $stmt = $db->prepare($sql);
            foreach($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->execute();
            
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cpf_numero = preg_replace('/[^0-9]/', '', $row['cpf']);
                $dados[] = [
                    '10',
                    $row['cliente_id'],
                    $row['cliente_nome'],
                    $cpf_numero,
                    $row['cidade'],
                    $row['estado'],
                    $row['plano_nome'],
                    $row['velocidade_download'],
                    $row['velocidade_upload'],
                    $row['valor'],
                    $row['data_vencimento'],
                    $row['data_pagamento'],
                    $row['status'],
                    $ano,
                    sprintf('%02d', $mes),
                    'SCM',
                    $empresa_nome,
                    $empresa_cnpj
                ];
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = 'Erro ao gerar dados para NFComs: ' . $e->getMessage();
        }
    }
    
    if(!empty($dados)) {
        if($tabela_exportacoes_existe) {
            $filtros = json_encode([
                'status_fatura' => $status_fatura,
                'estado' => $estado
            ]);
            try {
                $stmtLog = $db->prepare("
                    INSERT INTO exportacoes_fiscais (tipo, formato, ano_referencia, mes_referencia, filtros)
                    VALUES ('nfcoms', :formato, :ano, :mes, :filtros)
                ");
                $stmtLog->bindValue(':formato', $formato);
                $stmtLog->bindValue(':ano', $ano, PDO::PARAM_INT);
                $stmtLog->bindValue(':mes', $mes, PDO::PARAM_INT);
                $stmtLog->bindValue(':filtros', $filtros);
                $stmtLog->execute();
            } catch(PDOException $e) {
            }
        }
        if($formato === 'txt') {
            $filename = 'nfcoms_' . $ano . sprintf('%02d', $mes) . '.txt';
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            $output = fopen('php://output', 'w');
            foreach($dados as $linha) {
                $linha_txt = $linha;
                $valor_float = (float)$linha_txt[9];
                $linha_txt[9] = (string)round($valor_float * 100);
                fwrite($output, implode('|', $linha_txt) . "\r\n");
            }
            fclose($output);
            exit();
        } else {
            $filename = 'nfcoms_' . $ano . sprintf('%02d', $mes) . '.csv';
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
        }
    } else {
        $_SESSION['error'] = 'Nenhum dado encontrado para o período e filtros selecionados ou tabelas necessárias não existem.';
        $qs = 'ano=' . $ano . '&mes=' . $mes . '&status_fatura=' . urlencode($status_fatura) . '&estado=' . urlencode($estado);
        header('Location: nfcoms.php?' . $qs);
        exit();
    }
}

$ano_atual = isset($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');
$mes_atual = isset($_GET['mes']) ? (int)$_GET['mes'] : (int)date('n');
$status_fatura_atual = $_GET['status_fatura'] ?? 'pago_vencido';
$estado_atual = $_GET['estado'] ?? '';

$resumo_nfcoms = null;
if($tabela_faturas_existe && $tabela_clientes_existe) {
    $inicio_resumo = sprintf('%04d-%02d-01', $ano_atual, $mes_atual);
    $fim_resumo = date('Y-m-t', strtotime($inicio_resumo));
    try {
        $sqlResumo = "
            SELECT 
                COUNT(*) as qtd,
                SUM(f.valor) as total
            FROM faturas f
            JOIN clientes c ON f.cliente_id = c.id
            WHERE f.data_vencimento BETWEEN :inicio AND :fim
        ";
        $paramsResumo = [
            ':inicio' => $inicio_resumo,
            ':fim' => $fim_resumo
        ];
        if($status_fatura_atual === 'pago_vencido') {
            $sqlResumo .= " AND f.status IN ('pago','vencido')";
        } elseif($status_fatura_atual !== 'todos') {
            $sqlResumo .= " AND f.status = :status";
            $paramsResumo[':status'] = $status_fatura_atual;
        }
        if($estado_atual !== '') {
            $sqlResumo .= " AND c.estado = :estado";
            $paramsResumo[':estado'] = strtoupper($estado_atual);
        }
        $stmtResumo = $db->prepare($sqlResumo);
        foreach($paramsResumo as $k => $v) {
            $stmtResumo->bindValue($k, $v);
        }
        $stmtResumo->execute();
        $resumo_nfcoms = $stmtResumo->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        $resumo_nfcoms = null;
    }
}

$historico_nfcoms = [];
if($tabela_exportacoes_existe) {
    try {
        $stmtHist = $db->query("
            SELECT tipo, formato, ano_referencia, mes_referencia, filtros, criado_em
            FROM exportacoes_fiscais
            WHERE tipo = 'nfcoms'
            ORDER BY criado_em DESC
            LIMIT 10
        ");
        $historico_nfcoms = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NFComs | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-file-contract"></i> NFComs</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h3>Resumo para o Período</h3>
            </div>
            <div class="card-body">
                <?php if($resumo_nfcoms && $resumo_nfcoms['qtd'] > 0): ?>
                    <p>Referência: <strong><?php echo sprintf('%02d/%04d', $mes_atual, $ano_atual); ?></strong></p>
                    <p>Faturas que atendem aos filtros: <strong><?php echo (int)$resumo_nfcoms['qtd']; ?></strong></p>
                    <p>Valor total: <strong>R$ <?php echo number_format($resumo_nfcoms['total'], 2, ',', '.'); ?></strong></p>
                <?php elseif($resumo_nfcoms && $resumo_nfcoms['qtd'] == 0): ?>
                    <p>Nenhuma fatura encontrada para o período e filtros informados.</p>
                <?php else: ?>
                    <p>Resumo indisponível. Verifique se as tabelas de faturas e clientes existem.</p>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Geração de arquivo base para NFComs a partir das faturas emitidas no período. O arquivo é gerado em formato CSV, podendo ser adaptado ao layout oficial da NFCom conforme necessário.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Parâmetros de Geração</h3>
            </div>
            <div class="card-body">
                <form method="POST" class="form-grid">
                    <input type="hidden" name="action" value="gerar_nfcoms">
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
                    <div class="form-group">
                        <label>Status das Faturas</label>
                        <select name="status_fatura">
                            <option value="pago_vencido" <?php echo $status_fatura_atual === 'pago_vencido' ? 'selected' : ''; ?>>Pagos + Vencidos</option>
                            <option value="pago" <?php echo $status_fatura_atual === 'pago' ? 'selected' : ''; ?>>Somente pagos</option>
                            <option value="vencido" <?php echo $status_fatura_atual === 'vencido' ? 'selected' : ''; ?>>Somente vencidos</option>
                            <option value="pendente" <?php echo $status_fatura_atual === 'pendente' ? 'selected' : ''; ?>>Somente pendentes</option>
                            <option value="cancelado" <?php echo $status_fatura_atual === 'cancelado' ? 'selected' : ''; ?>>Somente cancelados</option>
                            <option value="todos" <?php echo $status_fatura_atual === 'todos' ? 'selected' : ''; ?>>Todos os status</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Estado (UF)</label>
                        <input type="text" name="estado" value="<?php echo htmlspecialchars($estado_atual); ?>" maxlength="2" placeholder="Ex: SP">
                    </div>
                    <div class="form-group" style="align-self: flex-end;">
                        <button type="submit" name="formato" value="csv" class="btn btn-primary">
                            <i class="fas fa-download"></i> Gerar CSV
                        </button>
                        <button type="submit" name="formato" value="txt" class="btn btn-secondary">
                            <i class="fas fa-file-alt"></i> Gerar TXT Simplificado
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Estrutura do Arquivo Gerado</h3>
            </div>
            <div class="card-body">
                <p>Colunas geradas:</p>
                <p>tipo_registro, cliente_id, cliente_nome, cpf_numero, cidade, estado, plano, velocidade_download, velocidade_upload, valor, data_vencimento, data_pagamento, status, ano_referencia, mes_referencia, tipo_servico, empresa_nome, empresa_cnpj</p>
                <p>O campo <strong>tipo_registro</strong> é fixado em 10 para indicar registro de detalhe, <strong>cpf_numero</strong> é exportado apenas com dígitos e <strong>tipo_servico</strong> é fixado em SCM. Os campos <strong>empresa_nome</strong> e <strong>empresa_cnpj</strong> são preenchidos com os dados da aba de Configurações Gerais. No TXT simplificado, os mesmos campos são gerados em uma linha por registro, separados por barra vertical (|), com o valor em centavos.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Histórico de Exportações</h3>
            </div>
            <div class="card-body">
                <?php if($tabela_exportacoes_existe && count($historico_nfcoms) > 0): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Formato</th>
                                    <th>Referência</th>
                                    <th>Filtros</th>
                                    <th>Data/Hora</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($historico_nfcoms as $exp): ?>
                                    <tr>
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
                    <p>Para registrar o histórico de exportações, utilize a mesma tabela <strong>exportacoes_fiscais</strong> descrita no módulo DICI.</p>
                <?php else: ?>
                    <p>Nenhuma exportação registrada ainda para este módulo.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>
