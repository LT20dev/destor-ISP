<?php
// admin/actions/delete_tecnico.php

require_once '../../config/database.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

if(!isset($_GET['id'])) {
    $_SESSION['error'] = 'ID não informado';
    header('Location: ../tecnicos.php');
    exit();
}

$id = $_GET['id'];

try {
    $db->beginTransaction();
    
    // Obter usuário_id
    $stmt = $db->prepare("SELECT usuario_id FROM tecnicos WHERE id = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    $tecnico = $stmt->fetch();
    
    // Remover atribuição de OS (não deletar as OS)
    $stmt = $db->prepare("UPDATE ordens_servico SET tecnico_id = NULL WHERE tecnico_id = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    
    // Deletar técnico
    $stmt = $db->prepare("DELETE FROM tecnicos WHERE id = :id");
    $stmt->bindParam(':id', $id);
    $stmt->execute();
    
    // Deletar usuário se existir
    if($tecnico['usuario_id']) {
        $stmt = $db->prepare("DELETE FROM usuarios WHERE id = :id");
        $stmt->bindParam(':id', $tecnico['usuario_id']);
        $stmt->execute();
    }
    
    $db->commit();
    
    $_SESSION['success'] = 'Técnico excluído com sucesso';
    
} catch(PDOException $e) {
    $db->rollBack();
    $_SESSION['error'] = 'Erro ao excluir técnico: ' . $e->getMessage();
    error_log("Erro ao excluir técnico: " . $e->getMessage());
}

header('Location: ../tecnicos.php');
exit();
?>