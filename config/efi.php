<?php
// config/efi.php

class EfiBank {
    private $client_id;
    private $client_secret;
    private $sandbox = true; // Mudar para false em produção
    private $base_url;
    private $access_token;
    
    public function __construct($db) {
        // Carregar credenciais do banco
        $stmt = $db->prepare("SELECT chave, valor FROM configuracoes WHERE chave IN ('efi_client_id', 'efi_client_secret')");
        $stmt->execute();
        $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        $this->client_id = $configs['efi_client_id'] ?? '';
        $this->client_secret = $configs['efi_client_secret'] ?? '';
        
        $this->base_url = $this->sandbox ? 
            'https://sandbox.api.efipay.com.br' : 
            'https://api.efipay.com.br';
        
        $this->getAccessToken();
    }
    
    // Obter Access Token
    private function getAccessToken() {
        $credentials = base64_encode($this->client_id . ':' . $this->client_secret);
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->base_url . '/v1/oauth/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, 'grant_type=client_credentials');
        
        $headers = [
            'Authorization: Basic ' . $credentials,
            'Content-Type: application/x-www-form-urlencoded'
        ];
        
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        $data = json_decode($response, true);
        
        if(isset($data['access_token'])) {
            $this->access_token = $data['access_token'];
            return true;
        }
        
        return false;
    }
    
    // Função para fazer requisições à API
    private function request($endpoint, $method = 'GET', $data = []) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->base_url . $endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        
        $headers = [
            'Authorization: Bearer ' . $this->access_token,
            'Content-Type: application/json'
        ];
        
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        if(!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if($http_code == 200 || $http_code == 201) {
            return json_decode($response, true);
        } else {
            error_log("Erro Efí Bank ($http_code): " . $response);
            return false;
        }
    }
    
    // Criar cobrança imediata (Pix/Boleto)
    public function criarCobranca($cpf, $nome, $valor, $descricao, $vencimento = null) {
        $data = [
            'calendario' => [
                'expiracao' => 3600 * 24 * 5 // 5 dias
            ],
            'devedor' => [
                'cpf' => $cpf,
                'nome' => $nome
            ],
            'valor' => [
                'original' => number_format($valor, 2, '.', '')
            ],
            'chave' => $this->client_id, // Chave Pix do recebedor
            'solicitacaoPagador' => $descricao,
            'infoAdicionais' => [
                [
                    'nome' => 'Serviço',
                    'valor' => $descricao
                ]
            ]
        ];
        
        // Se for boleto, usar endpoint diferente
        $response = $this->request('/v2/cob', 'POST', $data);
        
        if($response) {
            return [
                'txid' => $response['txid'],
                'pixCopiaECola' => $response['pixCopiaECola'] ?? '',
                'linkVisualizacao' => $response['linkVisualizacao'] ?? ''
            ];
        }
        
        return false;
    }
    
    // Gerar boleto bancário
    public function gerarBoleto($cpf, $nome, $valor, $descricao, $vencimento) {
        $data = [
            'pagador' => [
                'cpf' => $cpf,
                'nome' => $nome
            ],
            'valor' => [
                'original' => number_format($valor, 2, '.', '')
            ],
            'dataVencimento' => $vencimento,
            'descricao' => $descricao
        ];
        
        $response = $this->request('/v1/boletos', 'POST', $data);
        
        if($response) {
            return [
                'nossoNumero' => $response['nossoNumero'],
                'boletoUrl' => $response['boletoUrl'],
                'codigoBarras' => $response['codigoBarras'] ?? ''
            ];
        }
        
        return false;
    }
    
    // Consultar status do pagamento
    public function consultarPagamento($txid) {
        $response = $this->request('/v2/cob/' . $txid);
        
        if($response) {
            return [
                'status' => $response['status'],
                'valor' => $response['valor']['original'],
                'horaCriacao' => $response['horaCriacao']
            ];
        }
        
        return false;
    }
    
    // Listar cobranças
    public function listarCobrancas($inicio = null, $fim = null) {
        $endpoint = '/v2/cob';
        
        if($inicio && $fim) {
            $endpoint .= '?inicio=' . $inicio . '&fim=' . $fim;
        }
        
        $response = $this->request($endpoint);
        
        if($response && isset($response['cobrancas'])) {
            return $response['cobrancas'];
        }
        
        return [];
    }
}
?>