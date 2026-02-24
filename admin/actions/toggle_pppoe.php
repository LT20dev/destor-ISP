<?php
// admin/actions/toggle_pppoe.php

require_once '../../config/database.php';
require_once '../../config/mikrotik.php';
require_once '../../includes/auth.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

try {
    $mikrotik = new Mikrotik($db);
    
    if(!isset($_GET['username']) || $_GET['username'] === '') {
        $_SESSION['error'] = 'Usuário não informado';
        header('Location: ../monitoramento.php');
        exit();
    }
    
    $username = $_GET['username'];
    
    $stmt = $db->prepare("SELECT * FROM clientes WHERE usuario_pppoe = :username");
    $stmt->bindParam(':username', $username);
    $stmt->execute();
    $cliente = $stmt->fetch();
    
    if($cliente) {
        $status_atual = $cliente['status'];
        $novo_status = ($status_atual == 'ativo') ? 'bloqueado' : 'ativo';
        
        $ok_mikrotik = true;
        if($novo_status == 'bloqueado') {
            $ok_mikrotik = $mikrotik->bloquearCliente($username);
        } else {
            $ok_mikrotik = $mikrotik->desbloquearCliente($username);
        }
        
        if(!$ok_mikrotik) {
            $_SESSION['error'] = 'Não foi possível atualizar o status no Mikrotik.';
        } else {
            $stmt = $db->prepare("UPDATE clientes SET status = :status WHERE usuario_pppoe = :username");
            $stmt->bindParam(':status', $novo_status);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            $_SESSION['success'] = 'Status do usuário atualizado com sucesso';
        }
    } else {
        $_SESSION['error'] = 'Usuário não encontrado';
    }
} catch(Throwable $e) {
    error_log('Erro ao alternar PPPoE: ' . $e->getMessage());
    $_SESSION['error'] = 'Ocorreu um erro ao atualizar o status do usuário.';
}

header('Location: ../monitoramento.php');
exit();
?>
