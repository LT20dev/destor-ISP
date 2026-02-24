<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');
$tabela_cargos_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'cargos'");
    $tabela_cargos_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de cargos: ' . $e->getMessage();
}

if($tabela_cargos_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $nome = trim($_POST['nome'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($nome === '') {
            $_SESSION['error'] = 'Informe o nome do cargo.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO cargos (nome, descricao, ativo, criado_em, atualizado_em)
                    VALUES (:nome, :descricao, :ativo, NOW(), NOW())
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Cargo cadastrado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao cadastrar cargo: ' . $e->getMessage();
            }
        }
        
        header('Location: cargos.php');
        exit();
    }
    
    if($action === 'editar') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $nome = trim($_POST['nome'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($id <= 0 || $nome === '') {
            $_SESSION['error'] = 'Dados inválidos para edição.';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE cargos
                    SET nome = :nome,
                        descricao = :descricao,
                        ativo = :ativo,
                        atualizado_em = NOW()
                    WHERE id = :id
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Cargo atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar cargo: ' . $e->getMessage();
            }
        }
        
        header('Location: cargos.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM cargos WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Cargo removido com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover cargo: ' . $e->getMessage();
            }
        }
        
        header('Location: cargos.php');
        exit();
    }
}

$cargos = [];

if($tabela_cargos_existe) {
    try {
        $stmt = $db->query("SELECT id, nome, descricao, ativo, criado_em, atualizado_em FROM cargos ORDER BY nome ASC");
        $cargos = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar cargos: ' . $e->getMessage();
    }
}

$ddl_cargos = "CREATE TABLE `cargos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) NOT NULL,
  `descricao` text NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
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
    <title>Cargos | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-briefcase"></i> Cargos</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_cargos_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o cadastro de cargos, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_cargos); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3>Novo Cargo</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nome do Cargo</label>
                                <input type="text" name="nome" required>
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
                            <textarea name="descricao" rows="3" placeholder="Responsabilidades principais, escopo e observações do cargo."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Cargo
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Cargos Cadastrados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($cargos) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>Descrição</th>
                                        <th>Status</th>
                                        <th>Criado em</th>
                                        <th>Atualizado em</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($cargos as $cargo): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($cargo['nome']); ?></td>
                                            <td><?php echo $cargo['descricao'] ? nl2br(htmlspecialchars($cargo['descricao'])) : '—'; ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $cargo['ativo'] ? 'status-aberta' : 'status-cancelada'; ?>">
                                                    <?php echo $cargo['ativo'] ? 'Ativo' : 'Inativo'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $cargo['criado_em'] ? date('d/m/Y H:i', strtotime($cargo['criado_em'])) : '—'; ?></td>
                                            <td><?php echo $cargo['atualizado_em'] ? date('d/m/Y H:i', strtotime($cargo['atualizado_em'])) : '—'; ?></td>
                                            <td>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="editarCargo(<?php echo $cargo['id']; ?>, '<?php echo htmlspecialchars($cargo['nome'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($cargo['descricao'] ?? '', ENT_QUOTES); ?>', <?php echo $cargo['ativo'] ? 1 : 0; ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <form method="POST" style="display:inline-block" onsubmit="return confirm('Confirma excluir este cargo?');">
                                                    <input type="hidden" name="action" value="excluir">
                                                    <input type="hidden" name="id" value="<?php echo $cargo['id']; ?>">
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
                            Nenhum cargo cadastrado ainda.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <?php if($tabela_cargos_existe): ?>
    <div id="modalEditarCargo" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Cargo</h2>
                <span class="close" onclick="fecharModalCargo()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_cargo_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nome do Cargo</label>
                        <input type="text" name="nome" id="edit_cargo_nome" required>
                    </div>
                    <div class="form-group">
                        <label>Ativo</label>
                        <label>
                            <input type="checkbox" name="ativo" id="edit_cargo_ativo">
                            Ativo
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <textarea name="descricao" id="edit_cargo_descricao" rows="3"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalCargo()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function editarCargo(id, nome, descricao, ativo) {
            document.getElementById('edit_cargo_id').value = id;
            document.getElementById('edit_cargo_nome').value = nome;
            document.getElementById('edit_cargo_descricao').value = descricao;
            document.getElementById('edit_cargo_ativo').checked = ativo == 1;
            document.getElementById('modalEditarCargo').style.display = 'block';
        }
        
        function fecharModalCargo() {
            document.getElementById('modalEditarCargo').style.display = 'none';
        }
        
        window.onclick = function(event) {
            var modal = document.getElementById('modalEditarCargo');
            if(modal && event.target === modal) {
                modal.style.display = 'none';
            }
        };
    </script>
    <?php endif; ?>
