<?php
// config/email.php

class Email {
    private $smtp_host;
    private $smtp_port;
    private $smtp_user;
    private $smtp_pass;
    private $from_email;
    private $from_name;
    
    public function __construct($db) {
        // Carregar configurações do banco
        $stmt = $db->prepare("
            SELECT chave, valor FROM configuracoes 
            WHERE chave IN ('email_smtp_host', 'email_smtp_port', 'email_username', 'email_password')
        ");
        $stmt->execute();
        $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        $this->smtp_host = $configs['email_smtp_host'] ?? 'smtp.gmail.com';
        $this->smtp_port = $configs['email_smtp_port'] ?? 587;
        $this->smtp_user = $configs['email_username'] ?? '';
        $this->smtp_pass = $configs['email_password'] ?? '';
        $this->from_email = $configs['email_username'] ?? '';
        $this->from_name = 'Provedor Gestor';
    }
    
    // Enviar email simples
    public function enviar($para, $assunto, $mensagem, $nome_destinatario = '') {
        require_once '../vendor/autoload.php'; // PHPMailer
        
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        
        try {
            // Configuração do servidor
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_user;
            $mail->Password = $this->smtp_pass;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->smtp_port;
            
            // Remetente
            $mail->setFrom($this->from_email, $this->from_name);
            
            // Destinatário
            $mail->addAddress($para, $nome_destinatario);
            
            // Conteúdo
            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $this->montarTemplate($mensagem);
            $mail->AltBody = strip_tags($mensagem);
            
            $mail->send();
            
            return [
                'success' => true,
                'message' => 'Email enviado com sucesso'
            ];
            
        } catch(Exception $e) {
            error_log("Erro ao enviar email: " . $mail->ErrorInfo);
            
            return [
                'success' => false,
                'error' => $mail->ErrorInfo
            ];
        }
    }
    
    // Enviar email em massa
    public function enviarEmMassa($destinatarios, $assunto, $mensagem) {
        $resultados = [];
        
        foreach($destinatarios as $destinatario) {
            $resultado = $this->enviar(
                $destinatario['email'],
                $assunto,
                $mensagem,
                $destinatario['nome'] ?? ''
            );
            
            $resultados[] = [
                'email' => $destinatario['email'],
                'status' => $resultado['success'] ? 'enviado' : 'falha',
                'error' => $resultado['error'] ?? null
            ];
        }
        
        return $resultados;
    }
    
    // Enviar com anexo
    public function enviarComAnexo($para, $assunto, $mensagem, $anexos = [], $nome_destinatario = '') {
        require_once '../vendor/autoload.php';
        
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        
        try {
            // Configuração do servidor
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_user;
            $mail->Password = $this->smtp_pass;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->smtp_port;
            
            // Remetente
            $mail->setFrom($this->from_email, $this->from_name);
            
            // Destinatário
            $mail->addAddress($para, $nome_destinatario);
            
            // Anexos
            foreach($anexos as $anexo) {
                $mail->addAttachment($anexo['path'], $anexo['name'] ?? null);
            }
            
            // Conteúdo
            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $this->montarTemplate($mensagem);
            $mail->AltBody = strip_tags($mensagem);
            
            $mail->send();
            
            return [
                'success' => true,
                'message' => 'Email enviado com sucesso'
            ];
            
        } catch(Exception $e) {
            error_log("Erro ao enviar email: " . $mail->ErrorInfo);
            
            return [
                'success' => false,
                'error' => $mail->ErrorInfo
            ];
        }
    }
    
    // Montar template HTML
    private function montarTemplate($conteudo) {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                .header h1 { margin: 0; font-size: 28px; }
                .content { background: #fff; padding: 30px; border-radius: 0 0 10px 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                .footer { text-align: center; margin-top: 20px; color: #999; font-size: 12px; }
                .btn { display: inline-block; background: #667eea; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; margin: 10px 0; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>Provedor Gestor</h1>
                </div>
                <div class="content">
                    ' . $conteudo . '
                </div>
                <div class="footer">
                    <p>&copy; 2026 Provedor Gestor. Todos os direitos reservados.</p>
                </div>
            </div>
        </body>
        </html>
        ';
    }
}
?>