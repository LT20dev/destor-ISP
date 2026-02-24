<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_categorias_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'categorias_financeiras'");
    $tabela_categorias_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de categorias: ' . $e->getMessage();
}

if($tabela_categorias_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $nome = trim($_POST['nome'] ?? '');
        $tipo = $_POST['tipo'] ?? 'despesa';
        $descricao = trim($_POST['descricao'] ?? '');
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($nome === '') {
            $_SESSION['error'] = 'Informe o nome da categoria.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO categorias_financeiras (nome, tipo, descricao, ativo, data_cadastro)
                    VALUES (:nome, :tipo, :descricao, :ativo, NOW())
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Categoria criada com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao criar categoria: ' . $e->getMessage();
            }
        }
        
        header('Location: financeiro_categorias.php');
        exit();
    }
    
    if($action === 'editar') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $nome = trim($_POST['nome'] ?? '');
        $tipo = $_POST['tipo'] ?? 'despesa';
        $descricao = trim($_POST['descricao'] ?? '');
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($id <= 0 || $nome === '') {
            $_SESSION['error'] = 'Dados inválidos para edição.';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE categorias_financeiras
                    SET nome = :nome,
                        tipo = :tipo,
                        descricao = :descricao,
                        ativo = :ativo
                    WHERE id = :id
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Categoria atualizada com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar categoria: ' . $e->getMessage();
            }
        }
        
        header('Location: financeiro_categorias.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM categorias_financeiras WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Categoria removida com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover categoria: ' . $e->getMessage();
            }
        }
        
        header('Location: financeiro_categorias.php');
        exit();
    }
}

$categorias = [];

if($tabela_categorias_existe) {
    try {
        $stmt = $db->query("
            SELECT id, nome, tipo, descricao, ativo, data_cadastro
            FROM categorias_financeiras
            ORDER BY tipo, nome
        ");
        $categorias = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar categorias: ' . $e->getMessage();
    }
}

$ddl_categorias = "CREATE TABLE `categorias_financeiras` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) NOT NULL,
  `tipo` enum('receita','despesa') NOT NULL DEFAULT 'despesa',
  `descricao` text NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categorias Financeiras | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-tags"></i> Categorias Financeiras</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_categorias_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o cadastro de categorias financeiras, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_categorias); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3>Nova Categoria</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nome</label>
                                <input type="text" name="nome" required>
                            </div>
                            <div class="form-group">
                                <label>Tipo</label>
                                <select name="tipo">
                                    <option value="despesa">Despesa</option>
                                    <option value="receita">Receita</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Ativo</label>
                                <label>
                                    <input type="checkbox" name="ativo" checked>
                                    Ativo
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Descrição</label>
                            <textarea name="descricao" rows="3" placeholder="Opcional, use para facilitar relatórios."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Categoria
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Categorias Cadastradas</h3>
                </div>
                <div class="card-body">
                    <?php if(count($categorias) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>Tipo</th>
                                        <th>Status</th>
                                        <th>Cadastrada em</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($categorias as $cat): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($cat['nome']); ?></td>
                                            <td><?php echo $cat['tipo'] === 'receita' ? 'Receita' : 'Despesa'; ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $cat['ativo'] ? 'status-aberta' : 'status-cancelada'; ?>">
                                                    <?php echo $cat['ativo'] ? 'Ativa' : 'Inativa'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $cat['data_cadastro'] ? date('d/m/Y H:i', strtotime($cat['data_cadastro'])) : '-'; ?></td>
                                            <td>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="editarCategoria(<?php echo $cat['id']; ?>, '<?php echo htmlspecialchars($cat['nome'], ENT_QUOTES); ?>', '<?php echo $cat['tipo']; ?>', '<?php echo htmlspecialchars($cat['descricao'], ENT_QUOTES); ?>', <?php echo $cat['ativo'] ? 'true' : 'false'; ?>)">
                                                    <i class="fas fa-edit"></i> Editar
                                                </button>
                                                <form method="POST" style="display:inline" onsubmit="return confirm('Confirma excluir esta categoria?');">
                                                    <input type="hidden" name="action" value="excluir">
                                                    <input type="hidden" name="id" value="<?php echo $cat['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">
                                                        <i class="fas fa-trash"></i> Excluir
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
                            Nenhuma categoria cadastrada até o momento.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <?php if($tabela_categorias_existe): ?>
    <div id="modalEditar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Categoria</h2>
                <span class="close" onclick="fecharModalEditar()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nome</label>
                        <input type="text" name="nome" id="edit_nome" required>
                    </div>
                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo" id="edit_tipo">
                            <option value="despesa">Despesa</option>
                            <option value="receita">Receita</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Ativo</label>
                        <label>
                            <input type="checkbox" name="ativo" id="edit_ativo">
                            Ativo
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <textarea name="descricao" id="edit_descricao" rows="3"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalEditar()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if($tabela_categorias_existe): ?>
    <script>
        function editarCategoria(id, nome, tipo, descricao, ativo) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nome').value = nome;
            document.getElementById('edit_tipo').value = tipo;
            document.getElementById('edit_descricao').value = descricao;
            document.getElementById('edit_ativo').checked = !!ativo;
            document.getElementById('modalEditar').style.display = 'block';
        }
        
        function fecharModalEditar() {
            document.getElementById('modalEditar').style.display = 'none';
        }
        
        window.onclick = function(event) {
            var modal = document.getElementById('modalEditar');
            if(modal && event.target === modal) {
                modal.style.display = 'none';
            }
        };
    </script>
    <?php endif; ?>
</body>
</html>
