<?php
// admin/actions/receber_pagamento.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    if(!isset($_POST['fatura_id']) || !isset($_POST['valor']) || !isset($_POST['forma'])) {
        $_SESSION['error'] = 'Dados incompletos para recebimento';
        header('Location: ../financeiro.php');
        exit();
    }
    
    $fatura_id = intval($_POST['fatura_id']);
    $valor_str = str_replace(['R$', '.', ','], ['', '', '.'], $_POST['valor']);
    $valor = floatval($valor_str);
    $forma = $_POST['forma'];
    $desbloquear = isset($_POST['desbloquear']);
    
    try {
        $db->beginTransaction();
        
        $stmt = $db->prepare("
            UPDATE faturas 
            SET status = 'pago', 
                data_pagamento = CURDATE(), 
                valor_pago = :valor, 
                forma_pagamento = :forma 
            WHERE id = :id
        ");
        $stmt->bindParam(':valor', $valor);
        $stmt->bindParam(':forma', $forma);
        $stmt->bindParam(':id', $fatura_id);
        $stmt->execute();
        
        $stmt = $db->prepare("
            SELECT f.cliente_id, c.status 
            FROM faturas f 
            JOIN clientes c ON f.cliente_id = c.id 
            WHERE f.id = :id
        ");
        $stmt->bindParam(':id', $fatura_id);
        $stmt->execute();
        $fatura = $stmt->fetch();
        
        if($desbloquear && $fatura && $fatura['status'] == 'bloqueado') {
            $stmt = $db->prepare("UPDATE clientes SET status = 'ativo' WHERE id = :id");
            $stmt->bindParam(':id', $fatura['cliente_id']);
            $stmt->execute();
        }
        
        $db->commit();
        
        $_SESSION['success'] = 'Pagamento registrado com sucesso';
    } catch(Exception $e) {
        $db->rollBack();
        $_SESSION['error'] = 'Erro ao registrar pagamento: ' . $e->getMessage();
    }
    
    header('Location: ../financeiro.php');
    exit();
}

header('Content-Type: application/json');

if(!isset($_GET['fatura_id']) || !isset($_GET['valor']) || !isset($_GET['forma'])) {
    echo json_encode(['success' => false, 'error' => 'Parâmetros incompletos']);
    exit();
}

$fatura_id = $_GET['fatura_id'];
$valor = floatval($_GET['valor']);
$forma = $_GET['forma'];

try {
    $db->beginTransaction();
    
    $stmt = $db->prepare("
        UPDATE faturas 
        SET status = 'pago', 
            data_pagamento = CURDATE(), 
            valor_pago = :valor, 
            forma_pagamento = :forma 
        WHERE id = :id
    ");
    $stmt->bindParam(':valor', $valor);
    $stmt->bindParam(':forma', $forma);
    $stmt->bindParam(':id', $fatura_id);
    $stmt->execute();
    
    $stmt = $db->prepare("
        SELECT f.cliente_id, c.status 
        FROM faturas f 
        JOIN clientes c ON f.cliente_id = c.id 
        WHERE f.id = :id
    ");
    $stmt->bindParam(':id', $fatura_id);
    $stmt->execute();
    $fatura = $stmt->fetch();
    
    if($fatura && $fatura['status'] == 'bloqueado') {
        $stmt = $db->prepare("UPDATE clientes SET status = 'ativo' WHERE id = :id");
        $stmt->bindParam(':id', $fatura['cliente_id']);
        $stmt->execute();
    }
    
    $db->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Pagamento registrado com sucesso'
    ]);
} catch(Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
