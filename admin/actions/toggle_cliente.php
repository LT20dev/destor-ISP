<?php
// admin/actions/toggle_cliente.php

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

// Obter status atual
$stmt = $db->prepare("SELECT status FROM clientes WHERE id = :id");
$stmt->bindParam(':id', $id);
$stmt->execute();
$cliente = $stmt->fetch();

$novo_status = ($cliente['status'] == 'ativo') ? 'bloqueado' : 'ativo';

// Atualizar status
$stmt = $db->prepare("UPDATE clientes SET status = :status WHERE id = :id");
$stmt->bindParam(':status', $novo_status);
$stmt->bindParam(':id', $id);
$stmt->execute();

$_SESSION['success'] = 'Status do cliente atualizado com sucesso';
header('Location: ../clientes.php');
exit();
?>