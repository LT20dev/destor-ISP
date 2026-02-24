<?php
// includes/auth.php

session_start();

class Auth {
    private $conn;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    public function login($email, $senha, $tipo = null) {
        try {
            $query = "SELECT u.*, 
                     CASE 
                         WHEN u.tipo = 'cliente' THEN c.id 
                         WHEN u.tipo = 'tecnico' THEN t.id 
                         ELSE NULL 
                     END as perfil_id
                     FROM usuarios u
                     LEFT JOIN clientes c ON u.id = c.usuario_id AND u.tipo = 'cliente'
                     LEFT JOIN tecnicos t ON u.id = t.usuario_id AND u.tipo = 'tecnico'
                     WHERE u.email = :email AND u.status = 'ativo'";
            
            if($tipo) {
                $query .= " AND u.tipo = :tipo";
            }
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":email", $email);
            if($tipo) {
                $stmt->bindParam(":tipo", $tipo);
            }
            $stmt->execute();
            
            $user = $stmt->fetch();
            
            if($user && password_verify($senha, $user['senha'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_tipo'] = $user['tipo'];
                $_SESSION['user_nome'] = $user['nome'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['perfil_id'] = $user['perfil_id'];
                $_SESSION['login_time'] = time();
                
                // Atualizar último login
                $update = $this->conn->prepare("UPDATE usuarios SET ultimo_login = NOW() WHERE id = :id");
                $update->bindParam(":id", $user['id']);
                $update->execute();
                
                return true;
            }
            
            return false;
            
        } catch(PDOException $e) {
            error_log("Erro no login: " . $e->getMessage());
            return false;
        }
    }
    
    public function logout() {
        session_destroy();
        return true;
    }
    
    public function isLoggedIn() {
        return isset($_SESSION['user_id']) && isset($_SESSION['user_tipo']);
    }
    
    public function checkPermission($required_tipo) {
        if(!$this->isLoggedIn()) {
            return false;
        }
        
        if(is_array($required_tipo)) {
            return in_array($_SESSION['user_tipo'], $required_tipo);
        }
        
        return $_SESSION['user_tipo'] === $required_tipo;
    }
    
    public function requireLogin() {
        if(!$this->isLoggedIn()) {
            header("Location: ../index.php");
            exit();
        }
    }
    
    public function requirePermission($tipo) {
        $this->requireLogin();
        
        if(!$this->checkPermission($tipo)) {
            header("Location: ../index.php?error=acesso_negado");
            exit();
        }
    }
    
    public function getUserId() {
        return $_SESSION['user_id'] ?? null;
    }
    
    public function getUserTipo() {
        return $_SESSION['user_tipo'] ?? null;
    }
    
    public function getPerfilId() {
        return $_SESSION['perfil_id'] ?? null;
    }
}
?>