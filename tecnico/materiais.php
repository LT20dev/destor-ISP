<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('tecnico');

$tecnico_id = $auth->getPerfilId();

// Processar ações
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if($action === 'registrar_saida') {
        $material_id = $_POST['material_id'];
        $quantidade = intval($_POST['quantidade']);
        $os_id = $_POST['os_id'] ?? null;
        $observacoes = $_POST['observacoes'] ?? '';
        
        if($quantidade <= 0) {
            $_SESSION['error'] = 'Quantidade inválida';
            header('Location: materiais.php');
            exit();
        }
        
        try {
            $db->beginTransaction();
            
            // Verificar se há estoque suficiente
            $stmt = $db->prepare("SELECT quantidade FROM materiais WHERE id = :id");
            $stmt->bindParam(':id', $material_id);
            $stmt->execute();
            $material = $stmt->fetch();
            
            if($material['quantidade'] < $quantidade) {
                throw new Exception('Estoque insuficiente para este material');
            }
            
            // Registrar saída no estoque
            $stmt = $db->prepare("
                UPDATE materiais 
                SET quantidade = quantidade - :quantidade 
                WHERE id = :id
            ");
            $stmt->bindParam(':quantidade', $quantidade);
            $stmt->bindParam(':id', $material_id);
            $stmt->execute();
            
            // Registrar uso
            $stmt = $db->prepare("
                INSERT INTO uso_materiais (ordem_servico_id, material_id, quantidade, observacoes) 
                VALUES (:os_id, :material_id, :quantidade, :observacoes)
            ");
            $stmt->bindParam(':os_id', $os_id);
            $stmt->bindParam(':material_id', $material_id);
            $stmt->bindParam(':quantidade', $quantidade);
            $stmt->bindParam(':observacoes', $observacoes);
            $stmt->execute();
            
            $db->commit();
            $_SESSION['success'] = 'Material registrado com sucesso!';
            
        } catch(Exception $e) {
            $db->rollBack();
            $_SESSION['error'] = 'Erro: ' . $e->getMessage();
        }
        
        header('Location: materiais.php');
        exit();
        
    } elseif($action === 'solicitar_material') {
        $material_id = $_POST['material_id'];
        $quantidade = intval($_POST['quantidade']);
        $justificativa = $_POST['justificativa'] ?? '';
        
        if($quantidade <= 0) {
            $_SESSION['error'] = 'Quantidade inválida';
            header('Location: materiais.php');
            exit();
        }
        
        try {
            // Verificar estoque
            $stmt = $db->prepare("SELECT nome, quantidade FROM materiais WHERE id = :id");
            $stmt->bindParam(':id', $material_id);
            $stmt->execute();
            $material = $stmt->fetch();
            
            if($material['quantidade'] >= $quantidade) {
                $_SESSION['error'] = 'Material disponível em estoque. Faça a retirada diretamente.';
            } else {
                // Registrar solicitação (pode ser em uma tabela específica ou como mensagem)
                $mensagem = "Solicitação de material:\n\n" .
                           "Material: {$material['nome']}\n" .
                           "Quantidade: $quantidade\n" .
                           "Justificativa: $justificativa\n" .
                           "Técnico: " . $_SESSION['user_nome'];
                
                $stmt = $db->prepare("
                    INSERT INTO mensagens (remetente_id, destinatario_id, tipo, assunto, mensagem, status) 
                    VALUES (:remetente, NULL, 'sistema', 'Solicitação de Material', :mensagem, 'enviada')
                ");
                $stmt->bindParam(':remetente', $_SESSION['user_id']);
                $stmt->bindParam(':mensagem', $mensagem);
                $stmt->execute();
                
                $_SESSION['success'] = 'Solicitação enviada ao administrador!';
            }
            
        } catch(Exception $e) {
            $_SESSION['error'] = 'Erro: ' . $e->getMessage();
        }
        
        header('Location: materiais.php');
        exit();
    }
}

// Obter materiais disponíveis
$stmt = $db->query("
    SELECT * FROM materiais 
    WHERE status = 'disponivel' AND quantidade > 0 
    ORDER BY tipo, nome
");
$materiais = $stmt->fetchAll();

// Obter materiais usados recentemente pelo técnico
$stmt = $db->prepare("
    SELECT um.*, m.nome as material_nome, m.tipo, m.unidade, os.id as os_id, os.status as os_status,
           c.nome as cliente_nome
    FROM uso_materiais um
    JOIN materiais m ON um.material_id = m.id
    JOIN ordens_servico os ON um.ordem_servico_id = os.id
    JOIN clientes c ON os.cliente_id = c.id
    WHERE os.tecnico_id = :tecnico_id
    ORDER BY um.data_uso DESC
    LIMIT 20
");
$stmt->bindParam(':tecnico_id', $tecnico_id);
$stmt->execute();
$materiais_usados = $stmt->fetchAll();

// Obter OS abertas/agendadas do técnico para seleção
$stmt = $db->prepare("
    SELECT id, tipo, data_agendamento, cliente_id,
           (SELECT nome FROM clientes WHERE id = os.cliente_id) as cliente_nome
    FROM ordens_servico os
    WHERE tecnico_id = :tecnico_id AND status IN ('aberta', 'agendada', 'executando')
    ORDER BY data_agendamento DESC
");
$stmt->bindParam(':tecnico_id', $tecnico_id);
$stmt->execute();
$ordens_abertas = $stmt->fetchAll();

// Estatísticas de uso
$stmt = $db->prepare("
    SELECT 
        m.tipo,
        SUM(um.quantidade) as total_usado,
        COUNT(DISTINCT um.ordem_servico_id) as os_count
    FROM uso_materiais um
    JOIN materiais m ON um.material_id = m.id
    JOIN ordens_servico os ON um.ordem_servico_id = os.id
    WHERE os.tecnico_id = :tecnico_id
    GROUP BY m.tipo
    ORDER BY total_usado DESC
");
$stmt->bindParam(':tecnico_id', $tecnico_id);
$stmt->execute();
$estatisticas = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Controle de Materiais | Provedor Gestor</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1>Controle de Materiais</h1>
            <div class="btn-group">
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
            </div>
        </div>
        
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-error"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        
        <div class="dashboard-grid">
            <!-- Estoque Disponível -->
            <div class="card">
                <div class="card-header">
                    <h3>Estoque Disponível</h3>
                </div>
                <div class="card-body">
                    <div class="filters">
                        <input type="text" id="searchMaterial" placeholder="Buscar material..." onkeyup="filterMaterials()">
                        <select id="filterTipo" onchange="filterMaterials()">
                            <option value="">Todos os Tipos</option>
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
                    
                    <div class="materiais-grid" id="materiaisGrid">
                        <?php if(count($materiais) > 0): ?>
                            <?php foreach($materiais as $material): ?>
                                <div class="material-card" data-tipo="<?php echo $material['tipo']; ?>" data-nome="<?php echo strtolower($material['nome']); ?>">
                                    <div class="material-header">
                                        <h4><?php echo $material['nome']; ?></h4>
                                        <span class="tipo-badge"><?php echo formatarTipo($material['tipo']); ?></span>
                                    </div>
                                    
                                    <div class="material-info">
                                        <div class="material-quantity">
                                            <span class="quantity-number"><?php echo $material['quantidade']; ?></span>
                                            <span class="quantity-unit"><?php echo $material['unidade']; ?></span>
                                        </div>
                                        
                                        <?php if($material['valor_unitario'] > 0): ?>
                                            <div class="material-price">
                                                <small>Valor unitário:</small>
                                                <strong>R$ <?php echo number_format($material['valor_unitario'], 2, ',', '.'); ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="material-actions">
                                        <button class="btn btn-sm btn-primary" onclick="registrarSaida(<?php echo $material['id']; ?>, '<?php echo addslashes($material['nome']); ?>')">
                                            <i class="fas fa-sign-out-alt"></i> Retirar
                                        </button>
                                        <button class="btn btn-sm btn-warning" onclick="solicitarMaterial(<?php echo $material['id']; ?>, '<?php echo addslashes($material['nome']); ?>')">
                                            <i class="fas fa-shopping-cart"></i> Solicitar
                                        </button>
                                    </div>
                                    
                                    <?php if($material['quantidade'] <= 5): ?>
                                        <div class="material-alert">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            <span>Estoque baixo!</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-center">Nenhum material disponível no momento.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Estatísticas de Uso -->
            <div class="card">
                <div class="card-header">
                    <h3>Estatísticas de Uso</h3>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="usoChart"></canvas>
                    </div>
                    
                    <div class="stats-list">
                        <h4>Resumo por Tipo</h4>
                        <?php foreach($estatisticas as $stat): ?>
                            <div class="stat-item">
                                <span class="stat-label"><?php echo formatarTipo($stat['tipo']); ?>:</span>
                                <span class="stat-value"><?php echo $stat['total_usado']; ?> unidades em <?php echo $stat['os_count']; ?> OS</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Materiais Usados Recentemente -->
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header">
                <h3>Últimos Materiais Utilizados</h3>
            </div>
            <div class="card-body">
                <?php if(count($materiais_usados) > 0): ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Material</th>
                                <th>Tipo</th>
                                <th>Quantidade</th>
                                <th>OS #</th>
                                <th>Cliente</th>
                                <th>Observações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($materiais_usados as $uso): ?>
                                <tr>
                                    <td><?php echo date('d/m H:i', strtotime($uso['data_uso'])); ?></td>
                                    <td><?php echo $uso['material_nome']; ?></td>
                                    <td><span class="tipo-badge tipo-<?php echo $uso['tipo']; ?>"><?php echo formatarTipo($uso['tipo']); ?></span></td>
                                    <td><strong><?php echo $uso['quantidade']; ?></strong></td>
                                    <td>
                                        <a href="ordens_servico.php" class="btn btn-sm btn-info">
                                            #<?php echo $uso['os_id']; ?>
                                        </a>
                                    </td>
                                    <td><?php echo $uso['cliente_nome']; ?></td>
                                    <td><?php echo $uso['observacoes'] ?? '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center">Nenhum material utilizado recentemente.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Modal Registrar Saída -->
    <div id="modalSaida" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Registrar Saída de Material</h2>
                <span class="close" onclick="closeModal('modalSaida')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="registrar_saida">
                <input type="hidden" name="material_id" id="saida_material_id">
                
                <div class="form-group">
                    <label>Material</label>
                    <input type="text" id="saida_material_nome" readonly>
                </div>
                
                <div class="form-group">
                    <label>Ordem de Serviço</label>
                    <select name="os_id" required>
                        <option value="">Selecione uma OS</option>
                        <?php foreach($ordens_abertas as $os): ?>
                            <option value="<?php echo $os['id']; ?>">
                                #<?php echo $os['id']; ?> - <?php echo ucfirst($os['tipo']); ?> - 
                                <?php echo $os['cliente_nome']; ?> (<?php echo date('d/m H:i', strtotime($os['data_agendamento'])); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Quantidade *</label>
                    <input type="number" name="quantidade" min="1" required>
                </div>
                
                <div class="form-group">
                    <label>Observações</label>
                    <textarea name="observacoes" rows="3" placeholder="Descreva onde e como o material será utilizado..."></textarea>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalSaida')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Registrar Saída</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Solicitar Material -->
    <div id="modalSolicitar" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Solicitar Material</h2>
                <span class="close" onclick="closeModal('modalSolicitar')">&times;</span>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="solicitar_material">
                <input type="hidden" name="material_id" id="solicitar_material_id">
                
                <div class="form-group">
                    <label>Material</label>
                    <input type="text" id="solicitar_material_nome" readonly>
                </div>
                
                <div class="form-group">
                    <label>Quantidade Desejada *</label>
                    <input type="number" name="quantidade" min="1" required>
                </div>
                
                <div class="form-group">
                    <label>Justificativa *</label>
                    <textarea name="justificativa" rows="4" required placeholder="Explique por que precisa deste material..."></textarea>
                </div>
                
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <strong>Atenção:</strong> Esta solicitação será enviada ao administrador para análise e aprovação.
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('modalSolicitar')">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Enviar Solicitação</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function registrarSaida(materialId, materialNome) {
            document.getElementById('saida_material_id').value = materialId;
            document.getElementById('saida_material_nome').value = materialNome;
            openModal('modalSaida');
        }
        
        function solicitarMaterial(materialId, materialNome) {
            document.getElementById('solicitar_material_id').value = materialId;
            document.getElementById('solicitar_material_nome').value = materialNome;
            openModal('modalSolicitar');
        }
        
        function filterMaterials() {
            const search = document.getElementById('searchMaterial').value.toLowerCase();
            const tipoFilter = document.getElementById('filterTipo').value;
            const cards = document.querySelectorAll('.material-card');
            
            cards.forEach(card => {
                const nome = card.dataset.nome;
                const tipo = card.dataset.tipo;
                
                const matchSearch = search === '' || nome.includes(search);
                const matchTipo = tipoFilter === '' || tipo === tipoFilter;
                
                card.style.display = (matchSearch && matchTipo) ? '' : 'none';
            });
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
        
        // Gráfico de uso
        <?php if(count($estatisticas) > 0): ?>
        const ctx = document.getElementById('usoChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
             {
                labels: <?php echo json_encode(array_map('formatarTipo', array_column($estatisticas, 'tipo'))); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($estatisticas, 'total_usado')); ?>,
                    backgroundColor: [
                        'rgba(102, 126, 234, 0.8)',
                        'rgba(118, 75, 162, 0.8)',
                        'rgba(245, 158, 11, 0.8)',
                        'rgba(59, 130, 246, 0.8)',
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(248, 113, 113, 0.8)',
                        'rgba(139, 92, 246, 0.8)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>

<style>
.materiais-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 1.25rem;
}

.material-card {
    background: white;
    border-radius: 12px;
    padding: 1.25rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: all 0.3s;
    border: 2px solid #f3f4f6;
}

.material-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    border-color: #667eea;
}

.material-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 2px solid #f3f4f6;
}

.material-header h4 {
    font-size: 1.1rem;
    color: #1f2937;
    margin: 0;
}

.tipo-badge {
    padding: 0.375rem 0.875rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    background: #dbeafe;
    color: #1e40af;
}

.tipo-badge.tipo-conector_rj45 { background: #dbeafe; color: #1e40af; }
.tipo-badge.tipo-conector_upc_apc { background: #ffedd5; color: #c2410c; }
.tipo-badge.tipo-cabo_rede { background: #dcfce7; color: #15803d; }
.tipo-badge.tipo-cabo_fibra { background: #f0abfc; color: #701a75; }
.tipo-badge.tipo-roteador { background: #ede9fe; color: #5b21b6; }
.tipo-badge.tipo-onu { background: #dbeafe; color: #1e40af; }
.tipo-badge.tipo-ont { background: #fef3c7; color: #92400e; }
.tipo-badge.tipo-outros { background: #e5e7eb; color: #374151; }

.material-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding: 1rem;
    background: #f9fafb;
    border-radius: 8px;
}

.material-quantity {
    text-align: center;
}

.quantity-number {
    font-size: 2rem;
    font-weight: 700;
    color: #1f2937;
}

.quantity-unit {
    font-size: 0.9rem;
    color: #6b7280;
    display: block;
    margin-top: 0.25rem;
}

.material-price {
    text-align: right;
}

.material-price small {
    display: block;
    color: #6b7280;
    font-size: 0.85rem;
}

.material-price strong {
    font-size: 1.25rem;
    color: #10b981;
}

.material-actions {
    display: flex;
    gap: 0.75rem;
}

.material-alert {
    margin-top: 1rem;
    padding: 0.75rem;
    background: #fffbeb;
    border: 1px solid #f59e0b;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.9rem;
    color: #92400e;
}

.material-alert i {
    font-size: 1.25rem;
}

.stats-list {
    margin-top: 1.5rem;
}

.stat-item {
    display: flex;
    justify-content: space-between;
    padding: 0.75rem 0;
    border-bottom: 1px solid #f3f4f6;
}

.stat-item:last-child {
    border-bottom: none;
}

.stat-label {
    font-weight: 600;
    color: #4b5563;
}

.stat-value {
    color: #1f2937;
    font-weight: 500;
}

@media (max-width: 768px) {
    .materiais-grid {
        grid-template-columns: 1fr;
    }
    
    .dashboard-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<?php
// Função helper para formatar tipo
function formatarTipo($tipo) {
    $tipos = [
        'conector_rj45' => 'Conector RJ45',
        'conector_upc_apc' => 'Conector UPC/APC',
        'cabo_rede' => 'Cabo de Rede',
        'cabo_fibra' => 'Cabo Fibra Óptica',
        'roteador' => 'Roteador',
        'onu' => 'ONU',
        'ont' => 'ONT',
        'outros' => 'Outros'
    ];
    
    return $tipos[$tipo] ?? $tipo;
}
?>