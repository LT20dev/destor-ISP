<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_modelos_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'modelos_contrato'");
    $tabela_modelos_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de modelos: ' . $e->getMessage();
}

if($tabela_modelos_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $nome = trim($_POST['nome'] ?? '');
        $tipo = $_POST['tipo'] ?? 'internet_residencial';
        $versao = trim($_POST['versao'] ?? '1.0');
        $conteudo = $_POST['conteudo'] ?? '';
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($nome === '' || $conteudo === '') {
            $_SESSION['error'] = 'Preencha nome e conteúdo do modelo.';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO modelos_contrato (nome, tipo, versao, conteudo, ativo, criado_em, atualizado_em)
                    VALUES (:nome, :tipo, :versao, :conteudo, :ativo, NOW(), NOW())
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':versao', $versao);
                $stmt->bindParam(':conteudo', $conteudo);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Modelo cadastrado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao cadastrar modelo: ' . $e->getMessage();
            }
        }
        
        header('Location: modelos_contrato.php');
        exit();
    }
    
    if($action === 'editar') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $nome = trim($_POST['nome'] ?? '');
        $tipo = $_POST['tipo'] ?? 'internet_residencial';
        $versao = trim($_POST['versao'] ?? '1.0');
        $conteudo = $_POST['conteudo'] ?? '';
        $ativo = isset($_POST['ativo']) ? 1 : 0;
        
        if($id <= 0 || $nome === '' || $conteudo === '') {
            $_SESSION['error'] = 'Dados inválidos para edição.';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE modelos_contrato
                    SET nome = :nome,
                        tipo = :tipo,
                        versao = :versao,
                        conteudo = :conteudo,
                        ativo = :ativo,
                        atualizado_em = NOW()
                    WHERE id = :id
                ");
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':versao', $versao);
                $stmt->bindParam(':conteudo', $conteudo);
                $stmt->bindParam(':ativo', $ativo, PDO::PARAM_INT);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Modelo atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar modelo: ' . $e->getMessage();
            }
        }
        
        header('Location: modelos_contrato.php');
        exit();
    }
    
    if($action === 'excluir') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if($id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM modelos_contrato WHERE id = :id");
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                
                $_SESSION['success'] = 'Modelo removido com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao remover modelo: ' . $e->getMessage();
            }
        }
        
        header('Location: modelos_contrato.php');
        exit();
    }
}

$modelos = [];

if($tabela_modelos_existe) {
    try {
        $stmt = $db->query("
            SELECT id, nome, tipo, versao, ativo, criado_em, atualizado_em
            FROM modelos_contrato
            ORDER BY nome ASC, versao DESC
        ");
        $modelos = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar modelos: ' . $e->getMessage();
    }
}

$ddl_modelos = "CREATE TABLE `modelos_contrato` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `tipo` varchar(50) NOT NULL,
  `versao` varchar(20) NOT NULL DEFAULT '1.0',
  `conteudo` longtext NOT NULL,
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
    <title>Modelos de Contrato | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-copy"></i> Modelos de Contrato</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_modelos_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>Para usar o cadastro de modelos de contrato, crie a tabela abaixo no seu banco de dados:</p>
                    <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_modelos); ?></pre>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3>Novo Modelo</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nome do Modelo</label>
                                <input type="text" name="nome" required>
                            </div>
                            <div class="form-group">
                                <label>Tipo</label>
                                <select name="tipo">
                                    <option value="internet_residencial">Internet Residencial</option>
                                    <option value="internet_empresarial">Internet Empresarial</option>
                                    <option value="servicos_adicionais">Serviços Adicionais</option>
                                    <option value="outros">Outros</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Versão</label>
                                <input type="text" name="versao" value="1.0">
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
                            <label>Conteúdo do Contrato</label>
                            <textarea name="conteudo" rows="10" placeholder="Use marcadores como {{NOME_CLIENTE}}, {{CPF_CLIENTE}}, {{ENDERECO_INSTALACAO}}, {{VELOCIDADE_PLANO}}, etc." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Modelo
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Modelos Cadastrados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($modelos) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>Tipo</th>
                                        <th>Versão</th>
                                        <th>Status</th>
                                        <th>Criado em</th>
                                        <th>Atualizado em</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($modelos as $m): ?>
                                        <tr data-modelo-id="<?php echo $m['id']; ?>"
                                            data-nome="<?php echo htmlspecialchars($m['nome'], ENT_QUOTES); ?>"
                                            data-tipo="<?php echo htmlspecialchars($m['tipo'], ENT_QUOTES); ?>"
                                            data-versao="<?php echo htmlspecialchars($m['versao'], ENT_QUOTES); ?>"
                                            data-ativo="<?php echo $m['ativo'] ? '1' : '0'; ?>"
                                            data-conteudo="<?php echo htmlspecialchars($m['conteudo'], ENT_QUOTES); ?>">
                                            <td><?php echo htmlspecialchars($m['nome']); ?></td>
                                            <td><?php echo htmlspecialchars($m['tipo']); ?></td>
                                            <td><?php echo htmlspecialchars($m['versao']); ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $m['ativo'] ? 'status-aberta' : 'status-cancelada'; ?>">
                                                    <?php echo $m['ativo'] ? 'Ativo' : 'Inativo'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $m['criado_em'] ? date('d/m/Y H:i', strtotime($m['criado_em'])) : '-'; ?></td>
                                            <td><?php echo $m['atualizado_em'] ? date('d/m/Y H:i', strtotime($m['atualizado_em'])) : '-'; ?></td>
                                            <td>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="editarModelo(<?php echo $m['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Editar
                                                </button>
                                                <form method="POST" style="display:inline-block" onsubmit="return confirm('Confirma excluir este modelo?');">
                                                    <input type="hidden" name="action" value="excluir">
                                                    <input type="hidden" name="id" value="<?php echo $m['id']; ?>">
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
                            Nenhum modelo cadastrado ainda.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <?php if($tabela_modelos_existe): ?>
    <div id="modalEditarModelo" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Modelo de Contrato</h2>
                <span class="close" onclick="fecharModalEditarModelo()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nome do Modelo</label>
                        <input type="text" name="nome" id="edit_nome" required>
                    </div>
                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo" id="edit_tipo">
                            <option value="internet_residencial">Internet Residencial</option>
                            <option value="internet_empresarial">Internet Empresarial</option>
                            <option value="servicos_adicionais">Serviços Adicionais</option>
                            <option value="outros">Outros</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Versão</label>
                        <input type="text" name="versao" id="edit_versao" required>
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
                    <label>Conteúdo do Contrato</label>
                    <textarea name="conteudo" id="edit_conteudo" rows="10" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalEditarModelo()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function editarModelo(id) {
            // Uso simples: buscar dados atuais na tabela HTML e preencher o modal
            var row = document.querySelector('tr[data-modelo-id="' + id + '"]');
            if(!row) return;
            
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nome').value = row.getAttribute('data-nome');
            document.getElementById('edit_tipo').value = row.getAttribute('data-tipo');
            document.getElementById('edit_versao').value = row.getAttribute('data-versao');
            document.getElementById('edit_ativo').checked = row.getAttribute('data-ativo') === '1';
            document.getElementById('edit_conteudo').value = row.getAttribute('data-conteudo');
            
            document.getElementById('modalEditarModelo').style.display = 'block';
        }
        
        function fecharModalEditarModelo() {
            document.getElementById('modalEditarModelo').style.display = 'none';
        }
        
        window.onclick = function(event) {
            var modal = document.getElementById('modalEditarModelo');
            if(modal && event.target === modal) {
                modal.style.display = 'none';
            }
        };
    </script>
    <?php endif; ?>
