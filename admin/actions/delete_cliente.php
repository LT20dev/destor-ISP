<?php
// admin/actions/delete_cliente.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if(!isset($_GET['id'])) {
    $_SESSION['error'] = 'ID não informado';
    header('Location: ../clientes.php');
    exit();
}

$id = $_GET['id'];

try {
    $db->beginTransaction();
    
    // Obter usuário_id
    $stmt = $db->prepare("SELECT usuario_id FROM clientes WHERE id = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    $cliente = $stmt->fetch();
    
    // Deletar cliente
    $stmt = $db->prepare("DELETE FROM clientes WHERE id = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    
    // Deletar usuário se existir
    if($cliente['usuario_id']) {
        $stmt = $db->prepare("DELETE FROM usuarios WHERE id = :id");
        $stmt->bindParam(':id', $cliente['usuario_id']);
        $stmt->execute();
    }
    
    $db->commit();
    
    $_SESSION['success'] = 'Cliente excluído com sucesso';
    
} catch(PDOException $e) {
    $db->rollBack();
    $_SESSION['error'] = 'Erro ao excluir cliente: ' . $e->getMessage();
}

header('Location: ../clientes.php');
exit();
?>