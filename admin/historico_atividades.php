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
    <title>Histórico de Atividades | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-history"></i> Histórico de Atividades</h1>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Timeline de ações realizadas no sistema, como logins, bloqueios, geração de cobranças e alterações de configuração. Este módulo permitirá auditoria e rastreabilidade das operações.</p>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
