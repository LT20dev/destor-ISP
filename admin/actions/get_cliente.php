<?php
// admin/actions/get_cliente.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if(!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'error' => 'ID não informado']);
    exit();
}

$id = $_GET['id'];

$stmt = $db->prepare("
    SELECT c.*, u.email, u.telefone, cp.plano_id, p.nome as plano_nome
    FROM clientes c
    JOIN usuarios u ON c.usuario_id = u.id
    LEFT JOIN clientes_planos cp ON c.id = cp.cliente_id AND cp.status = 'ativo'
    LEFT JOIN planos p ON cp.plano_id = p.id
    WHERE c.id = :id
");
$stmt->bindParam(':id', $id);
$stmt->execute();

$cliente = $stmt->fetch();

if($cliente) {
    echo json_encode(['success' => true, 'cliente' => $cliente]);
} else {
    echo json_encode(['success' => false, 'error' => 'Cliente não encontrado']);
}
?>