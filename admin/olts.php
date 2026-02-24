<?php
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OLT's | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-broadcast-tower"></i> OLT's</h1>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Cadastro e monitoramento de OLT's utilizadas na rede óptica. Esta tela será integrada à comunicação com os equipamentos para exibir status, portas e clientes atendidos.</p>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
