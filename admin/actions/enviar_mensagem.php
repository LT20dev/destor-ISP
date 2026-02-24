<?php
// admin/actions/enviar_mensagem.php

require_once '../../config/database.php';
require_once '../../config/whatsapp.php';
require_once '../../config/email.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

$db = (new Database())->getConnection();
$auth = new Auth($db);
$auth->requirePermission('admin');

$whatsapp = new WhatsApp($db);
$email = new Email($db);

$tipo = $_POST['tipo'] ?? '';
$destinatarios = $_POST['destinatarios'] ?? '';
$assunto = $_POST['assunto'] ?? '';
$mensagem = $_POST['mensagem'] ?? '';

if(empty($mensagem)) {
    echo json_encode(['success' => false, 'error' => 'Mensagem não pode estar vazia']);
    exit();
}

try {
    $db->beginTransaction();
    
    $enviadas = 0;
    $falhas = 0;
    
    // Processar destinatários
    if($destinatarios == 'todos') {
        $stmt = $db->query("SELECT id, nome, email, telefone FROM usuarios WHERE status = 'ativo'");
        $destinos = $stmt->fetchAll();
    } elseif($destinatarios == 'clientes_ativos') {
        $stmt = $db->query("SELECT u.id, c.nome, u.email, c.telefone FROM clientes c JOIN usuarios u ON c.usuario_id = u.id WHERE c.status = 'ativo'");
        $destinos = $stmt->fetchAll();
    } elseif($destinatarios == 'clientes_atrasados') {
        $stmt = $db->query("
            SELECT u.id, c.nome, u.email, c.telefone 
            FROM clientes c 
            JOIN usuarios u ON c.usuario_id = u.id 
            JOIN faturas f ON c.id = f.cliente_id 
            WHERE f.status = 'vencido' 
            GROUP BY c.id
        ");
        $destinos = $stmt->fetchAll();
    } elseif($destinatarios == 'tecnicos') {
        $stmt = $db->query("SELECT u.id, t.nome, u.email, t.telefone FROM tecnicos t JOIN usuarios u ON t.usuario_id = u.id WHERE t.status = 'ativo'");
        $destinos = $stmt->fetchAll();
    } else {
        // Destinatários específicos (IDs separados por vírgula)
        $ids = explode(',', $destinatarios);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("
            SELECT id, nome, email, telefone 
            FROM usuarios 
            WHERE id IN ($placeholders) AND status = 'ativo'
        ");
        $stmt->execute($ids);
        $destinos = $stmt->fetchAll();
    }
    
    // Enviar mensagens
    foreach($destinos as $destino) {
        try {
            if($tipo == 'whatsapp') {
                $resultado = $whatsapp->enviarMensagem($destino['telefone'], $mensagem);
                $status = $resultado['success'] ? 'enviada' : 'falha';
            } elseif($tipo == 'email') {
                $resultado = $email->enviar($destino['email'], $assunto, $mensagem, $destino['nome']);
                $status = $resultado['success'] ? 'enviada' : 'falha';
            } else {
                // Mensagem interna
                $stmt = $db->prepare("
                    INSERT INTO mensagens (remetente_id, destinatario_id, tipo, assunto, mensagem, status) 
                    VALUES (:remetente, :destinatario, 'sistema', :assunto, :mensagem, 'enviada')
                ");
                $stmt->bindParam(':remetente', $_SESSION['user_id']);
                $stmt->bindParam(':destinatario', $destino['id']);
                $stmt->bindParam(':assunto', $assunto);
                $stmt->bindParam(':mensagem', $mensagem);
                $stmt->execute();
                $status = 'enviada';
            }
            
            if($status == 'enviada') {
                $enviadas++;
            } else {
                $falhas++;
            }
            
        } catch(Exception $e) {
            $falhas++;
            error_log("Erro ao enviar mensagem para {$destino['nome']}: " . $e->getMessage());
        }
    }
    
    $db->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Mensagens enviadas com sucesso',
        'enviadas' => $enviadas,
        'falhas' => $falhas
    ]);
    
} catch(Exception $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>