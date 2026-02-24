<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Verificar se functions.php existe e incluir
if(file_exists('../includes/functions.php')) {
    require_once '../includes/functions.php';
}

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

// Função formatarCPF (fallback)
if(!function_exists('formatarCPF')) {
    function formatarCPF($cpf) {
        $cpf = preg_replace('/[^0-9]/', '', $cpf);
        if(strlen($cpf) === 11) {
            return substr($cpf, 0, 3) . '.' . 
                   substr($cpf, 3, 3) . '.' . 
                   substr($cpf, 6, 3) . '-' . 
                   substr($cpf, 9, 2);
        }
        return $cpf;
    }
}

// Função formatarTelefone (fallback)
if(!function_exists('formatarTelefone')) {
    function formatarTelefone($telefone) {
        $telefone = preg_replace('/[^0-9]/', '', $telefone);
        if(strlen($telefone) == 11) {
            return '(' . substr($telefone, 0, 2) . ') ' . 
                   substr($telefone, 2, 1) . ' ' . 
                   substr($telefone, 3, 4) . '-' . 
                   substr($telefone, 7, 4);
        }
        return $telefone;
    }
}

// Processar ações
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'adicionar_material') {
        $nome = isset($_POST['nome']) ? trim($_POST['nome']) : '';
        $tipo = isset($_POST['tipo']) ? $_POST['tipo'] : '';
        $quantidade = isset($_POST['quantidade']) ? intval($_POST['quantidade']) : 0;
        $unidade = isset($_POST['unidade']) ? $_POST['unidade'] : 'unidade';
        $valor_unitario = isset($_POST['valor_unitario']) ? floatval(str_replace(',', '.', str_replace('R$', '', $_POST['valor_unitario']))) : 0;
        
        if(empty($nome) || empty($tipo) || $quantidade <= 0) {
            $_SESSION['error'] = 'Dados incompletos para adicionar material';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO materiais (nome, tipo, quantidade, unidade, valor_unitario, status) 
                    VALUES (:nome, :tipo, :quantidade, :unidade, :valor_unitario, 'disponivel')
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':quantidade', $quantidade);
                $stmt->bindParam(':unidade', $unidade);
                $stmt->bindParam(':valor_unitario', $valor_unitario);
                $stmt->execute();
                
                $_SESSION['success'] = 'Material adicionado com sucesso!';
                
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao adicionar material: ' . $e->getMessage();
                error_log("Erro ao adicionar material: " . $e->getMessage());
            }
        }
        
        header('Location: estoque.php');
        exit();
        
    } elseif($action === 'atualizar_material') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $quantidade = isset($_POST['quantidade']) ? intval($_POST['quantidade']) : 0;
        $valor_unitario = isset($_POST['valor_unitario']) ? floatval(str_replace(',', '.', str_replace('R$', '', $_POST['valor_unitario']))) : 0;
        
        if($id <= 0 || $quantidade < 0) {
            $_SESSION['error'] = 'Dados inválidos';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE materiais 
                    SET quantidade = :quantidade, 
                        valor_unitario = :valor_unitario,
                        status = CASE WHEN :quantidade > 0 THEN 'disponivel' ELSE 'indisponivel' END
                    WHERE id = :id
                ");
                $stmt->bindParam(':quantidade', $quantidade);
                $stmt->bindParam(':valor_unitario', $valor_unitario);
                $stmt->bindParam(':id', $id);
                $stmt->execute();
                
                $_SESSION['success'] = 'Material atualizado com sucesso!';
                
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar material: ' . $e->getMessage();
                error_log("Erro ao atualizar material: " . $e->getMessage());
            }
        }
        
        header('Location: estoque.php');
        exit();
        
    } elseif($action === 'entrada_estoque') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $quantidade = isset($_POST['quantidade']) ? intval($_POST['quantidade']) : 0;
        $observacoes = isset($_POST['observacoes']) ? $_POST['observacoes'] : '';
        
        if($id <= 0 || $quantidade <= 0) {
            $_SESSION['error'] = 'Dados inválidos para entrada';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE materiais 
                    SET quantidade = quantidade + :quantidade,
                        status = 'disponivel'
                    WHERE id = :id
                ");
                $stmt->bindParam(':quantidade', $quantidade);
                $stmt->bindParam(':id', $id);
                $stmt->execute();
                
                $_SESSION['success'] = "Entrada de {$quantidade} unidades registrada com sucesso!";
                
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao registrar entrada: ' . $e->getMessage();
                error_log("Erro ao registrar entrada: " . $e->getMessage());
            }
        }
        
        header('Location: estoque.php');
        exit();
        
    } elseif($action === 'saida_estoque') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $quantidade = isset($_POST['quantidade']) ? intval($_POST['quantidade']) : 0;
        $os_id = isset($_POST['os_id']) ? intval($_POST['os_id']) : null;
        $observacoes = isset($_POST['observacoes']) ? $_POST['observacoes'] : '';
        
        if($id <= 0 || $quantidade <= 0) {
            $_SESSION['error'] = 'Dados inválidos para saída';
        } else {
            try {
                $db->beginTransaction();
                
                // Verificar estoque
                $stmt = $db->prepare("SELECT quantidade FROM materiais WHERE id = :id");
                $stmt->bindParam(':id', $id);
                $stmt->execute();
                $material = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if($material && $material['quantidade'] >= $quantidade) {
                    // Registrar saída
                    $stmt = $db->prepare("
                        UPDATE materiais 
                        SET quantidade = quantidade - :quantidade,
                            status = CASE WHEN quantidade - :quantidade > 0 THEN 'disponivel' ELSE 'indisponivel' END
                        WHERE id = :id
                    ");
                    $stmt->bindParam(':quantidade', $quantidade);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    
                    // Registrar uso em OS se especificado
                    if($os_id > 0) {
                        $stmt = $db->prepare("
                            INSERT INTO uso_materiais (ordem_servico_id, material_id, quantidade, observacoes) 
                            VALUES (:os_id, :material_id, :quantidade, :observacoes)
                        ");
                        $stmt->bindParam(':os_id', $os_id);
                        $stmt->bindParam(':material_id', $id);
                        $stmt->bindParam(':quantidade', $quantidade);
                        $stmt->bindParam(':observacoes', $observacoes);
                        $stmt->execute();
                    }
                    
                    $db->commit();
                    $_SESSION['success'] = "Saída de {$quantidade} unidades registrada com sucesso!";
                    
                } else {
                    $db->rollBack();
                    $_SESSION['error'] = 'Estoque insuficiente para esta saída';
                }
                
            } catch(PDOException $e) {
                $db->rollBack();
                $_SESSION['error'] = 'Erro ao registrar saída: ' . $e->getMessage();
                error_log("Erro ao registrar saída: " . $e->getMessage());
            }
        }
        
        header('Location: estoque.php');
        exit();
    }
}

// Filtros
$tipo_filter = isset($_GET['tipo']) ? $_GET['tipo'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Obter materiais
$query = "SELECT * FROM materiais WHERE 1=1";
$params = [];

if(!empty($tipo_filter)) {
    $query .= " AND tipo = :tipo";
    $params[':tipo'] = $tipo_filter;
}

if(!empty($status_filter)) {
    $query .= " AND status = :status";
    $params[':status'] = $status_filter;
}

$query .= " ORDER BY tipo, nome ASC";

$stmt = $db->prepare($query);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$materiais = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obter tipos únicos para filtro
$stmt = $db->query("SELECT DISTINCT tipo FROM materiais ORDER BY tipo");
$tipos_unicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas
$stmt = $db->query("
    SELECT 
        COUNT(*) as total_itens,
        SUM(quantidade) as total_quantidade,
        SUM(quantidade * valor_unitario) as valor_total_estoque,
        SUM(CASE WHEN quantidade <= 5 THEN 1 ELSE 0 END) as itens_baixo_estoque
    FROM materiais
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Materiais com estoque baixo
$stmt = $db->query("
    SELECT * FROM materiais 
    WHERE quantidade <= 5 AND quantidade > 0 
    ORDER BY quantidade ASC
    LIMIT 10
");
$estoque_baixo = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Histórico de movimentações (últimas 20)
$stmt = $db->query("
    SELECT um.*, m.nome as material_nome, m.tipo, 
           os.id as os_id, c.nome as cliente_nome,
           (SELECT nome FROM tecnicos WHERE id = os.tecnico_id) as tecnico_nome
    FROM uso_materiais um
    JOIN materiais m ON um.material_id = m.id
    LEFT JOIN ordens_servico os ON um.ordem_servico_id = os.id
    LEFT JOIN clientes c ON os.cliente_id = c.id
    ORDER BY um.data_uso DESC
    LIMIT 20
");
$historico = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controle de Estoque | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Controle de Estoque</h1>
            <button class="btn btn-primary" onclick="openModal('modalAdicionar')">
                <i class="fas fa-plus"></i> Novo Material
            </button>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <!-- Estatísticas -->
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon boxes"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['total_itens']; ?></h3>
                    <p>Itens Cadastrados</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon clients"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['total_quantidade']; ?></h3>
                    <p>Unidades em Estoque</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon money"></div>
                <div class="stat-info">
                    <h3>R$ <?php echo number_format($stats['valor_total_estoque'], 2, ',', '.'); ?></h3>
                    <p>Valor Total</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3><?php echo $stats['itens_baixo_estoque']; ?></h3>
                    <p>Estoque Baixo</p>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="filters">
            <select onchange="location.href='?tipo='+this.value">
                <option value="">Todos os Tipos</option>
                <?php
                $tipos_disponiveis = [
                    'conector_rj45' => 'Conector RJ45',
                    'conector_upc_apc' => 'Conector UPC/APC',
                    'cabo_rede' => 'Cabo de Rede',
                    'cabo_fibra' => 'Cabo Fibra Óptica',
                    'roteador' => 'Roteador',
                    'onu' => 'ONU',
                    'ont' => 'ONT',
                    'outros' => 'Outros'
                ];
                
                foreach($tipos_disponiveis as $key => $label):
                ?>
                    <option value="<?php echo $key; ?>" <?php echo $tipo_filter == $key ? 'selected' : ''; ?>>
                        <?php echo $label; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select onchange="location.href='?tipo=<?php echo $tipo_filter; ?>&status='+this.value">
                <option value="">Todos os Status</option>
                <option value="disponivel" <?php echo $status_filter == 'disponivel' ? 'selected' : ''; ?>>Disponível</option>
                <option value="indisponivel" <?php echo $status_filter == 'indisponivel' ? 'selected' : ''; ?>>Indisponível</option>
            </select>
            
            <div class="btn-group">
                <button class="btn btn-secondary" onclick="window.location.href='relatorio_estoque.php'">
                    <i class="fas fa-file-pdf"></i> Relatório PDF
                </button>
                <button class="btn btn-success" onclick="window.print()">
                    <i class="fas fa-print"></i> Imprimir
                </button>
            </div>
        </div>
        
        <!-- Tabela de Estoque -->
        <div class="card">
            <div class="card-header">
                <h3>Inventário de Materiais</h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table" id="estoqueTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Material</th>
                                <th>Tipo</th>
                                <th>Quantidade</th>
                                <th>Unidade</th>
                                <th>Valor Unitário</th>
                                <th>Valor Total</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(count($materiais) > 0): ?>
                                <?php foreach($materiais as $material): ?>
                                <tr>
                                    <td><?php echo $material['id']; ?></td>
                                    <td><?php echo htmlspecialchars($material['nome']); ?></td>
                                    <td><span class="tipo-badge tipo-<?php echo $material['tipo']; ?>"><?php echo formatarTipo($material['tipo']); ?></span></td>
                                    <td>
                                        <span class="quantity-display <?php echo $material['quantidade'] <= 5 ? 'low-stock' : ''; ?>">
                                            <?php echo $material['quantidade']; ?>
                                        </span>
                                    </td>
                                    <td><?php echo $material['unidade']; ?></td>
                                    <td>R$ <?php echo number_format($material['valor_unitario'], 2, ',', '.'); ?></td>
                                    <td><strong>R$ <?php echo number_format($material['quantidade'] * $material['valor_unitario'], 2, ',', '.'); ?></strong></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $material['status']; ?>">
                                            <?php echo ucfirst($material['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-info" title="Ver Histórico" onclick="verHistorico(<?php echo $material['id']; ?>)">
                                                <i class="fas fa-history"></i>
                                            </button>
                                            <button class="btn btn-sm btn-warning" title="Editar" onclick="editarMaterial(<?php echo $material['id']; ?>, '<?php echo addslashes($material['nome']); ?>', <?php echo $material['quantidade']; ?>, <?php echo $material['valor_unitario']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-success" title="Entrada" onclick="entradaEstoque(<?php echo $material['id']; ?>, '<?php echo addslashes($material['nome']); ?>')">
                                                <i class="fas fa-sign-in-alt"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger" title="Saída" onclick="saidaEstoque(<?php echo $material['id']; ?>, '<?php echo addslashes($material['nome']); ?>', <?php echo $material['quantidade']; ?>)">
                                                <i class="fas fa-sign-out-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center">Nenhum material encontrado.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="6" style="text-align: right;">Total Geral:</th>
                                <th><strong>R$ <?php echo number_format($stats['valor_total_estoque'], 2, ',', '.'); ?></strong></th>
                                <th colspan="2"></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Alerta de Estoque Baixo -->
        <?php if(count($estoque_baixo) > 0): ?>
        <div class="card" style="margin-top: 1.5rem; background: #fffbeb; border-left: 4px solid #f59e0b;">
            <div class="card-header" style="background: #f59e0b; color: white;">
                <h3><i class="fas fa-exclamation-triangle"></i> Alerta de Estoque Baixo</h3>
            </div>
            <div class="card-body">
                <p><strong>Atenção:</strong> Os seguintes materiais estão com estoque baixo (5 ou menos unidades):</p>
                <ul>
                    <?php foreach($estoque_baixo as $item): ?>
                        <li>
                            <strong><?php echo $item['nome']; ?></strong> - 
                            <?php echo $item['quantidade']; ?> <?php echo $item['unidade']; ?> restantes
                            <button class="btn btn-sm btn-warning" onclick="entradaEstoque(<?php echo $item['id']; ?>, '<?php echo addslashes($item['nome']); ?>')" style="margin-left: 10px;">
                                <i class="fas fa-plus"></i> Repor
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Histórico de Movimentações -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Últimas Movimentações</h3>
            </div>
            <div class="card-body">
                <?php if(count($historico) > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Material</th>
                                <th>Quantidade</th>
                                <th>OS #</th>
                                <th>Técnico</th>
                                <th>Cliente</th>
                                <th>Observações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($historico as $mov): ?>
                            <tr>
                                <td><?php echo date('d/m H:i', strtotime($mov['data_uso'])); ?></td>
                                <td><?php echo htmlspecialchars($mov['material_nome']); ?></td>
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
                                <td><?php echo $mov['tecnico_nome'] ?? '-'; ?></td>
                                <td><?php echo $mov['cliente_nome'] ?? '-'; ?></td>
                                <td><?php echo $mov['observacoes'] ?? '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center">Nenhuma movimentação registrada recentemente.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Modal Adicionar Material -->
    <div id="modalAdicionar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Adicionar Novo Material</h2>
                <span class="close" onclick="closeModal('modalAdicionar')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="adicionar_material">
                <div class="form-group">
                    <label>Nome do Material *</label>
                    <input type="text" name="nome" required placeholder="Ex: Conector RJ45 Cat6">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Tipo *</label>
                        <select name="tipo" required>
                            <option value="">Selecione</option>
                            <option value="conector_rj45">Conector RJ45</option>
                            <option value="conector_upc_apc">Conector UPC/APC</option>
                            <option value="cabo_rede">Cabo de Rede</option>
                            <option value="cabo_fibra">Cabo Fibra Óptica</option>
                            <option value="roteador">Roteador</option>
                            <option value="onu">ONU</option>
                            <option value="ont">ONT</option>
                            <option value="outros">Outros</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Unidade *</label>
                        <select name="unidade" required>
                            <option value="unidade">Unidade</option>
                            <option value="metro">Metro</option>
                            <option value="caixa">Caixa</option>
                            <option value="pacote">Pacote</option>
                            <option value="par">Par</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Quantidade Inicial *</label>
                        <input type="number" name="quantidade" min="1" required>
                    </div>
                    <div class="form-group">
                        <label>Valor Unitário</label>
                        <input type="text" name="valor_unitario" class="money-mask" placeholder="R$ 0,00">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalAdicionar')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Adicionar Material</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Editar Material -->
    <div id="modalEditar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Material</h2>
                <span class="close" onclick="closeModal('modalEditar')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="atualizar_material">
                <input type="hidden" name="id" id="editar_material_id">
                <div class="form-group">
                    <label>Nome</label>
                    <input type="text" id="editar_nome" readonly>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Nova Quantidade *</label>
                        <input type="number" name="quantidade" id="editar_quantidade" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Novo Valor Unitário</label>
                        <input type="text" name="valor_unitario" id="editar_valor_unitario" class="money-mask" placeholder="R$ 0,00">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalEditar')">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Atualizar Material</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Entrada de Estoque -->
    <div id="modalEntrada" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Entrada de Estoque</h2>
                <span class="close" onclick="closeModal('modalEntrada')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="entrada_estoque">
                <input type="hidden" name="id" id="entrada_material_id">
                <div class="form-group">
                    <label>Material</label>
                    <input type="text" id="entrada_nome" readonly>
                </div>
                <div class="form-group">
                    <label>Quantidade para Entrada *</label>
                    <input type="number" name="quantidade" min="1" required>
                </div>
                <div class="form-group">
                    <label>Observações</label>
                    <textarea name="observacoes" rows="3" placeholder="Ex: Compra de reposição, nota fiscal #12345"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalEntrada')">Cancelar</button>
                    <button type="submit" class="btn btn-success">Registrar Entrada</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Saída de Estoque -->
    <div id="modalSaida" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Saída de Estoque</h2>
                <span class="close" onclick="closeModal('modalSaida')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="saida_estoque">
                <input type="hidden" name="id" id="saida_material_id">
                <div class="form-group">
                    <label>Material</label>
                    <input type="text" id="saida_nome" readonly>
                    <small id="saida_estoque_atual" style="color: #666;"></small>
                </div>
                <div class="form-group">
                    <label>Quantidade para Saída *</label>
                    <input type="number" name="quantidade" id="saida_quantidade" min="1" required>
                </div>
                <div class="form-group">
                    <label>Ordem de Serviço (opcional)</label>
                    <input type="number" name="os_id" placeholder="ID da OS" min="1">
                </div>
                <div class="form-group">
                    <label>Observações</label>
                    <textarea name="observacoes" rows="3" placeholder="Ex: Instalação para cliente X, manutenção em Y"></textarea>
                </div>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>Atenção:</strong> Esta ação não pode ser desfeita. Certifique-se de que a saída está correta.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalSaida')">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Registrar Saída</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script src="../assets/js/estoque.js"></script>
    <script>
        function formatarTipo(tipo) {
            const tipos = {
                'conector_rj45': 'Conector RJ45',
                'conector_upc_apc': 'Conector UPC/APC',
                'cabo_rede': 'Cabo de Rede',
                'cabo_fibra': 'Cabo Fibra Óptica',
                'roteador': 'Roteador',
                'onu': 'ONU',
                'ont': 'ONT',
                'outros': 'Outros'
            };
            return tipos[tipo] || tipo;
        }
        
        function editarMaterial(id, nome, quantidade, valorUnitario) {
            document.getElementById('editar_material_id').value = id;
            document.getElementById('editar_nome').value = nome;
            document.getElementById('editar_quantidade').value = quantidade;
            document.getElementById('editar_valor_unitario').value = valorUnitario > 0 ? 'R$ ' + valorUnitario.toFixed(2).replace('.', ',') : '';
            openModal('modalEditar');
        }
        
        function entradaEstoque(id, nome) {
            document.getElementById('entrada_material_id').value = id;
            document.getElementById('entrada_nome').value = nome;
            openModal('modalEntrada');
        }
        
        function saidaEstoque(id, nome, estoqueAtual) {
            document.getElementById('saida_material_id').value = id;
            document.getElementById('saida_nome').value = nome;
            document.getElementById('saida_estoque_atual').textContent = 'Estoque atual: ' + estoqueAtual + ' unidades';
            document.getElementById('saida_quantidade').max = estoqueAtual;
            openModal('modalSaida');
        }
        
        function verHistorico(id) {
            window.location.href = 'historico_material.php?id=' + id;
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
        
        // Inicializar máscaras
        document.addEventListener('DOMContentLoaded', function() {
            // Máscara de moeda
            const moneyInputs = document.querySelectorAll('.money-mask');
            moneyInputs.forEach(input => {
                input.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\D/g, '');
                    value = (value / 100).toFixed(2) + '';
                    value = value.replace(".", ",");
                    value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
                    
                    if(value.startsWith('.')) {
                        value = '0' + value;
                    }
                    
                    e.target.value = 'R$ ' + value;
                });
            });
        });
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>

<style>
.boxes {
    background: #8b5cf6;
    color: white;
}

.tipo-badge {
    padding: 0.375rem 0.875rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-block;
}

.tipo-badge.tipo-conector_rj45 { background: #dbeafe; color: #1e40af; }
.tipo-badge.tipo-conector_upc_apc { background: #ffedd5; color: #c2410c; }
.tipo-badge.tipo-cabo_rede { background: #dcfce7; color: #15803d; }
.tipo-badge.tipo-cabo_fibra { background: #f0abfc; color: #701a75; }
.tipo-badge.tipo-roteador { background: #ede9fe; color: #5b21b6; }
.tipo-badge.tipo-onu { background: #dbeafe; color: #1e40af; }
.tipo-badge.tipo-ont { background: #fef3c7; color: #92400e; }
.tipo-badge.tipo-outros { background: #e5e7eb; color: #374151; }

.quantity-display {
    font-weight: 600;
    font-size: 1.1rem;
}

.quantity-display.low-stock {
    color: #ef4444;
    font-weight: 700;
}

.table-responsive {
    overflow-x: auto;
}

@media print {
    .page-header .btn-group,
    .filters .btn-group,
    .btn-group,
    .modal,
    .close {
        display: none !important;
    }
    
    body {
        background: white;
    }
    
    .card {
        break-inside: avoid;
    }
}
</style>