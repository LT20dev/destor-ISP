<?php
require_once '../config/database.php';
require_once '../config/mikrotik.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$mikrotik = new Mikrotik($db);

$limite = isset($_GET['limite']) ? (int)$_GET['limite'] : 100;
if($limite <= 0) {
    $limite = 100;
}
if($limite > 500) {
    $limite = 500;
}

$topico = isset($_GET['topico']) ? trim($_GET['topico']) : '';
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

$logs = $mikrotik->getLogs($limite);
$logs_filtrados = [];

foreach($logs as $log) {
    $topics = $log['topics'] ?? '';
    $message = $log['message'] ?? '';
    
    if($topico !== '' && stripos($topics, $topico) === false) {
        continue;
    }
    
    if($busca !== '' && stripos($message, $busca) === false) {
        continue;
    }
    
    $logs_filtrados[] = $log;
}

$logs_filtrados = array_reverse($logs_filtrados);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logs dos Mikrotik's | Provedor LT20</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-scroll"></i> Logs dos Mikrotik's</h1>
        </div>
        
        <div class="card">
            <div class="card-body">
                <p>Consulta centralizada dos logs recebidos dos servidores Mikrotik, permitindo auditar autenticações, bloqueios, quedas e eventos importantes da rede.</p>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Filtros</h3>
            </div>
            <div class="card-body">
                <form method="GET" class="form-grid">
                    <div class="form-group">
                        <label>Limite de registros</label>
                        <select name="limite">
                            <option value="50" <?php echo $limite === 50 ? 'selected' : ''; ?>>Últimos 50</option>
                            <option value="100" <?php echo $limite === 100 ? 'selected' : ''; ?>>Últimos 100</option>
                            <option value="200" <?php echo $limite === 200 ? 'selected' : ''; ?>>Últimos 200</option>
                            <option value="500" <?php echo $limite === 500 ? 'selected' : ''; ?>>Últimos 500</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tópico</label>
                        <input type="text" name="topico" value="<?php echo htmlspecialchars($topico); ?>" placeholder="Ex: ppp, hotspot, system">
                    </div>
                    <div class="form-group">
                        <label>Busca no texto</label>
                        <input type="text" name="busca" value="<?php echo htmlspecialchars($busca); ?>" placeholder="Ex: failed, disconnect">
                    </div>
                    <div class="form-group" style="align-self: flex-end;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Aplicar Filtros
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header">
                <h3>Logs Recentes</h3>
            </div>
            <div class="card-body">
                <?php if(count($logs_filtrados) > 0): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Data/Hora</th>
                                    <th>Tópicos</th>
                                    <th>Mensagem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($logs_filtrados as $log): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($log['time'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($log['topics'] ?? ''); ?></td>
                                        <td><?php echo nl2br(htmlspecialchars($log['message'] ?? '')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">
                        Nenhum log encontrado com os filtros atuais ou não foi possível consultar o Mikrotik.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
