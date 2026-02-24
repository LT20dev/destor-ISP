<?php
// config/asaas.php

class Asaas {
    private $api_key;
    private $base_url = 'https://www.asaas.com/api/v3/';
    
    public function __construct($db) {
        // Carregar API key do banco
        $stmt = $db->prepare("SELECT valor FROM configuracoes WHERE chave = 'asaas_api_key'");
        $stmt->execute();
        $config = $stmt->fetch();
        $this->api_key = $config['valor'] ?? '';
    }
    
    // Função para fazer requisições à API
    private function request($endpoint, $method = 'GET', $data = []) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->base_url . $endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        
        $headers = [
            'access_token: ' . $this->api_key,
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
            error_log("Erro Asaas ($http_code): " . $response);
            return false;
        }
    }
    
    // Criar cobrança
    public function criarCobranca($cliente_id, $valor, $descricao, $vencimento) {
        $data = [
            'billingType' => 'BOLETO',
            'customer' => $cliente_id,
            'value' => $valor,
            'dueDate' => $vencimento,
            'description' => $descricao,
            'externalReference' => 'FATURA_' . time()
        ];
        
        $response = $this->request('payments', 'POST', $data);
        
        if($response) {
            return [
                'id' => $response['id'],
                'boletoUrl' => $response['boletoUrl'],
                'codigoBarras' => $response['boletoBarcode'] ?? ''
            ];
        }
        
        return false;
    }
    
    // Buscar cliente
    public function buscarCliente($cpf) {
        $response = $this->request('customers?cpfCnpj=' . $cpf);
        
        if($response && isset($response['data']) && count($response['data']) > 0) {
            return $response['data'][0];
        }
        
        return false;
    }
    
    // Criar cliente
    public function criarCliente($nome, $cpf, $email, $telefone, $endereco, $numero, $bairro, $cidade, $estado, $cep) {
        $data = [
            'name' => $nome,
            'cpfCnpj' => $cpf,
            'email' => $email,
            'phone' => $telefone,
            'address' => $endereco,
            'addressNumber' => $numero,
            'province' => $bairro,
            'city' => $cidade,
            'state' => $estado,
            'postalCode' => $cep
        ];
        
        $response = $this->request('customers', 'POST', $data);
        
        if($response) {
            return $response['id'];
        }
        
        return false;
    }
    
    // Verificar pagamento
    public function verificarPagamento($payment_id) {
        $response = $this->request('payments/' . $payment_id);
        
        if($response) {
            return [
                'status' => $response['status'],
                'valor' => $response['value'],
                'dataPagamento' => $response['paymentDate'] ?? null
            ];
        }
        
        return false;
    }
    
    // Listar pagamentos
    public function listarPagamentos($cliente_id = null, $status = null) {
        $endpoint = 'payments?';
        
        if($cliente_id) {
            $endpoint .= 'customer=' . $cliente_id . '&';
        }
        
        if($status) {
            $endpoint .= 'status=' . $status;
        }
        
        $response = $this->request($endpoint);
        
        if($response && isset($response['data'])) {
            return $response['data'];
        }
        
        return [];
    }
    
    // Cancelar cobrança
    public function cancelarCobranca($payment_id) {
        $response = $this->request('payments/' . $payment_id . '/cancel', 'POST');
        
        return $response !== false;
    }
}
?>