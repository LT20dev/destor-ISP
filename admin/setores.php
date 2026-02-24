<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');
$tabela_setores_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'setores'");
    $tabela_setores_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de setores: ' . $e->getMessage();
}

if($tabela_setores_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $nome = trim($_POST['nome'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($nome === '') {
            $_SESSION['error'] = 'Informe o nome do setor.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO setores (nome, descricao, ativo, criado_em, atualizado_em)
                    VALUES (:nome, :descricao, :ativo, NOW(), NOW())
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':descricao', $descricao);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Setor cadastrado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao cadastrar setor: ' . $e->getMessage();
            }
        }
        
        header('Location: setores.php');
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
                    UPDATE setores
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
                $_SESSION['success'] = 'Setor atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar setor: ' . $e->getMessage();
            }
        }
        
        header('Location: setores.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM setores WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Setor removido com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover setor: ' . $e->getMessage();
            }
        }
        
        header('Location: setores.php');
        exit();
    }
}

$setores = [];

if($tabela_setores_existe) {
    try {
        $stmt = $db->query("SELECT id, nome, descricao, ativo, criado_em, atualizado_em FROM setores ORDER BY nome ASC");
        $setores = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar setores: ' . $e->getMessage();
    }
}

$ddl_setores = "CREATE TABLE `setores` (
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
    <title>Setores | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-layer-group"></i> Setores</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_setores_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o cadastro de setores, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_setores); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3>Novo Setor</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nome do Setor</label>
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
                            <textarea name="descricao" rows="3" placeholder="Exemplo: Suporte, Administrativo, Técnico de Campo."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Setor
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Setores Cadastrados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($setores) > 0): ?>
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
                                    <?php foreach($setores as $setor): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($setor['nome']); ?></td>
                                            <td><?php echo $setor['descricao'] ? nl2br(htmlspecialchars($setor['descricao'])) : '—'; ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $setor['ativo'] ? 'status-aberta' : 'status-cancelada'; ?>">
                                                    <?php echo $setor['ativo'] ? 'Ativo' : 'Inativo'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $setor['criado_em'] ? date('d/m/Y H:i', strtotime($setor['criado_em'])) : '—'; ?></td>
                                            <td><?php echo $setor['atualizado_em'] ? date('d/m/Y H:i', strtotime($setor['atualizado_em'])) : '—'; ?></td>
                                            <td>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="editarSetor(<?php echo $setor['id']; ?>, '<?php echo htmlspecialchars($setor['nome'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($setor['descricao'] ?? '', ENT_QUOTES); ?>', <?php echo $setor['ativo'] ? 1 : 0; ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <form method="POST" style="display:inline-block" onsubmit="return confirm('Confirma excluir este setor?');">
                                                    <input type="hidden" name="action" value="excluir">
                                                    <input type="hidden" name="id" value="<?php echo $setor['id']; ?>">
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
                            Nenhum setor cadastrado ainda.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <?php if($tabela_setores_existe): ?>
    <div id="modalEditarSetor" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Setor</h2>
                <span class="close" onclick="fecharModalSetor()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_setor_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nome do Setor</label>
                        <input type="text" name="nome" id="edit_setor_nome" required>
                    </div>
                    <div class="form-group">
                        <label>Ativo</label>
                        <label>
                            <input type="checkbox" name="ativo" id="edit_setor_ativo">
                            Ativo
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label>Descrição</label>
                    <textarea name="descricao" id="edit_setor_descricao" rows="3"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalSetor()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function editarSetor(id, nome, descricao, ativo) {
            document.getElementById('edit_setor_id').value = id;
            document.getElementById('edit_setor_nome').value = nome;
            document.getElementById('edit_setor_descricao').value = descricao;
            document.getElementById('edit_setor_ativo').checked = ativo == 1;
            document.getElementById('modalEditarSetor').style.display = 'block';
        }
        
        function fecharModalSetor() {
            document.getElementById('modalEditarSetor').style.display = 'none';
        }
        
        window.onclick = function(event) {
            var modal = document.getElementById('modalEditarSetor');
            if(modal && event.target === modal) {
                modal.style.display = 'none';
            }
        };
    </script>
    <?php endif; ?>
