<?php
$mikrotikAutoload = __DIR__ . '/../vendor/autoload.php';
if(file_exists($mikrotikAutoload)) {
    require_once $mikrotikAutoload;
}

// config/mikrotik.php

class Mikrotik {
    private $host;
    private $user;
    private $password;
    private $port = 8728; // Porta API do Mikrotik
    private $client;
    
    public function __construct($db) {
        // Carregar configurações do banco
        $stmt = $db->prepare("SELECT chave, valor FROM configuracoes WHERE chave IN ('mikrotik_host', 'mikrotik_user', 'mikrotik_password')");
        $stmt->execute();
        $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        $this->host = $configs['mikrotik_host'] ?? '';
        $this->user = $configs['mikrotik_user'] ?? '';
        $this->password = $configs['mikrotik_password'] ?? '';
        
        if(class_exists('RouterOS\Client')) {
            try {
                $this->client = new RouterOS\Client([
                    'host' => $this->host,
                    'user' => $this->user,
                    'pass' => $this->password,
                    'port' => $this->port,
                    'timeout' => 5,
                    'socket_timeout' => 5
                ]);
            } catch(Throwable $e) {
                error_log("Erro ao conectar Mikrotik: " . $e->getMessage());
            }
        }
    }
    
    // Conectar via API
    private function connect() {
        if(!$this->client) {
            return false;
        }
        return true;
    }
    
    // Obter clientes online (PPPoE ativos)
    public function getClientesOnline() {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $activeUsers = $this->client->query('/ppp/active/print')->read();
            $result = [];
            
            if(is_array($activeUsers)) {
                foreach($activeUsers as $user) {
                    $result[] = [
                        'address' => $user['address'] ?? '',
                        'mac-address' => $user['caller-id'] ?? '',
                        'user' => $user['name'] ?? '',
                        'uptime' => $user['uptime'] ?? '',
                        'bytes-in' => $user['rx-byte'] ?? '',
                        'bytes-out' => $user['tx-byte'] ?? ''
                    ];
                }
            }
            
            return $result;
        } catch(Throwable $e) {
            error_log("Erro ao obter clientes online: " . $e->getMessage());
            return [];
        }
    }
    
    // Obter todos os usuários PPPoE
    public function getPPPoEUsers() {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $pppoeUsers = $this->client->query('/ppp/secret/print')->read();
            return $pppoeUsers;
        } catch(Throwable $e) {
            error_log("Erro ao obter usuários PPPoE: " . $e->getMessage());
            return [];
        }
    }
    
    // Bloquear cliente
    public function bloquearCliente($username) {
        if(!$this->connect()) {
            return false;
        }
        
        try {
            // Buscar secret pelo nome
            $secrets = $this->client->query(
                (new \RouterOS\Query('/ppp/secret/print'))
                    ->where('name', $username)
            )->read();
            
            if(is_array($secrets) && count($secrets) > 0 && isset($secrets[0]['.id'])) {
                $secretId = $secrets[0]['.id'];
                
                // Desabilitar secret
                $this->client->query(
                    (new \RouterOS\Query('/ppp/secret/set'))
                        ->equal('.id', $secretId)
                        ->equal('disabled', 'yes')
                )->read();
            }
            
            // Derrubar sessões ativas deste usuário
            $actives = $this->client->query(
            
                (new \RouterOS\Query('/ppp/active/print'))
                    ->where('name', $username)
            )->read();
            
            if(is_array($actives)) {
                foreach($actives as $active) {
                    if(isset($active['.id'])) {
                        $this->client->query(
                            (new \RouterOS\Query('/ppp/active/remove'))
                                ->equal('.id', $active['.id'])
                        )->read();
                    }
                }
            }
            
            return true;
        } catch(Throwable $e) {
            error_log("Erro ao bloquear cliente: " . $e->getMessage());
            return false;
        }
    }
    
    // Desbloquear cliente
    public function desbloquearCliente($username) {
        if(!$this->connect()) {
            return false;
        }
        
        try {
            // Buscar secret pelo nome
            $secrets = $this->client->query(
                (new \RouterOS\Query('/ppp/secret/print'))
                    ->where('name', $username)
            )->read();
            
            if(is_array($secrets) && count($secrets) > 0 && isset($secrets[0]['.id'])) {
                $secretId = $secrets[0]['.id'];
                
                // Habilitar secret
                $this->client->query(
                    (new \RouterOS\Query('/ppp/secret/set'))
                        ->equal('.id', $secretId)
                        ->equal('disabled', 'no')
                )->read();
            }
            
            return true;
        } catch(Throwable $e) {
            error_log("Erro ao desbloquear cliente: " . $e->getMessage());
            return false;
        }
    }
    
    // Criar usuário PPPoE
    public function criarUsuarioPPPoE($username, $password, $profile = 'default') {
        if(!$this->connect()) {
            return false;
        }
        
        try {
            $this->client->query('/ppp/secret/add')
                ->equal('name', $username)
                ->equal('password', $password)
                ->equal('profile', $profile)
                ->exec();
            return true;
        } catch(Throwable $e) {
            error_log("Erro ao criar usuário PPPoE: " . $e->getMessage());
            return false;
        }
    }
    
    // Obter estatísticas de tráfego
    public function getTrafficStats() {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $interfaces = $this->client->query('/interface/print')->read();
            $traffic = [];
            
            foreach($interfaces as $interface) {
                if(isset($interface['name']) && isset($interface['tx-byte']) && isset($interface['rx-byte'])) {
                    $traffic[] = [
                        'name' => $interface['name'],
                        'tx' => $interface['tx-byte'],
                        'rx' => $interface['rx-byte']
                    ];
                }
            }
            
            return $traffic;
        } catch(Throwable $e) {
            error_log("Erro ao obter estatísticas: " . $e->getMessage());
            return [];
        }
    }
    
    // Monitoramento em tempo real
    public function getRealTimeStats() {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $resource = $this->client->query('/system/resource/print')->read();
            $memory = $this->client->query('/system/resource/memory/print')->read();
            $disk = $this->client->query('/system/resource/storage/print')->read();
            
            return [
                'cpu' => $resource[0]['cpu-load'] ?? 0,
                'version' => $resource[0]['version'] ?? '',
                'board' => $resource[0]['board-name'] ?? '',
                'uptime' => $resource[0]['uptime'] ?? '',
                'memory' => [
                    'total' => $memory[0]['total'] ?? 0,
                    'used' => $memory[0]['used'] ?? 0
                ],
                'disk' => [
                    'total' => $disk[0]['total'] ?? 0,
                    'used' => $disk[0]['used'] ?? 0
                ]
            ];
        } catch(Throwable $e) {
            error_log("Erro ao obter monitoramento: " . $e->getMessage());
            return [];
        }
    }
    
    // Obter DHCP Leases
    public function getDHCPLeases() {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $leases = $this->client->query('/ip/dhcp-server/lease/print')->read();
            return $leases;
        } catch(Throwable $e) {
            error_log("Erro ao obter DHCP leases: " . $e->getMessage());
            return [];
        }
    }
    
    // Atualizar monitoramento no banco
    public function atualizarMonitoramento($db, $onlineUsers = null) {
        if($onlineUsers === null) {
            $onlineUsers = $this->getClientesOnline();
        }
        
        if(!is_array($onlineUsers) || count($onlineUsers) === 0) {
            return;
        }
        
        foreach($onlineUsers as $user) {
            $mac = $user['mac-address'] ?? '';
            $ip = $user['address'] ?? '';
            
            // Verificar se já existe no banco
            $stmt = $db->prepare("SELECT id FROM monitoramento_mikrotik WHERE mac = :mac");
            $stmt->bindParam(':mac', $mac);
            $stmt->execute();
            $monitor = $stmt->fetch();
            
            if($monitor) {
                // Atualizar
                $update = $db->prepare("
                    UPDATE monitoramento_mikrotik 
                    SET status = 'online', ip = :ip, ultima_atualizacao = NOW() 
                    WHERE mac = :mac
                ");
                $update->bindParam(':ip', $ip);
                $update->bindParam(':mac', $mac);
                $update->execute();
            } else {
                // Inserir novo
                $insert = $db->prepare("
                    INSERT INTO monitoramento_mikrotik (mac, ip, status) 
                    VALUES (:mac, :ip, 'online')
                ");
                $insert->bindParam(':mac', $mac);
                $insert->bindParam(':ip', $ip);
                $insert->execute();
            }
        }
        
        // Marcar offline os que não estão na lista
        $db->exec("
            UPDATE monitoramento_mikrotik 
            SET status = 'offline' 
            WHERE ultima_atualizacao < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ");
    }
    
    public function getLogs($limit = 200) {
        if(!$this->connect()) {
            return [];
        }
        
        try {
            $logs = $this->client->query('/log/print')->read();
            if(!is_array($logs)) {
                return [];
            }
            if($limit > 0 && count($logs) > $limit) {
                $logs = array_slice($logs, -$limit);
            }
            return $logs;
        } catch(Throwable $e) {
            error_log("Erro ao obter logs do Mikrotik: " . $e->getMessage());
            return [];
        }
    }
}
?>
