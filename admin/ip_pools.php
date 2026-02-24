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
    <title>IP Pools | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-project-diagram"></i> IP Pools</h1>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Organização dos blocos de IP utilizados na autenticação PPPoE, hotspot e atendimentos dedicados. Esta área permitirá acompanhar disponibilidade e alocação de IPs.</p>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
