<?php
// admin/actions/gerar_cobranca_em_massa.php

require_once '../../config/database.php';
require_once '../../config/asaas.php';
require_once '../../config/efi.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$asaas = new Asaas($db);
$efi = new EfiBank($db);

$tipo = $_POST['tipo'] ?? 'mensalidade';
$gateway = $_POST['gateway'] ?? 'asaas';
$clientes_tipo = $_POST['clientes'] ?? 'todos_ativos';
$valor_padrao = str_replace(['R$', '.', ','], ['', '', '.'], $_POST['valor_padrao'] ?? '0');
$enviar_whatsapp = isset($_POST['enviar_whatsapp']);

try {
    $db->beginTransaction();
    
    // Obter lista de clientes conforme filtro
    $clientes = [];
    
    if($clientes_tipo == 'todos_ativos') {
        $stmt = $db->query("
            SELECT c.*, u.email, u.telefone 
            FROM clientes c 
            JOIN usuarios u ON c.usuario_id = u.id 
            WHERE c.status = 'ativo'
        ");
        $clientes = $stmt->fetchAll();
        
    } elseif($clientes_tipo == 'com_plano') {
        $stmt = $db->query("
            SELECT c.*, u.email, u.telefone, p.preco as valor_plano
            FROM clientes c 
            JOIN usuarios u ON c.usuario_id = u.id 
            JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
            JOIN planos p ON cp.plano_id = p.id
            WHERE c.status = 'ativo'
        ");
        $clientes = $stmt->fetchAll();
        
    } elseif($clientes_tipo == 'sem_fatura') {
        $mes_atual = date('Y-m-01');
        $stmt = $db->prepare("
            SELECT c.*, u.email, u.telefone, p.preco as valor_plano
            FROM clientes c 
            JOIN usuarios u ON c.usuario_id = u.id 
            JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
            JOIN planos p ON cp.plano_id = p.id
            WHERE c.status = 'ativo'
            AND c.id NOT IN (
                SELECT cliente_id FROM faturas 
                WHERE data_vencimento >= :mes_inicio AND tipo = 'mensalidade'
            )
        ");
        $stmt->bindValue(':mes_inicio', $mes_atual);
        $stmt->execute();
        $clientes = $stmt->fetchAll();
    }
    
    $sucesso = 0;
    $falhas = 0;
    
    foreach($clientes as $cliente) {
        try {
            // Determinar valor
            $valor = $valor_padrao > 0 ? $valor_padrao : ($cliente['valor_plano'] ?? 89.90);
            $descricao = ucfirst($tipo) . ' - ' . date('m/Y');
            $vencimento = date('Y-m-d', strtotime('+10 days'));
            
            // Gerar cobrança conforme gateway
            if($gateway == 'asaas') {
                // Verificar/criar cliente no Asaas
                $cliente_asaas = $asaas->buscarCliente($cliente['cpf']);
                $asaas_id = $cliente_asaas ? $cliente_asaas['id'] : $asaas->criarCliente(
                    $cliente['nome'],
                    $cliente['cpf'],
                    $cliente['email'],
                    $cliente['telefone'],
                    $cliente['endereco'],
                    '',
                    $cliente['bairro'],
                    $cliente['cidade'],
                    $cliente['estado'],
                    $cliente['cep']
                );
                
                if($asaas_id) {
                    $cobranca = $asaas->criarCobranca($asaas_id, $valor, $descricao, $vencimento);
                    
                    if($cobranca) {
                        // Salvar fatura
                        $stmt = $db->prepare("
                            INSERT INTO faturas (cliente_id, plano_id, valor, data_vencimento, status, 
                                                codigo_barras, link_boleto, observacoes, tipo) 
                            VALUES (:cliente_id, :plano_id, :valor, :vencimento, 'pendente', 
                                    :codigo_barras, :link_boleto, :descricao, :tipo)
                        ");
                        $stmt->bindParam(':cliente_id', $cliente['id']);
                        $stmt->bindParam(':plano_id', $cliente['plano_id'] ?? null, PDO::PARAM_INT);
                        $stmt->bindParam(':valor', $valor);
                        $stmt->bindParam(':vencimento', $vencimento);
                        $stmt->bindParam(':codigo_barras', $cobranca['codigoBarras']);
                        $stmt->bindParam(':link_boleto', $cobranca['boletoUrl']);
                        $stmt->bindParam(':descricao', $descricao);
                        $stmt->bindParam(':tipo', $tipo);
                        $stmt->execute();
                        
                        $sucesso++;
                        
                        // Enviar WhatsApp se solicitado
                        if($enviar_whatsapp && $cliente['telefone']) {
                            require_once '../../config/whatsapp.php';
                            $whatsapp = new WhatsApp($db);
                            $msg = "Olá {$cliente['nome']}! Sua fatura de {$descricao} no valor de R$ " . 
                                   number_format($valor, 2, ',', '.') . " está disponível.\n\n" .
                                   "Acesse: {$cobranca['boletoUrl']}\n\n" .
                                   "Obrigado!";
                            $whatsapp->enviarMensagem($cliente['telefone'], $msg);
                        }
                    } else {
                        $falhas++;
                    }
                } else {
                    $falhas++;
                }
                
            } elseif($gateway == 'efi') {
                $cobranca = $efi->gerarBoleto(
                    $cliente['cpf'],
                    $cliente['nome'],
                    $valor,
                    $descricao,
                    $vencimento
                );
                
                if($cobranca) {
                    // Salvar fatura
                    $stmt = $db->prepare("
                        INSERT INTO faturas (cliente_id, plano_id, valor, data_vencimento, status, 
                                            codigo_barras, link_boleto, observacoes, tipo) 
                        VALUES (:cliente_id, :plano_id, :valor, :vencimento, 'pendente', 
                                :codigo_barras, :link_boleto, :descricao, :tipo)
                    ");
                    $stmt->bindParam(':cliente_id', $cliente['id']);
                    $stmt->bindParam(':plano_id', $cliente['plano_id'] ?? null, PDO::PARAM_INT);
                    $stmt->bindParam(':valor', $valor);
                    $stmt->bindParam(':vencimento', $vencimento);
                    $stmt->bindParam(':codigo_barras', $cobranca['codigoBarras']);
                    $stmt->bindParam(':link_boleto', $cobranca['boletoUrl']);
                    $stmt->bindParam(':descricao', $descricao);
                    $stmt->bindParam(':tipo', $tipo);
                    $stmt->execute();
                    
                    $sucesso++;
                } else {
                    $falhas++;
                }
            }
            
        } catch(Exception $e) {
            error_log("Erro ao gerar cobrança para cliente {$cliente['id']}: " . $e->getMessage());
            $falhas++;
        }
    }
    
    $db->commit();
    
    $_SESSION['success'] = "Cobranças geradas com sucesso! {$sucesso} enviadas, {$falhas} falhas.";
    
} catch(Exception $e) {
    $db->rollBack();
    $_SESSION['error'] = "Erro ao gerar cobranças: " . $e->getMessage();
    error_log("Erro em lote de cobranças: " . $e->getMessage());
}

header('Location: ../financeiro.php');
exit();
?>