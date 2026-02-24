<?php
require_once '../config/database.php';
require_once '../config/asaas.php';
require_once '../config/efi.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php'; // IMPORTANTE: Incluir functions.php

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$asaas = new Asaas($db);
$efi = new EfiBank($db);

// Processar formulário de cadastro/edição
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'cadastrar') {
        $nome = sanitizar($_POST['nome']);
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf']);
        $email = sanitizar($_POST['email']);
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
        $endereco = sanitizar($_POST['endereco']);
        $numero = sanitizar($_POST['numero']);
        $bairro = sanitizar($_POST['bairro']);
        $cidade = sanitizar($_POST['cidade']);
        $estado = sanitizar($_POST['estado']);
        $cep = preg_replace('/[^0-9]/', '', $_POST['cep']);
        $plano_id = intval($_POST['plano_id']);
        
        try {
            $db->beginTransaction();
            
            // Gerar senha aleatória
            $senha = gerarSenha(8);
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            
            // Cadastrar usuário
            $stmt = $db->prepare("
                INSERT INTO usuarios (tipo, nome, email, senha, cpf, telefone, status) 
                VALUES ('cliente', :nome, :email, :senha, :cpf, :telefone, 'ativo')
            ");
            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':senha', $senha_hash);
            $stmt->bindParam(':cpf', $cpf);
            $stmt->bindParam(':telefone', $telefone);
            $stmt->execute();
            $usuario_id = $db->lastInsertId();
            
            // Cadastrar cliente
            $stmt = $db->prepare("
                INSERT INTO clientes (usuario_id, nome, cpf, email, telefone, endereco, cep, bairro, cidade, estado, status) 
                VALUES (:usuario_id, :nome, :cpf, :email, :telefone, :endereco, :cep, :bairro, :cidade, :estado, 'ativo')
            ");
            $stmt->bindParam(':usuario_id', $usuario_id);
            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':cpf', $cpf);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':telefone', $telefone);
            $stmt->bindParam(':endereco', $endereco);
            $stmt->bindParam(':cep', $cep);
            $stmt->bindParam(':bairro', $bairro);
            $stmt->bindParam(':cidade', $cidade);
            $stmt->bindParam(':estado', $estado);
            $stmt->execute();
            $cliente_id = $db->lastInsertId();
            
            // Vincular plano
            $stmt = $db->prepare("
                INSERT INTO clientes_planos (cliente_id, plano_id, data_contratacao, status) 
                VALUES (:cliente_id, :plano_id, CURDATE(), 'ativo')
            ");
            $stmt->bindParam(':cliente_id', $cliente_id);
            $stmt->bindParam(':plano_id', $plano_id);
            $stmt->execute();
            
            // Criar cliente no Asaas
            $asaas_id = $asaas->criarCliente($nome, $cpf, $email, $telefone, $endereco, $numero, $bairro, $cidade, $estado, $cep);
            
            $db->commit();
            
            $_SESSION['success'] = "Cliente cadastrado com sucesso! Senha temporária: $senha";
            header("Location: clientes.php");
            exit();
            
        } catch(PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = "Erro ao cadastrar: " . $e->getMessage();
            error_log("Erro ao cadastrar cliente: " . $e->getMessage());
        }
    }
}

// Obter clientes
$stmt = $db->query("
    SELECT c.*, p.nome as plano_nome, p.preco, 
           (SELECT COUNT(*) FROM faturas f WHERE f.cliente_id = c.id AND f.status = 'pendente') as faturas_pendentes
    FROM clientes c
    LEFT JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    LEFT JOIN planos p ON cp.plano_id = p.id
    ORDER BY c.data_cadastro DESC
");
$clientes = $stmt->fetchAll();

// Obter planos
$stmt = $db->query("SELECT * FROM planos WHERE status = 'ativo'");
$planos = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Gerenciamento de Clientes</h1>
            <button class="btn btn-primary" onclick="openModal('modalCadastro')">
                <i class="fas fa-plus"></i> Novo Cliente
            </button>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <div class="filters">
            <input type="text" id="search" placeholder="Buscar por nome, CPF ou email..." onkeyup="filterTable()">
            <select id="statusFilter" onchange="filterTable()">
                <option value="">Todos os Status</option>
                <option value="ativo">Ativos</option>
                <option value="inativo">Inativos</option>
                <option value="bloqueado">Bloqueados</option>
                <option value="pendente">Pendentes</option>
            </select>
        </div>
        
        <div class="table-responsive">
            <table class="table" id="clientesTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Email</th>
                        <th>Telefone</th>
                        <th>Plano</th>
                        <th>Status</th>
                        <th>Faturas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($clientes as $cliente): ?>
                    <tr>
                        <td><?php echo $cliente['id']; ?></td>
                        <td><?php echo htmlspecialchars($cliente['nome']); ?></td>
                        <td><?php echo formatarCPF($cliente['cpf']); ?></td>
                        <td><?php echo htmlspecialchars($cliente['email']); ?></td>
                        <td><?php echo formatarTelefone($cliente['telefone']); ?></td>
                        <td><?php echo htmlspecialchars($cliente['plano_nome'] ?? '-'); ?></td>
                        <td>
                            <span class="status-badge status-<?php echo $cliente['status']; ?>">
                                <?php echo ucfirst($cliente['status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if($cliente['faturas_pendentes'] > 0): ?>
                                <span class="badge badge-danger"><?php echo $cliente['faturas_pendentes']; ?></span>
                            <?php else: ?>
                                <span class="badge badge-success">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="btn-group">
                                <button class="btn btn-sm btn-info" title="Visualizar" onclick="viewCliente(<?php echo $cliente['id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="btn btn-sm btn-warning" title="Editar" onclick="editCliente(<?php echo $cliente['id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-danger" title="Excluir" onclick="deleteCliente(<?php echo $cliente['id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <button class="btn btn-sm btn-secondary" title="Bloquear/Desbloquear" onclick="toggleClienteStatus(<?php echo $cliente['id']; ?>, '<?php echo $cliente['status']; ?>')">
                                    <i class="fas fa-lock"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Modal de Cadastro -->
    <div id="modalCadastro" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Cadastrar Novo Cliente</h2>
                <span class="close" onclick="closeModal('modalCadastro')">&times;</span>
            </div>
            <form method="POST" action="" id="cadastroForm">
                <input type="hidden" name="action" value="cadastrar">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nome *</label>
                        <input type="text" name="nome" required>
                    </div>
                    <div class="form-group">
                        <label>CPF *</label>
                        <input type="text" name="cpf" class="cpf-mask" maxlength="14" required onblur="buscarCEP(this.value)">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label>Telefone *</label>
                        <input type="text" name="telefone" class="phone-mask" maxlength="15" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>CEP *</label>
                        <input type="text" name="cep" class="cep-mask" maxlength="9" required onblur="buscarEndereco(this.value)">
                    </div>
                    <div class="form-group">
                        <label>Número *</label>
                        <input type="text" name="numero" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Endereço *</label>
                        <input type="text" name="endereco" required id="endereco">
                    </div>
                    <div class="form-group">
                        <label>Bairro *</label>
                        <input type="text" name="bairro" required id="bairro">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Cidade *</label>
                        <input type="text" name="cidade" required id="cidade">
                    </div>
                    <div class="form-group">
                        <label>Estado *</label>
                        <select name="estado" required id="estado">
                            <option value="">Selecione</option>
                            <?php
                            $estados = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
                            foreach($estados as $estado):
                            ?>
                                <option value="<?php echo $estado; ?>"><?php echo $estado; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Plano *</label>
                    <select name="plano_id" required>
                        <option value="">Selecione um plano</option>
                        <?php foreach($planos as $plano): ?>
                            <option value="<?php echo $plano['id']; ?>">
                                <?php echo htmlspecialchars($plano['nome']); ?> - R$ <?php echo number_format($plano['preco'], 2, ',', '.'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalCadastro')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Cadastrar Cliente</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script src="../assets/js/clientes.js"></script>
    <script>
        // Funções auxiliares para busca de CEP
        function buscarEndereco(cep) {
            cep = cep.replace(/\D/g, '');
            
            if(cep.length === 8) {
                fetch(`https://viacep.com.br/ws/${cep}/json/`)
                    .then(response => response.json())
                    .then(data => {
                        if(!data.erro) {
                            document.getElementById('endereco').value = data.logradouro;
                            document.getElementById('bairro').value = data.bairro;
                            document.getElementById('cidade').value = data.localidade;
                            document.getElementById('estado').value = data.uf;
                        }
                    })
                    .catch(error => {
                        console.error('Erro ao buscar CEP:', error);
                    });
            }
        }
        
        function viewCliente(id) {
            window.location.href = 'cliente_detalhes.php?id=' + id;
        }
        
        function editCliente(id) {
            alert('Funcionalidade de edição em desenvolvimento. ID: ' + id);
        }
        
        function deleteCliente(id) {
            if(confirm('Tem certeza que deseja excluir este cliente? Esta ação não pode ser desfeita.')) {
                window.location.href = 'actions/delete_cliente.php?id=' + id;
            }
        }
        
        function toggleClienteStatus(id, status) {
            const novoStatus = (status === 'ativo') ? 'bloqueado' : 'ativo';
            const acao = (novoStatus === 'bloqueado') ? 'bloquear' : 'desbloquear';
            
            if(confirm(`Deseja ${acao} este cliente?`)) {
                window.location.href = 'actions/toggle_cliente.php?id=' + id;
            }
        }
        
        function filterTable() {
            const searchInput = document.getElementById('search').value.toLowerCase();
            const statusFilter = document.getElementById('statusFilter').value;
            const table = document.getElementById('clientesTable');
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            for(let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const cells = row.getElementsByTagName('td');
                const nome = cells[1].textContent.toLowerCase();
                const cpf = cells[2].textContent.toLowerCase().replace(/\D/g, '');
                const email = cells[3].textContent.toLowerCase();
                const statusCell = row.querySelector('.status-badge');
                const status = statusCell ? statusCell.textContent.toLowerCase() : '';
                
                let show = true;
                
                // Filtro de busca
                if(searchInput && !(nome.includes(searchInput) || cpf.includes(searchInput.replace(/\D/g, '')) || email.includes(searchInput))) {
                    show = false;
                }
                
                // Filtro de status
                if(statusFilter && statusFilter !== status) {
                    show = false;
                }
                
                row.style.display = show ? '' : 'none';
            }
        }
        
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Fechar modal ao clicar fora
        window.onclick = function(event) {
            if(event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>