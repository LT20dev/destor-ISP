<?php
// admin/actions/cancelar_fatura.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if(!isset($_GET['id'])) {
    $_SESSION['error'] = 'ID da fatura não informado';
    header('Location: ../financeiro.php');
    exit();
}

$fatura_id = intval($_GET['id']);

try {
    // Cancelar fatura
    $stmt = $db->prepare("
        UPDATE faturas 
        SET status = 'cancelado',
            observacoes = CONCAT(observacoes, '\nCANCELADO em ', NOW())
        WHERE id = :id AND status IN ('pendente', 'vencido')
    ");
    $stmt->bindParam(':id', $fatura_id);
    $stmt->execute();
    
    if($stmt->rowCount() > 0) {
        $_SESSION['success'] = 'Fatura cancelada com sucesso';
    } else {
        $_SESSION['error'] = 'Fatura não pode ser cancelada (já foi paga ou não existe)';
    }
    
} catch(PDOException $e) {
    $_SESSION['error'] = 'Erro ao cancelar fatura: ' . $e->getMessage();
    error_log("Erro ao cancelar fatura {$fatura_id}: " . $e->getMessage());
}

header('Location: ../financeiro.php');
exit();
?>