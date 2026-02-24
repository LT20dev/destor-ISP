<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$tests = [];
$db = null;

function addTestResult($label, $status, $message) {
    global $tests;
    $tests[] = [
        'label' => $label,
        'status' => $status,
        'message' => $message
    ];
}

function runTest($label, $callable) {
    try {
        $callable();
        addTestResult($label, 'ok', 'OK');
    } catch(Throwable $e) {
        addTestResult($label, 'error', $e->getMessage());
    }
}

runTest('PHP Versão', function() {
    if(version_compare(PHP_VERSION, '7.4.0', '<')) {
        throw new Exception('Versão atual ' . PHP_VERSION . ' menor que 7.4');
    }
});

runTest('Extensões PDO', function() {
    $missing = [];
    if(!extension_loaded('pdo')) {
        $missing[] = 'pdo';
    }
    if(!extension_loaded('pdo_mysql')) {
        $missing[] = 'pdo_mysql';
    }
    if(!extension_loaded('curl')) {
        $missing[] = 'curl';
    }
    if(!extension_loaded('json')) {
        $missing[] = 'json';
    }
    if(count($missing) > 0) {
        throw new Exception('Extensões faltando: ' . implode(', ', $missing));
    }
});

runTest('Config Database.php', function() use (&$db) {
    if(!file_exists('../config/database.php')) {
        throw new Exception('Arquivo ../config/database.php não encontrado');
    }
    include_once '../config/database.php';
    if(!class_exists('Database')) {
        throw new Exception('Classe Database não encontrada');
    }
    $db = (new Database())->getConnection();
    if(!$db) {
        throw new Exception('Conexão retornou nulo');
    }
});

runTest('Consulta simples ao banco', function() use (&$db) {
    if(!$db) {
        throw new Exception('Conexão não inicializada');
    }
    $stmt = $db->query('SELECT 1');
    if($stmt === false) {
        throw new Exception('SELECT 1 falhou');
    }
});

runTest('Tabela clientes', function() use (&$db) {
    if(!$db) {
        throw new Exception('Conexão não inicializada');
    }
    $stmt = $db->query("SHOW TABLES LIKE 'clientes'");
    if($stmt === false || $stmt->rowCount() === 0) {
        throw new Exception("Tabela 'clientes' não encontrada");
    }
});

runTest('Includes Auth', function() {
    if(!file_exists('../includes/auth.php')) {
        throw new Exception('Arquivo ../includes/auth.php não encontrado');
    }
    include_once '../includes/auth.php';
});

runTest('Includes Functions', function() {
    if(!file_exists('../includes/functions.php')) {
        throw new Exception('Arquivo ../includes/functions.php não encontrado');
    }
    include_once '../includes/functions.php';
});

runTest('Config Asaas', function() {
    if(!file_exists('../config/asaas.php')) {
        throw new Exception('Arquivo ../config/asaas.php não encontrado');
    }
    include_once '../config/asaas.php';
});

runTest('Config EfiBank', function() {
    if(!file_exists('../config/efi.php')) {
        throw new Exception('Arquivo ../config/efi.php não encontrado');
    }
    include_once '../config/efi.php';
});

runTest('Config WhatsApp', function() {
    if(!file_exists('../config/whatsapp.php')) {
        throw new Exception('Arquivo ../config/whatsapp.php não encontrado');
    }
    include_once '../config/whatsapp.php';
});

runTest('Config Email', function() {
    if(!file_exists('../config/email.php')) {
        throw new Exception('Arquivo ../config/email.php não encontrado');
    }
    include_once '../config/email.php';
});

runTest('Config Mikrotik', function() {
    if(!file_exists('../config/mikrotik.php')) {
        throw new Exception('Arquivo ../config/mikrotik.php não encontrado');
    }
    include_once '../config/mikrotik.php';
});

$allOk = true;
foreach($tests as $t) {
    if($t['status'] !== 'ok') {
        $allOk = false;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico do Sistema | Provedor LT20</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #0f172a;
            color: #e5e7eb;
            margin: 0;
            padding: 0;
        }
        .diagnostic-container {
            max-width: 980px;
            margin: 2rem auto;
            padding: 2rem;
            background: #020617;
            border-radius: 1rem;
            border: 1px solid rgba(148, 163, 184, 0.3);
            box-shadow: 0 24px 80px rgba(15, 23, 42, 0.9);
        }
        .diagnostic-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
        }
        .diagnostic-header h1 {
            font-size: 1.5rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .status-pill {
            padding: 0.4rem 0.9rem;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-ok {
            background: rgba(22, 163, 74, 0.15);
            color: #4ade80;
            border: 1px solid rgba(34, 197, 94, 0.4);
        }
        .status-error {
            background: rgba(239, 68, 68, 0.15);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.4);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }
        th, td {
            padding: 0.75rem 0.5rem;
            text-align: left;
            font-size: 0.9rem;
        }
        th {
            border-bottom: 1px solid rgba(148, 163, 184, 0.4);
            color: #9ca3af;
            font-weight: 500;
        }
        tr:nth-child(even) td {
            background: rgba(15, 23, 42, 0.7);
        }
        .badge-ok {
            color: #4ade80;
        }
        .badge-error {
            color: #fca5a5;
        }
        .footer-info {
            margin-top: 1.5rem;
            font-size: 0.8rem;
            color: #9ca3af;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .footer-info a {
            color: #60a5fa;
            text-decoration: none;
        }
        .footer-info a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="diagnostic-container">
        <div class="diagnostic-header">
            <h1>
                <i class="fas fa-stethoscope"></i>
                <span>Diagnóstico do Sistema</span>
            </h1>
            <span class="status-pill <?php echo $allOk ? 'status-ok' : 'status-error'; ?>">
                <?php echo $allOk ? 'Ambiente OK' : 'Problemas detectados'; ?>
            </span>
        </div>
        <table>
            <thead>
                <tr>
                    <th>Verificação</th>
                    <th>Status</th>
                    <th>Detalhes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($tests as $test): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($test['label']); ?></td>
                        <td>
                            <?php if($test['status'] === 'ok'): ?>
                                <span class="badge-ok"><i class="fas fa-check-circle"></i> OK</span>
                            <?php else: ?>
                                <span class="badge-error"><i class="fas fa-circle-exclamation"></i> Erro</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($test['message']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="footer-info">
            <div>PHP <?php echo PHP_VERSION; ?></div>
            <div>Servidor: <?php echo php_sapi_name(); ?></div>
            <div><a href="?phpinfo=1" target="_blank">Abrir phpinfo()</a></div>
        </div>
    </div>
</body>
</html>
