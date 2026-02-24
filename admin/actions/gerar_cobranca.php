<?php
// admin/actions/gerar_cobranca.php

require_once '../../config/database.php';
require_once '../../config/asaas.php';
require_once '../../config/efi.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$asaas = new Asaas($db);
$efi = new EfiBank($db);

if(!isset($_GET['cliente_id']) || !isset($_GET['valor']) || !isset($_GET['descricao'])) {
    echo json_encode(['success' => false, 'error' => 'Parâmetros incompletos']);
    exit();
}

$cliente_id = $_GET['cliente_id'];
$valor = floatval($_GET['valor']);
$descricao = $_GET['descricao'];
$gateway = $_GET['gateway'] ?? 'asaas';

// Obter dados do cliente
$stmt = $db->prepare("
    SELECT c.*, u.email, u.telefone 
    FROM clientes c 
    JOIN usuarios u ON c.usuario_id = u.id 
    WHERE c.id = :id
");
$stmt->bindParam(':id', $cliente_id);
$stmt->execute();
$cliente = $stmt->fetch();

if(!$cliente) {
    echo json_encode(['success' => false, 'error' => 'Cliente não encontrado']);
    exit();
}

try {
    $db->beginTransaction();
    
    if($gateway == 'asaas') {
        // Verificar se cliente existe no Asaas
        $cliente_asaas = $asaas->buscarCliente($cliente['cpf']);
        
        if(!$cliente_asaas) {
            // Criar cliente no Asaas
            $asaas_id = $asaas->criarCliente(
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
        } else {
            $asaas_id = $cliente_asaas['id'];
        }
        
        // Gerar cobrança
        $vencimento = date('Y-m-d', strtotime('+10 days'));
        $cobranca = $asaas->criarCobranca($asaas_id, $valor, $descricao, $vencimento);
        
        if($cobranca) {
            // Salvar fatura no banco
            $stmt = $db->prepare("
                INSERT INTO faturas (cliente_id, valor, data_vencimento, status, codigo_barras, link_boleto, observacoes) 
                VALUES (:cliente_id, :valor, :vencimento, 'pendente', :codigo_barras, :link_boleto, :descricao)
            ");
            $stmt->bindParam(':cliente_id', $cliente_id);
            $stmt->bindParam(':valor', $valor);
            $stmt->bindParam(':vencimento', $vencimento);
            $stmt->bindParam(':codigo_barras', $cobranca['codigoBarras']);
            $stmt->bindParam(':link_boleto', $cobranca['boletoUrl']);
            $stmt->bindParam(':descricao', $descricao);
            $stmt->execute();
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Cobrança gerada com sucesso',
                'boleto_url' => $cobranca['boletoUrl'],
                'codigo_barras' => $cobranca['codigoBarras']
            ]);
        } else {
            throw new Exception('Erro ao gerar cobrança no Asaas');
        }
        
    } elseif($gateway == 'efi') {
        // Gerar cobrança no Efí Bank
        $vencimento = date('Y-m-d', strtotime('+10 days'));
        $cobranca = $efi->gerarBoleto(
            $cliente['cpf'],
            $cliente['nome'],
            $valor,
            $descricao,
            $vencimento
        );
        
        if($cobranca) {
            // Salvar fatura no banco
            $stmt = $db->prepare("
                INSERT INTO faturas (cliente_id, valor, data_vencimento, status, codigo_barras, link_boleto, observacoes) 
                VALUES (:cliente_id, :valor, :vencimento, 'pendente', :codigo_barras, :link_boleto, :descricao)
            ");
            $stmt->bindParam(':cliente_id', $cliente_id);
            $stmt->bindParam(':valor', $valor);
            $stmt->bindParam(':vencimento', $vencimento);
            $stmt->bindParam(':codigo_barras', $cobranca['codigoBarras']);
            $stmt->bindParam(':link_boleto', $cobranca['boletoUrl']);
            $stmt->bindParam(':descricao', $descricao);
            $stmt->execute();
            
            $db->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Cobrança gerada com sucesso',
                'boleto_url' => $cobranca['boletoUrl'],
                'codigo_barras' => $cobranca['codigoBarras']
            ]);
        } else {
            throw new Exception('Erro ao gerar cobrança no Efí Bank');
        }
    }
    
} catch(Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>