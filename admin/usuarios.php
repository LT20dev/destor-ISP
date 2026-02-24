<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$tabela_usuarios_existe = false;

try {
    $stmt = $db->query("SHOW TABLES LIKE 'usuarios'");
    $tabela_usuarios_existe = $stmt && $stmt->rowCount() > 0;
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao verificar tabela de usuários: ' . $e->getMessage();
}

$tem_cargos = false;
$tem_setores = false;
$cargos = [];
$setores = [];

if($tabela_usuarios_existe) {
    try {
        $stmt = $db->query("SHOW TABLES LIKE 'cargos'");
        $tem_cargos = $stmt && $stmt->rowCount() > 0;
    } catch(PDOException $e) {}
    
    try {
        $stmt = $db->query("SHOW TABLES LIKE 'setores'");
        $tem_setores = $stmt && $stmt->rowCount() > 0;
    } catch(PDOException $e) {}
}

$usuarios_tem_cargo = false;
$usuarios_tem_setor = false;

if($tabela_usuarios_existe) {
    try {
        $stmt = $db->query("SHOW COLUMNS FROM usuarios LIKE 'cargo_id'");
        $usuarios_tem_cargo = $stmt && $stmt->rowCount() > 0;
    } catch(PDOException $e) {}
    
    try {
        $stmt = $db->query("SHOW COLUMNS FROM usuarios LIKE 'setor_id'");
        $usuarios_tem_setor = $stmt && $stmt->rowCount() > 0;
    } catch(PDOException $e) {}
}

if($tem_cargos && $usuarios_tem_cargo) {
    try {
        $stmt = $db->query("SELECT id, nome FROM cargos WHERE ativo = 1 ORDER BY nome ASC");
        $cargos = $stmt->fetchAll();
    } catch(PDOException $e) {}
}

if($tem_setores && $usuarios_tem_setor) {
    try {
        $stmt = $db->query("SELECT id, nome FROM setores WHERE ativo = 1 ORDER BY nome ASC");
        $setores = $stmt->fetchAll();
    } catch(PDOException $e) {}
}

if($tabela_usuarios_existe && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'criar') {
        $tipo = $_POST['tipo'] ?? 'admin';
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';
        $status = $_POST['status'] ?? 'ativo';
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf'] ?? '');
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone'] ?? '');
        $cargo_id = ($usuarios_tem_cargo && isset($_POST['cargo_id']) && $_POST['cargo_id'] !== '') ? (int)$_POST['cargo_id'] : null;
        $setor_id = ($usuarios_tem_setor && isset($_POST['setor_id']) && $_POST['setor_id'] !== '') ? (int)$_POST['setor_id'] : null;
        
        if($nome === '' || $email === '' || $senha === '') {
            $_SESSION['error'] = 'Nome, e-mail e senha são obrigatórios.';
        } else {
            try {
                $hash = password_hash($senha, PASSWORD_BCRYPT);
                
                $sql = "INSERT INTO usuarios (tipo, nome, email, senha, cpf, telefone, status";
                $campos_extra = "";
                $params_extra = [];
                
                if($usuarios_tem_cargo) {
                    $sql .= ", cargo_id";
                    $campos_extra .= ", :cargo_id";
                    $params_extra[':cargo_id'] = $cargo_id;
                }
                if($usuarios_tem_setor) {
                    $sql .= ", setor_id";
                    $campos_extra .= ", :setor_id";
                    $params_extra[':setor_id'] = $setor_id;
                }
                
                $sql .= ") VALUES (:tipo, :nome, :email, :senha, :cpf, :telefone, :status{$campos_extra})";
                
                $stmt = $db->prepare($sql);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':senha', $hash);
                $stmt->bindParam(':cpf', $cpf);
                $stmt->bindParam(':telefone', $telefone);
                $stmt->bindParam(':status', $status);
                
                foreach($params_extra as $k => $v) {
                    if($v === null) {
                        $stmt->bindValue($k, null, PDO::PARAM_NULL);
                    } else {
                        $stmt->bindValue($k, $v, PDO::PARAM_INT);
                    }
                }
                
                $stmt->execute();
                $_SESSION['success'] = 'Usuário criado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao criar usuário: ' . $e->getMessage();
            }
        }
        
        header('Location: usuarios.php');
        exit();
    }
    
    if($action === 'editar') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $tipo = $_POST['tipo'] ?? 'admin';
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $status = $_POST['status'] ?? 'ativo';
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf'] ?? '');
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone'] ?? '');
        $cargo_id = ($usuarios_tem_cargo && isset($_POST['cargo_id']) && $_POST['cargo_id'] !== '') ? (int)$_POST['cargo_id'] : null;
        $setor_id = ($usuarios_tem_setor && isset($_POST['setor_id']) && $_POST['setor_id'] !== '') ? (int)$_POST['setor_id'] : null;
        
        if($id <= 0 || $nome === '' || $email === '') {
            $_SESSION['error'] = 'Dados inválidos para edição.';
        } else {
            try {
                $sql = "UPDATE usuarios SET tipo = :tipo, nome = :nome, email = :email, status = :status, cpf = :cpf, telefone = :telefone";
                $params_extra = [];
                
                if($usuarios_tem_cargo) {
                    $sql .= ", cargo_id = :cargo_id";
                    $params_extra[':cargo_id'] = $cargo_id;
                }
                if($usuarios_tem_setor) {
                    $sql .= ", setor_id = :setor_id";
                    $params_extra[':setor_id'] = $setor_id;
                }
                
                $sql .= " WHERE id = :id";
                
                $stmt = $db->prepare($sql);
                $stmt->bindParam(':tipo', $tipo);
                $stmt->bindParam(':nome', $nome);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':cpf', $cpf);
                $stmt->bindParam(':telefone', $telefone);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                
                foreach($params_extra as $k => $v) {
                    if($v === null) {
                        $stmt->bindValue($k, null, PDO::PARAM_NULL);
                    } else {
                        $stmt->bindValue($k, $v, PDO::PARAM_INT);
                    }
                }
                
                $stmt->execute();
                $_SESSION['success'] = 'Usuário atualizado com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao atualizar usuário: ' . $e->getMessage();
            }
        }
        
        header('Location: usuarios.php');
        exit();
    }
    
    if($action === 'reset_senha') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $nova_senha = $_POST['nova_senha'] ?? '';
        
        if($id <= 0 || $nova_senha === '') {
            $_SESSION['error'] = 'Informe uma nova senha válida.';
        } else {
            try {
                $hash = password_hash($nova_senha, PASSWORD_BCRYPT);
                $stmt = $db->prepare("UPDATE usuarios SET senha = :senha WHERE id = :id");
                $stmt->bindParam(':senha', $hash);
                $stmt->bindParam(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                $_SESSION['success'] = 'Senha redefinida com sucesso.';
            } catch(PDOException $e) {
                $_SESSION['error'] = 'Erro ao redefinir senha: ' . $e->getMessage();
            }
        }
        
        header('Location: usuarios.php');
        exit();
    }
}

$usuarios = [];

if($tabela_usuarios_existe) {
    try {
        $sql = "SELECT u.*";
        if($usuarios_tem_cargo) {
            $sql .= ", c.nome as cargo_nome";
        }
        if($usuarios_tem_setor) {
            $sql .= ", s.nome as setor_nome";
        }
        $sql .= " FROM usuarios u";
        if($usuarios_tem_cargo) {
            $sql .= " LEFT JOIN cargos c ON u.cargo_id = c.id";
        }
        if($usuarios_tem_setor) {
            $sql .= " LEFT JOIN setores s ON u.setor_id = s.id";
        }
        $sql .= " ORDER BY u.nome ASC";
        
        $stmt = $db->query($sql);
        $usuarios = $stmt->fetchAll();
    } catch(PDOException $e) {
        $_SESSION['error'] = 'Erro ao listar usuários: ' . $e->getMessage();
    }
}

$ddl_usuarios_extras = "";
if($tabela_usuarios_existe && (!$usuarios_tem_cargo || !$usuarios_tem_setor)) {
    $ddl_usuarios_extras = "ALTER TABLE `usuarios`\n";
    $parts = [];
    if(!$usuarios_tem_cargo) {
        $parts[] = "  ADD COLUMN `cargo_id` int NULL AFTER `status`";
    }
    if(!$usuarios_tem_setor) {
        $parts[] = "  ADD COLUMN `setor_id` int NULL AFTER `cargo_id`";
    }
    $ddl_usuarios_extras .= implode(",\n", $parts) . ";\n";
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuários | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-user-shield"></i> Usuários</h1>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <?php if(!$tabela_usuarios_existe): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Configuração Necessária</h3>
                </div>
                <div class="card-body">
                    <p>A tabela <strong>usuarios</strong> não foi encontrada no banco de dados.</p>
                    <p>Crie a tabela conforme o script do projeto para utilizar esta área.</p>
                </div>
            </div>
        <?php else: ?>
            <?php if($ddl_usuarios_extras): ?>
                <div class="card">
                    <div class="card-header">
                        <h3>Ajuste Opcional da Tabela de Usuários</h3>
                    </div>
                    <div class="card-body">
                        <p>Para vincular usuários a cargos e setores, você pode adicionar as colunas abaixo:</p>
                        <pre style="white-space: pre-wrap; font-size: 0.8rem; background: #0f172a; color: #e5e7eb; padding: 1rem; border-radius: 0.5rem; overflow-x: auto;"><?php echo htmlspecialchars($ddl_usuarios_extras); ?></pre>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header">
                    <h3>Novo Usuário</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="criar">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Tipo</label>
                                <select name="tipo" required>
                                    <option value="admin">Administrador</option>
                                    <option value="tecnico">Técnico</option>
                                    <option value="cliente">Cliente</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Status</label>
                                <select name="status" required>
                                    <option value="ativo">Ativo</option>
                                    <option value="inativo">Inativo</option>
                                    <option value="bloqueado">Bloqueado</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nome</label>
                                <input type="text" name="nome" required>
                            </div>
                            <div class="form-group">
                                <label>E-mail</label>
                                <input type="email" name="email" required>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>CPF</label>
                                <input type="text" name="cpf" placeholder="Apenas números">
                            </div>
                            <div class="form-group">
                                <label>Telefone</label>
                                <input type="text" name="telefone" placeholder="Apenas números">
                            </div>
                        </div>
                        
                        <?php if($tem_cargos && $usuarios_tem_cargo): ?>
                        <div class="form-group">
                            <label>Cargo</label>
                            <select name="cargo_id">
                                <option value="">Selecione...</option>
                                <?php foreach($cargos as $cargo): ?>
                                    <option value="<?php echo $cargo['id']; ?>"><?php echo htmlspecialchars($cargo['nome']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <?php if($tem_setores && $usuarios_tem_setor): ?>
                        <div class="form-group">
                            <label>Setor</label>
                            <select name="setor_id">
                                <option value="">Selecione...</option>
                                <?php foreach($setores as $setor): ?>
                                    <option value="<?php echo $setor['id']; ?>"><?php echo htmlspecialchars($setor['nome']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label>Senha Inicial</label>
                            <input type="password" name="senha" required>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Usuário
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h3>Usuários Cadastrados</h3>
                </div>
                <div class="card-body">
                    <?php if(count($usuarios) > 0): ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>E-mail</th>
                                        <th>Tipo</th>
                                        <th>Status</th>
                                        <th>CPF</th>
                                        <th>Telefone</th>
                                        <?php if($usuarios_tem_cargo): ?><th>Cargo</th><?php endif; ?>
                                        <?php if($usuarios_tem_setor): ?><th>Setor</th><?php endif; ?>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($usuarios as $u): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($u['nome']); ?></td>
                                            <td><?php echo htmlspecialchars($u['email']); ?></td>
                                            <td><?php echo ucfirst($u['tipo']); ?></td>
                                            <td>
                                                <span class="status-badge <?php echo $u['status'] === 'ativo' ? 'status-aberta' : ($u['status'] === 'bloqueado' ? 'status-cancelada' : 'status-agendada'); ?>">
                                                    <?php echo ucfirst($u['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $u['cpf'] ? htmlspecialchars($u['cpf']) : '—'; ?></td>
                                            <td><?php echo $u['telefone'] ? htmlspecialchars($u['telefone']) : '—'; ?></td>
                                            <?php if($usuarios_tem_cargo): ?>
                                                <td><?php echo isset($u['cargo_nome']) && $u['cargo_nome'] ? htmlspecialchars($u['cargo_nome']) : '—'; ?></td>
                                            <?php endif; ?>
                                            <?php if($usuarios_tem_setor): ?>
                                                <td><?php echo isset($u['setor_nome']) && $u['setor_nome'] ? htmlspecialchars($u['setor_nome']) : '—'; ?></td>
                                            <?php endif; ?>
                                            <td>
                                                <button type="button" class="btn btn-secondary btn-sm" onclick="editarUsuario(
                                                    <?php echo $u['id']; ?>,
                                                    '<?php echo htmlspecialchars($u['tipo'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($u['nome'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($u['email'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($u['status'], ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($u['cpf'] ?? '', ENT_QUOTES); ?>',
                                                    '<?php echo htmlspecialchars($u['telefone'] ?? '', ENT_QUOTES); ?>',
                                                    <?php echo $usuarios_tem_cargo ? (int)($u['cargo_id'] ?? 0) : 0; ?>,
                                                    <?php echo $usuarios_tem_setor ? (int)($u['setor_id'] ?? 0) : 0; ?>
                                                )">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-warning btn-sm" onclick="resetSenha(<?php echo $u['id']; ?>)">
                                                    <i class="fas fa-key"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            Nenhum usuário cadastrado ainda.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include '../includes/footer.php'; ?>
    
    <?php if($tabela_usuarios_existe): ?>
    <div id="modalEditarUsuario" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Usuário</h2>
                <span class="close" onclick="fecharModalUsuario()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_usuario_id">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo" id="edit_usuario_tipo" required>
                            <option value="admin">Administrador</option>
                            <option value="tecnico">Técnico</option>
                            <option value="cliente">Cliente</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="edit_usuario_status" required>
                            <option value="ativo">Ativo</option>
                            <option value="inativo">Inativo</option>
                            <option value="bloqueado">Bloqueado</option>
                        </select>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nome</label>
                        <input type="text" name="nome" id="edit_usuario_nome" required>
                    </div>
                    <div class="form-group">
                        <label>E-mail</label>
                        <input type="email" name="email" id="edit_usuario_email" required>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>CPF</label>
                        <input type="text" name="cpf" id="edit_usuario_cpf">
                    </div>
                    <div class="form-group">
                        <label>Telefone</label>
                        <input type="text" name="telefone" id="edit_usuario_telefone">
                    </div>
                </div>
                
                <?php if($tem_cargos && $usuarios_tem_cargo): ?>
                <div class="form-group">
                    <label>Cargo</label>
                    <select name="cargo_id" id="edit_usuario_cargo_id">
                        <option value="">Selecione...</option>
                        <?php foreach($cargos as $cargo): ?>
                            <option value="<?php echo $cargo['id']; ?>"><?php echo htmlspecialchars($cargo['nome']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <?php if($tem_setores && $usuarios_tem_setor): ?>
                <div class="form-group">
                    <label>Setor</label>
                    <select name="setor_id" id="edit_usuario_setor_id">
                        <option value="">Selecione...</option>
                        <?php foreach($setores as $setor): ?>
                            <option value="<?php echo $setor['id']; ?>"><?php echo htmlspecialchars($setor['nome']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalUsuario()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="modalResetSenha" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Redefinir Senha</h2>
                <span class="close" onclick="fecharModalReset()">&times;</span>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="reset_senha">
                <input type="hidden" name="id" id="reset_usuario_id">
                <div class="form-group">
                    <label>Nova Senha</label>
                    <input type="password" name="nova_senha" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="fecharModalReset()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Redefinir</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function editarUsuario(id, tipo, nome, email, status, cpf, telefone, cargoId, setorId) {
            document.getElementById('edit_usuario_id').value = id;
            document.getElementById('edit_usuario_tipo').value = tipo;
            document.getElementById('edit_usuario_nome').value = nome;
            document.getElementById('edit_usuario_email').value = email;
            document.getElementById('edit_usuario_status').value = status;
            document.getElementById('edit_usuario_cpf').value = cpf;
            document.getElementById('edit_usuario_telefone').value = telefone;
            if(document.getElementById('edit_usuario_cargo_id')) {
                document.getElementById('edit_usuario_cargo_id').value = cargoId ? cargoId : '';
            }
            if(document.getElementById('edit_usuario_setor_id')) {
                document.getElementById('edit_usuario_setor_id').value = setorId ? setorId : '';
            }
            document.getElementById('modalEditarUsuario').style.display = 'block';
        }
        
        function fecharModalUsuario() {
            document.getElementById('modalEditarUsuario').style.display = 'none';
        }
        
        function resetSenha(id) {
            document.getElementById('reset_usuario_id').value = id;
            document.getElementById('modalResetSenha').style.display = 'block';
        }
        
        function fecharModalReset() {
            document.getElementById('modalResetSenha').style.display = 'none';
        }
        
        window.onclick = function(event) {
            var modalUsuario = document.getElementById('modalEditarUsuario');
            var modalReset = document.getElementById('modalResetSenha');
            if(modalUsuario && event.target === modalUsuario) {
                modalUsuario.style.display = 'none';
            }
            if(modalReset && event.target === modalReset) {
                modalReset.style.display = 'none';
            }
        };
    </script>
    <?php endif; ?>
