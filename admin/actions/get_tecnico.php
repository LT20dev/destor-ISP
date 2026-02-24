<?php
// admin/actions/get_tecnico.php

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
    SELECT t.*, u.email 
    FROM tecnicos t
    JOIN usuarios u ON t.usuario_id = u.id
    WHERE t.id = :id
");
$stmt->bindParam(':id', $id);
$stmt->execute();

$tecnico = $stmt->fetch();

if($tecnico) {
    echo json_encode(['success' => true, 'tecnico' => $tecnico]);
} else {
    echo json_encode(['success' => false, 'error' => 'Técnico não encontrado']);
}
?>