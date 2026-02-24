<?php
// api/mikrotik/monitoramento.php

require_once '../../config/database.php';
require_once '../../config/mikrotik.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$mikrotik = new Mikrotik($db);

$token_config = null;
try {
    $stmt = $db->prepare("SELECT valor FROM configuracoes WHERE chave = 'mikrotik_api_token'");
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $token_config = $row['valor'] ?? null;
} catch(PDOException $e) {
    $token_config = null;
}

if($token_config !== null && $token_config !== '') {
    $token_request = $_GET['token'] ?? '';
    if($token_request !== $token_config) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Token inválido']);
        exit();
    }
}

$action = $_GET['action'] ?? 'status';

switch($action) {
    case 'status':
        $stats = $mikrotik->getRealTimeStats();
        $online = count($mikrotik->getClientesOnline());
        
        echo json_encode([
            'success' => true,
            'cpu' => $stats['cpu'] ?? 0,
            'memory' => $stats['memory']['used'] ?? 0,
            'memory_total' => $stats['memory']['total'] ?? 1,
            'routeros_version' => $stats['version'] ?? null,
            'routeros_board' => $stats['board'] ?? null,
            'routeros_uptime' => $stats['uptime'] ?? null,
            'clientes_online' => $online,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        break;
        
    case 'clientes':
        $clientes = $mikrotik->getClientesOnline();
        echo json_encode([
            'success' => true,
            'clientes' => $clientes,
            'total' => count($clientes)
        ]);
        break;
        
    case 'traffic':
        $traffic = $mikrotik->getTrafficStats();
        echo json_encode([
            'success' => true,
            'traffic' => $traffic
        ]);
        break;
        
    case 'atualizar':
        $mikrotik->atualizarMonitoramento($db);
        echo json_encode([
            'success' => true,
            'message' => 'Monitoramento atualizado'
        ]);
        break;
        
    default:
        echo json_encode([
            'success' => false,
            'error' => 'Ação inválida'
        ]);
}
?>
