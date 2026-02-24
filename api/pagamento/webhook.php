<?php
// api/pagamento/webhook.php

require_once '../../config/database.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();

$webhook_secret = null;
try {
    $stmt = $db->prepare("SELECT valor FROM configuracoes WHERE chave = 'webhook_secret'");
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $webhook_secret = $row['valor'] ?? null;
} catch(PDOException $e) {
    $webhook_secret = null;
}

if($webhook_secret !== null && $webhook_secret !== '') {
    $secret_request = $_GET['secret'] ?? '';
    if($secret_request !== $webhook_secret) {
        http_response_code(403);
        echo json_encode(['error' => 'Segredo inválido']);
        exit();
    }
}

// Verificar se é uma requisição POST
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido']);
    exit();
}

// Obter dados da requisição
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if(!$data) {
    http_response_code(400);
    echo json_encode(['error' => 'Dados inválidos']);
    exit();
}

// Verificar qual gateway está enviando
$gateway = $_GET['gateway'] ?? 'asaas';

try {
    $db->beginTransaction();
    
    if($gateway == 'asaas') {
        // Processar webhook do Asaas
        $payment_id = $data['payment']['id'] ?? null;
        $status = $data['payment']['status'] ?? null;
        $value = $data['payment']['value'] ?? 0;
        
        if($payment_id && in_array($status, ['CONFIRMED', 'RECEIVED'])) {
            // Buscar fatura pelo externalReference ou payment_id
            $stmt = $db->prepare("
                SELECT * FROM faturas 
                WHERE link_boleto LIKE :payment_id OR codigo_barras LIKE :payment_id
                LIMIT 1
            ");
            $stmt->bindValue(':payment_id', "%$payment_id%");
            $stmt->execute();
            $fatura = $stmt->fetch();
            
            if($fatura) {
                // Atualizar fatura
                $stmt = $db->prepare("
                    UPDATE faturas 
                    SET status = 'pago', 
                        data_pagamento = CURDATE(), 
                        valor_pago = :valor 
                    WHERE id = :id
                ");
                $stmt->bindParam(':valor', $value);
                $stmt->bindParam(':id', $fatura['id']);
                $stmt->execute();
                
                // Desbloquear cliente
                $stmt = $db->prepare("
                    UPDATE clientes c 
                    JOIN faturas f ON c.id = f.cliente_id 
                    SET c.status = 'ativo' 
                    WHERE f.id = :fatura_id AND c.status = 'bloqueado'
                ");
                $stmt->bindParam(':fatura_id', $fatura['id']);
                $stmt->execute();
            }
        }
        
    } elseif($gateway == 'efi') {
        // Processar webhook do Efí Bank
        $txid = $data['txid'] ?? null;
        $status = $data['status'] ?? null;
        
        if($txid && $status == 'CONCLUIDA') {
            // Buscar pagamento
            $stmt = $db->prepare("
                SELECT * FROM faturas 
                WHERE link_boleto LIKE :txid OR observacoes LIKE :txid
                LIMIT 1
            ");
            $stmt->bindValue(':txid', "%$txid%");
            $stmt->execute();
            $fatura = $stmt->fetch();
            
            if($fatura) {
                $stmt = $db->prepare("
                    UPDATE faturas 
                    SET status = 'pago', 
                        data_pagamento = CURDATE() 
                    WHERE id = :id
                ");
                $stmt->bindParam(':id', $fatura['id']);
                $stmt->execute();
                
                // Desbloquear cliente
                $stmt = $db->prepare("
                    UPDATE clientes c 
                    JOIN faturas f ON c.id = f.cliente_id 
                    SET c.status = 'ativo' 
                    WHERE f.id = :fatura_id AND c.status = 'bloqueado'
                ");
                $stmt->bindParam(':fatura_id', $fatura['id']);
                $stmt->execute();
            }
        }
    }
    
    $db->commit();
    
    echo json_encode(['success' => true, 'message' => 'Webhook processado']);
    
} catch(Exception $e) {
    $db->rollBack();
    error_log("Erro no webhook: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
