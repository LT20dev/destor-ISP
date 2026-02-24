<?php
require_once '../config/database.php';
require_once '../config/whatsapp.php';
require_once '../config/email.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$whatsapp = new WhatsApp($db);
$email = new Email($db);

// Processar ações
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'cadastrar') {
        $nome = sanitizar($_POST['nome']);
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf']);
        $email_tecnico = sanitizar($_POST['email']);
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
        $especialidade = sanitizar($_POST['especialidade']);
        $status = sanitizar($_POST['status']);
        
        try {
            $db->beginTransaction();
            
            // Gerar senha aleatória
            $senha = gerarSenha(8);
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            
            // Cadastrar usuário
            $stmt = $db->prepare("
                INSERT INTO usuarios (tipo, nome, email, senha, cpf, telefone, status) 
                VALUES ('tecnico', :nome, :email, :senha, :cpf, :telefone, :status_usuario)
            ");
            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':email', $email_tecnico);
            $stmt->bindParam(':senha', $senha_hash);
            $stmt->bindParam(':cpf', $cpf);
            $stmt->bindParam(':telefone', $telefone);
            $stmt->bindValue(':status_usuario', 'ativo');
            $stmt->execute();
            $usuario_id = $db->lastInsertId();
            
            // Cadastrar técnico
            $stmt = $db->prepare("
                INSERT INTO tecnicos (usuario_id, nome, cpf, email, telefone, especialidade, status) 
                VALUES (:usuario_id, :nome, :cpf, :email, :telefone, :especialidade, :status)
            ");
            $stmt->bindParam(':usuario_id', $usuario_id);
            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':cpf', $cpf);
            $stmt->bindParam(':email', $email_tecnico);
            $stmt->bindParam(':telefone', $telefone);
            $stmt->bindParam(':especialidade', $especialidade);
            $stmt->bindParam(':status', $status);
            $stmt->execute();
            
            $db->commit();
            
            $_SESSION['success'] = "Técnico cadastrado com sucesso! Senha temporária: $senha";
            header("Location: tecnicos.php");
            exit();
            
        } catch(PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = "Erro ao cadastrar: " . $e->getMessage();
            error_log("Erro ao cadastrar técnico: " . $e->getMessage());
        }
    }
}

// Obter técnicos com estatísticas
$stmt = $db->query("
    SELECT t.*, u.email as usuario_email,
           (SELECT COUNT(*) FROM ordens_servico os WHERE os.tecnico_id = t.id AND os.status IN ('aberta', 'agendada', 'executando')) as os_abertas,
           (SELECT COUNT(*) FROM ordens_servico os WHERE os.tecnico_id = t.id AND os.status = 'concluida' AND os.data_execucao >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) as os_concluidas_30d,
           (SELECT COUNT(*) FROM uso_materiais um 
            JOIN ordens_servico os ON um.ordem_servico_id = os.id 
            WHERE os.tecnico_id = t.id AND um.data_uso >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) as materiais_usados_30d
    FROM tecnicos t
    JOIN usuarios u ON t.usuario_id = u.id
    ORDER BY t.nome ASC
");
$tecnicos = $stmt->fetchAll();

// Obter estatísticas gerais
$stmt = $db->query("
    SELECT 
        COUNT(*) as total_tecnicos,
        SUM(CASE WHEN status = 'ativo' THEN 1 ELSE 0 END) as tecnicos_ativos,
        SUM(CASE WHEN status = 'inativo' THEN 1 ELSE 0 END) as tecnicos_inativos,
        SUM(CASE WHEN status = 'ferias' THEN 1 ELSE 0 END) as tecnicos_ferias
    FROM tecnicos
");
$stats_gerais = $stmt->fetch();

// Obter OS por status
$stmt = $db->query("
    SELECT 
        t.nome,
        SUM(CASE WHEN os.status = 'aberta' THEN 1 ELSE 0 END) as abertas,
        SUM(CASE WHEN os.status = 'agendada' THEN 1 ELSE 0 END) as agendadas,
        SUM(CASE WHEN os.status = 'executando' THEN 1 ELSE 0 END) as executando,
        SUM(CASE WHEN os.status = 'concluida' THEN 1 ELSE 0 END) as concluidas
    FROM tecnicos t
    LEFT JOIN ordens_servico os ON t.id = os.tecnico_id AND os.data_agendamento >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY t.id, t.nome
    ORDER BY t.nome ASC
");
$stats_os = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Técnicos | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Gerenciamento de Técnicos</h1>
            <button class="btn btn-primary" onclick="openModal('modalCadastro')">
                <i class="fas fa-plus"></i> Novo Técnico
            </button>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <!-- Estatísticas Gerais -->
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-icon technicians"></div>
                <div class="stat-info">
                    <h3><?php echo $stats_gerais['total_tecnicos']; ?></h3>
                    <p>Total de Técnicos</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon online"></div>
                <div class="stat-info">
                    <h3><?php echo $stats_gerais['tecnicos_ativos']; ?></h3>
                    <p>Ativos</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon offline"></div>
                <div class="stat-info">
                    <h3><?php echo $stats_gerais['tecnicos_ferias']; ?></h3>
                    <p>Em Férias</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon alert"></div>
                <div class="stat-info">
                    <h3><?php echo $stats_gerais['tecnicos_inativos']; ?></h3>
                    <p>Inativos</p>
                </div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="filters">
            <input type="text" id="search" placeholder="Buscar por nome, CPF ou especialidade..." onkeyup="filterTable()">
            <select id="statusFilter" onchange="filterTable()">
                <option value="">Todos os Status</option>
                <option value="ativo">Ativos</option>
                <option value="inativo">Inativos</option>
                <option value="ferias">Em Férias</option>
            </select>
            <select id="especialidadeFilter" onchange="filterTable()">
                <option value="">Todas as Especialidades</option>
                <option value="fibra">Fibra Óptica</option>
                <option value="radio">Rádio</option>
                <option value="suporte">Suporte</option>
                <option value="instalacao">Instalação</option>
                <option value="manutencao">Manutenção</option>
            </select>
        </div>
        
        <!-- Tabela de Técnicos -->
        <div class="table-responsive">
            <table class="table" id="tecnicosTable">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Especialidade</th>
                        <th>Telefone</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>OS Abertas</th>
                        <th>OS 30d</th>
                        <th>Materiais 30d</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($tecnicos as $tecnico): ?>
                    <tr>
                        <td><?php echo $tecnico['id']; ?></td>
                        <td><?php echo htmlspecialchars($tecnico['nome']); ?></td>
                        <td><?php echo formatarCPF($tecnico['cpf']); ?></td>
                        <td><?php echo htmlspecialchars(ucfirst($tecnico['especialidade'])); ?></td>
                        <td><?php echo formatarTelefone($tecnico['telefone']); ?></td>
                        <td><?php echo htmlspecialchars($tecnico['usuario_email']); ?></td>
                        <td>
                            <span class="status-badge status-<?php echo $tecnico['status']; ?>">
                                <?php echo ucfirst($tecnico['status']); ?>
                            </span>
                        </td>
                        <td>
                            <?php if($tecnico['os_abertas'] > 0): ?>
                                <span class="badge badge-warning"><?php echo $tecnico['os_abertas']; ?></span>
                            <?php else: ?>
                                <span class="badge badge-success">0</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $tecnico['os_concluidas_30d']; ?></td>
                        <td><?php echo $tecnico['materiais_usados_30d']; ?></td>
                        <td>
                            <div class="btn-group">
                                <button class="btn btn-sm btn-info" title="Ver OS" onclick="verOS(<?php echo $tecnico['id']; ?>)">
                                    <i class="fas fa-tasks"></i>
                                </button>
                                <button class="btn btn-sm btn-secondary" title="Materiais" onclick="verMateriais(<?php echo $tecnico['id']; ?>)">
                                    <i class="fas fa-box"></i>
                                </button>
                                <button class="btn btn-sm btn-success" title="WhatsApp" onclick="enviarWhatsApp('<?php echo $tecnico['telefone']; ?>')">
                                    <i class="fab fa-whatsapp"></i>
                                </button>
                                <button class="btn btn-sm btn-primary" title="Email" onclick="enviarEmail('<?php echo $tecnico['usuario_email']; ?>')">
                                    <i class="fas fa-envelope"></i>
                                </button>
                                <button class="btn btn-sm btn-warning" title="Editar" onclick="editTecnico(<?php echo $tecnico['id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-danger" title="Excluir" onclick="deleteTecnico(<?php echo $tecnico['id']; ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Gráfico de Desempenho -->
        <div class="card" style="margin-top: 2rem;">
            <div class="card-header">
                <h3>Desempenho dos Técnicos (Últimos 30 dias)</h3>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="desempenhoChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal de Cadastro -->
    <div id="modalCadastro" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Cadastrar Novo Técnico</h2>
                <span class="close" onclick="closeModal('modalCadastro')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="cadastrar">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nome Completo *</label>
                        <input type="text" name="nome" required>
                    </div>
                    <div class="form-group">
                        <label>CPF *</label>
                        <input type="text" name="cpf" class="cpf-mask" maxlength="14" required>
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
                        <label>Especialidade *</label>
                        <select name="especialidade" required>
                            <option value="">Selecione</option>
                            <option value="fibra">Fibra Óptica</option>
                            <option value="radio">Rádio</option>
                            <option value="suporte">Suporte Técnico</option>
                            <option value="instalacao">Instalação</option>
                            <option value="manutencao">Manutenção</option>
                            <option value="geral">Geral</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status *</label>
                        <select name="status" required>
                            <option value="ativo">Ativo</option>
                            <option value="inativo">Inativo</option>
                            <option value="ferias">Férias</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalCadastro')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Cadastrar Técnico</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Editar Técnico -->
    <div id="modalEditar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Editar Técnico</h2>
                <span class="close" onclick="closeModal('modalEditar')">&times;</span>
            </div>
            <form method="POST" action="actions/editar_tecnico.php" id="editForm">
                <input type="hidden" name="id" id="edit_tecnico_id">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nome Completo *</label>
                        <input type="text" name="nome" id="edit_nome" required>
                    </div>
                    <div class="form-group">
                        <label>CPF *</label>
                        <input type="text" name="cpf" id="edit_cpf" class="cpf-mask" maxlength="14" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" id="edit_email" required>
                    </div>
                    <div class="form-group">
                        <label>Telefone *</label>
                        <input type="text" name="telefone" id="edit_telefone" class="phone-mask" maxlength="15" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Especialidade *</label>
                        <select name="especialidade" id="edit_especialidade" required>
                            <option value="">Selecione</option>
                            <option value="fibra">Fibra Óptica</option>
                            <option value="radio">Rádio</option>
                            <option value="suporte">Suporte Técnico</option>
                            <option value="instalacao">Instalação</option>
                            <option value="manutencao">Manutenção</option>
                            <option value="geral">Geral</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status *</label>
                        <select name="status" id="edit_status" required>
                            <option value="ativo">Ativo</option>
                            <option value="inativo">Inativo</option>
                            <option value="ferias">Férias</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalEditar')">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Atualizar Técnico</button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/masks.js"></script>
    <script src="../assets/js/tecnicos.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        function verOS(tecnicoId) {
            window.location.href = 'ordens_servico.php?tecnico=' + tecnicoId;
        }
        
        function verMateriais(tecnicoId) {
            window.location.href = 'estoque.php?tecnico=' + tecnicoId;
        }
        
        function enviarWhatsApp(telefone) {
            const mensagem = prompt('Digite a mensagem para o técnico:');
            if(mensagem) {
                window.location.href = 'actions/enviar_whatsapp.php?telefone=' + telefone + '&mensagem=' + encodeURIComponent(mensagem) + '&tipo=tecnico';
            }
        }
        
        function enviarEmail(email) {
            const assunto = prompt('Assunto:');
            const mensagem = prompt('Mensagem:');
            if(assunto && mensagem) {
                window.location.href = 'actions/enviar_email.php?email=' + email + '&assunto=' + encodeURIComponent(assunto) + '&mensagem=' + encodeURIComponent(mensagem) + '&tipo=tecnico';
            }
        }
        
        function editTecnico(id) {
            // Buscar dados do técnico via AJAX
            fetch('actions/get_tecnico.php?id=' + id)
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        const t = data.tecnico;
                        document.getElementById('edit_tecnico_id').value = t.id;
                        document.getElementById('edit_nome').value = t.nome;
                        document.getElementById('edit_cpf').value = formatarCPF(t.cpf);
                        document.getElementById('edit_email').value = t.email;
                        document.getElementById('edit_telefone').value = formatarTelefone(t.telefone);
                        document.getElementById('edit_especialidade').value = t.especialidade;
                        document.getElementById('edit_status').value = t.status;
                        openModal('modalEditar');
                    } else {
                        alert('Erro ao carregar dados do técnico');
                    }
                });
        }
        
        function deleteTecnico(id) {
            if(confirm('Tem certeza que deseja excluir este técnico? Todas as ordens de serviço associadas serão mantidas, mas sem atribuição.')) {
                window.location.href = 'actions/delete_tecnico.php?id=' + id;
            }
        }
        
        function filterTable() {
            const searchInput = document.getElementById('search').value.toLowerCase();
            const statusFilter = document.getElementById('statusFilter').value;
            const especialidadeFilter = document.getElementById('especialidadeFilter').value;
            const table = document.getElementById('tecnicosTable');
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            for(let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const cells = row.getElementsByTagName('td');
                const nome = cells[1].textContent.toLowerCase();
                const cpf = cells[2].textContent.toLowerCase().replace(/\D/g, '');
                const especialidade = cells[3].textContent.toLowerCase();
                const statusCell = row.querySelector('.status-badge');
                const status = statusCell ? statusCell.textContent.toLowerCase() : '';
                
                let show = true;
                
                // Filtro de busca
                if(searchInput && !(nome.includes(searchInput) || cpf.includes(searchInput.replace(/\D/g, '')) || especialidade.includes(searchInput))) {
                    show = false;
                }
                
                // Filtro de status
                if(statusFilter && statusFilter !== status) {
                    show = false;
                }
                
                // Filtro de especialidade
                if(especialidadeFilter && !especialidade.includes(especialidadeFilter)) {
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
        
        // Gráfico de desempenho
        <?php if(count($stats_os) > 0): ?>
        const ctx = document.getElementById('desempenhoChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
             {
                labels: <?php echo json_encode(array_column($stats_os, 'nome')); ?>,
                datasets: [
                    {
                        label: 'Abertas',
                         <?php echo json_encode(array_column($stats_os, 'abertas')); ?>,
                        backgroundColor: 'rgba(248, 113, 113, 0.7)'
                    },
                    {
                        label: 'Agendadas',
                         <?php echo json_encode(array_column($stats_os, 'agendadas')); ?>,
                        backgroundColor: 'rgba(245, 158, 11, 0.7)'
                    },
                    {
                        label: 'Executando',
                         <?php echo json_encode(array_column($stats_os, 'executando')); ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.7)'
                    },
                    {
                        label: 'Concluídas',
                         <?php echo json_encode(array_column($stats_os, 'concluidas')); ?>,
                        backgroundColor: 'rgba(16, 185, 129, 0.7)'
                    }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    x: {
                        stacked: true,
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>