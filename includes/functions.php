<?php
// includes/functions.php

// Formatar moeda
function formatarMoeda($valor) {
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

// Formatar data
function formatarData($data, $formato = 'd/m/Y') {
    if(!$data || $data == '0000-00-00') {
        return '-';
    }
    return date($formato, strtotime($data));
}

// Formatar telefone
function formatarTelefone($telefone) {
    $telefone = preg_replace('/[^0-9]/', '', $telefone);
    
    if(strlen($telefone) == 11) {
        return '(' . substr($telefone, 0, 2) . ') ' . 
               substr($telefone, 2, 1) . ' ' . 
               substr($telefone, 3, 4) . '-' . 
               substr($telefone, 7, 4);
    }
    
    return $telefone;
}

// Formatar CPF
function formatarCPF($cpf) {
    $cpf = preg_replace('/[^0-9]/', '', $cpf);
    
    if(strlen($cpf) === 11) {
        return substr($cpf, 0, 3) . '.' . 
               substr($cpf, 3, 3) . '.' . 
               substr($cpf, 6, 3) . '-' . 
               substr($cpf, 9, 2);
    }
    
    return $cpf;
}

// Gerar senha aleatória
function gerarSenha($tamanho = 8) {
    $caracteres = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $senha = '';
    
    for($i = 0; $i < $tamanho; $i++) {
        $senha .= $caracteres[rand(0, strlen($caracteres) - 1)];
    }
    
    return $senha;
}

// Validar CPF
function validarCPF($cpf) {
    $cpf = preg_replace('/[^0-9]/', '', $cpf);
    
    if(strlen($cpf) != 11 || preg_match('/(\d)\1{10}/', $cpf)) {
        return false;
    }
    
    for($i = 9; $i < 11; $i++) {
        $soma = 0;
        for($j = 0; $j < $i; $j++) {
            $soma += $cpf[$j] * (($i + 1) - $j);
        }
        $resto = $soma % 11;
        $digito = $resto < 2 ? 0 : 11 - $resto;
        
        if($cpf[$i] != $digito) {
            return false;
        }
    }
    
    return true;
}

// Upload de arquivo
function uploadArquivo($file, $diretorio, $tipos_permitidos = ['jpg', 'jpeg', 'png', 'pdf']) {
    if(!isset($file) || $file['error'] != UPLOAD_ERR_OK) {
        return false;
    }
    
    $extensao = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if(!in_array($extensao, $tipos_permitidos)) {
        return false;
    }
    
    $nome_arquivo = uniqid() . '.' . $extensao;
    $caminho = $diretorio . '/' . $nome_arquivo;
    
    if(move_uploaded_file($file['tmp_name'], $caminho)) {
        return $nome_arquivo;
    }
    
    return false;
}

// Gerar PDF
function gerarPDF($html, $nome_arquivo) {
    require_once '../vendor/autoload.php';
    
    $mpdf = new \Mpdf\Mpdf();
    $mpdf->WriteHTML($html);
    $mpdf->Output($nome_arquivo, 'D'); // D = Download
}

// Enviar notificação push
function enviarPush($token, $titulo, $mensagem, $dados = []) {
    $data = [
        'to' => $token,
        'notification' => [
            'title' => $titulo,
            'body' => $mensagem
        ],
        'data' => $dados
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    
    $headers = [
        'Authorization: key=' . FIREBASE_SERVER_KEY,
        'Content-Type: application/json'
    ];
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

// Calcular idade
function calcularIdade($data_nascimento) {
    $nascimento = new DateTime($data_nascimento);
    $hoje = new DateTime();
    $idade = $hoje->diff($nascimento);
    
    return $idade->y;
}

// Sanitizar entrada
function sanitizar($data) {
    if(is_array($data)) {
        return array_map('sanitizar', $data);
    }
    
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Gerar token CSRF
function gerarCSRFToken() {
    if(!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    
    return $_SESSION['csrf_token'];
}

// Verificar token CSRF
function verificarCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>