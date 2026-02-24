<?php
// config/whatsapp.php

class WhatsApp {
    private $token;
    private $phone_id;
    private $api_url = 'https://graph.facebook.com/v18.0/';
    
    public function __construct($db) {
        // Carregar configurações do banco
        $stmt = $db->prepare("SELECT chave, valor FROM configuracoes WHERE chave IN ('whatsapp_token', 'whatsapp_phone_id')");
        $stmt->execute();
        $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        $this->token = $configs['whatsapp_token'] ?? '';
        $this->phone_id = $configs['whatsapp_phone_id'] ?? '';
    }
    
    // Enviar mensagem de texto
    public function enviarMensagem($telefone, $mensagem) {
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $this->formatarTelefone($telefone),
            'type' => 'text',
            'text' => [
                'body' => $mensagem
            ]
        ];
        
        return $this->request($this->phone_id . '/messages', 'POST', $data);
    }
    
    // Enviar mensagem com template
    public function enviarTemplate($telefone, $template_name, $language = 'pt_BR', $params = []) {
        $components = [];
        
        if(!empty($params)) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(function($param) {
                    return [
                        'type' => 'text',
                        'text' => $param
                    ];
                }, $params)
            ];
        }
        
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $this->formatarTelefone($telefone),
            'type' => 'template',
            'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => $components
            ]
        ];
        
        return $this->request($this->phone_id . '/messages', 'POST', $data);
    }
    
    // Enviar mensagem com imagem
    public function enviarImagem($telefone, $url_imagem, $caption = '') {
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $this->formatarTelefone($telefone),
            'type' => 'image',
            'image' => [
                'link' => $url_imagem
            ]
        ];
        
        if($caption) {
            $data['image']['caption'] = $caption;
        }
        
        return $this->request($this->phone_id . '/messages', 'POST', $data);
    }
    
    // Enviar mensagem com documento (PDF)
    public function enviarDocumento($telefone, $url_documento, $nome_documento = 'documento.pdf') {
        $data = [
            'messaging_product' => 'whatsapp',
            'to' => $this->formatarTelefone($telefone),
            'type' => 'document',
            'document' => [
                'link' => $url_documento,
                'filename' => $nome_documento
            ]
        ];
        
        return $this->request($this->phone_id . '/messages', 'POST', $data);
    }
    
    // Função para fazer requisições à API
    private function request($endpoint, $method = 'POST', $data = []) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->api_url . $endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        
        $headers = [
            'Authorization: Bearer ' . $this->token,
            'Content-Type: application/json'
        ];
        
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        if(!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if($http_code == 200 || $http_code == 201) {
            return [
                'success' => true,
                'message_id' => $result['messages'][0]['id'] ?? null
            ];
        } else {
            error_log("Erro WhatsApp ($http_code): " . $response);
            return [
                'success' => false,
                'error' => $result['error']['message'] ?? 'Erro desconhecido'
            ];
        }
    }
    
    // Formatar telefone para padrão internacional
    private function formatarTelefone($telefone) {
        // Remover caracteres não numéricos
        $telefone = preg_replace('/[^0-9]/', '', $telefone);
        
        // Adicionar código do país se necessário (Brasil = 55)
        if(strlen($telefone) == 11) { // DDD + número
            $telefone = '55' . $telefone;
        } elseif(strlen($telefone) == 10) { // Sem 9
            $telefone = '55' . substr($telefone, 0, 2) . '9' . substr($telefone, 2);
        }
        
        return $telefone;
    }
    
    // Enviar mensagem em massa
    public function enviarMensagemEmMassa($telefones, $mensagem, $delay = 1) {
        $resultados = [];
        
        foreach($telefones as $telefone) {
            $resultado = $this->enviarMensagem($telefone, $mensagem);
            $resultados[] = [
                'telefone' => $telefone,
                'status' => $resultado['success'] ? 'enviado' : 'falha',
                'mensagem_id' => $resultado['message_id'] ?? null
            ];
            
            // Delay entre mensagens para evitar bloqueio
            if($delay > 0) {
                sleep($delay);
            }
        }
        
        return $resultados;
    }
}
?>