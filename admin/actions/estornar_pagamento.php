<?php
// admin/actions/estornar_pagamento.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$dados = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;

if(!isset($dados['fatura_id']) || !isset($dados['motivo'])) {
    $_SESSION['error'] = 'Dados incompletos para estorno';
    header('Location: ../financeiro.php');
    exit();
}

$fatura_id = intval($dados['fatura_id']);
$motivo = sanitizar($dados['motivo']);
$bloquear_cliente = isset($dados['bloquear_cliente']);

try {
    $db->beginTransaction();
    
    // Obter dados da fatura
    $stmt = $db->prepare("
        SELECT f.*, c.id as cliente_id, c.nome as cliente_nome, c.email 
        FROM faturas f
        JOIN clientes c ON f.cliente_id = c.id
        WHERE f.id = :id AND f.status = 'pago'
    ");
    $stmt->bindParam(':id', $fatura_id);
    $stmt->execute();
    $fatura = $stmt->fetch();
    
    if(!$fatura) {
        throw new Exception('Fatura não encontrada ou já não está paga');
    }
    
    // Estornar pagamento
    $stmt = $db->prepare("
        UPDATE faturas 
        SET status = 'estornado',
            observacoes = CONCAT(observacoes, '\nESTORNO: ', :motivo, ' em ', NOW()),
            data_estorno = NOW()
        WHERE id = :id
    ");
    $stmt->bindParam(':motivo', $motivo);
    $stmt->bindParam(':id', $fatura_id);
    $stmt->execute();
    
    // Bloquear cliente se solicitado
    if($bloquear_cliente) {
        $stmt = $db->prepare("UPDATE clientes SET status = 'bloqueado' WHERE id = :id");
        $stmt->bindParam(':id', $fatura['cliente_id']);
        $stmt->execute();
    }
    
    // Registrar na tabela de mensagens
    $mensagem = "Seu pagamento de R$ " . number_format($fatura['valor'], 2, ',', '.') . 
                " referente à fatura #{$fatura_id} foi estornado.\n\n" .
                "Motivo: {$motivo}\n\n" .
                "Entre em contato com nosso suporte para mais informações.";
    
    $stmt = $db->prepare("
        INSERT INTO mensagens (remetente_id, destinatario_id, tipo, assunto, mensagem, status) 
        VALUES (:remetente, (SELECT usuario_id FROM clientes WHERE id = :cliente_id), 'sistema', 'Estorno de Pagamento', :mensagem, 'enviada')
    ");
    $stmt->bindParam(':remetente', $_SESSION['user_id']);
    $stmt->bindParam(':cliente_id', $fatura['cliente_id']);
    $stmt->bindParam(':mensagem', $mensagem);
    $stmt->execute();
    
    $db->commit();
    
    $_SESSION['success'] = "Pagamento estornado com sucesso! Cliente notificado.";
    
} catch(Exception $e) {
    $db->rollBack();
    $_SESSION['error'] = "Erro ao estornar pagamento: " . $e->getMessage();
    error_log("Erro ao estornar pagamento {$fatura_id}: " . $e->getMessage());
}

header('Location: ../financeiro.php');
exit();
?>
