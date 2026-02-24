<?php
// admin/actions/editar_tecnico.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['id'])) {
    $_SESSION['error'] = 'Dados incompletos';
    header('Location: ../tecnicos.php');
    exit();
}

$id = intval($_POST['id']);
$nome = sanitizar($_POST['nome']);
$cpf = preg_replace('/[^0-9]/', '', $_POST['cpf']);
$email = sanitizar($_POST['email']);
$telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
$especialidade = sanitizar($_POST['especialidade']);
$status = sanitizar($_POST['status']);

try {
    $db->beginTransaction();
    
    // Atualizar usuário
    $stmt = $db->prepare("
        UPDATE usuarios u
        JOIN tecnicos t ON u.id = t.usuario_id
        SET u.nome = :nome, u.email = :email, u.telefone = :telefone, u.cpf = :cpf
        WHERE t.id = :id
    ");
    $stmt->bindParam(':nome', $nome);
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':telefone', $telefone);
    $stmt->bindParam(':cpf', $cpf);
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    
    // Atualizar técnico
    $stmt = $db->prepare("
        UPDATE tecnicos 
        SET nome = :nome, cpf = :cpf, email = :email, telefone = :telefone, 
            especialidade = :especialidade, status = :status
        WHERE id = :id
    ");
    $stmt->bindParam(':nome', $nome);
    $stmt->bindParam(':cpf', $cpf);
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':telefone', $telefone);
    $stmt->bindParam(':especialidade', $especialidade);
    $stmt->bindParam(':status', $status);
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    
    $db->commit();
    
    $_SESSION['success'] = 'Técnico atualizado com sucesso';
    
} catch(PDOException $e) {
    $db->rollBack();
    $_SESSION['error'] = 'Erro ao atualizar técnico: ' . $e->getMessage();
    error_log("Erro ao atualizar técnico: " . $e->getMessage());
}

header('Location: ../tecnicos.php');
exit();
?>