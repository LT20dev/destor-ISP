<?php
// includes/header.php

require_once 'auth.php';

if(!isset($auth)) {
    require_once 'config/database.php';
    $db = (new Database())->getConnection();
    $auth = new Auth($db);
}

$user_nome = $_SESSION['user_nome'] ?? 'Usuário';
$user_tipo = $_SESSION['user_tipo'] ?? 'visitante';
?>

<header class="header">
    <div class="header-container">
        <div class="header-left">
            <button class="menu-toggle" id="menuToggle">
                <i class="fas fa-bars"></i>
            </button>
            <div class="logo">
                <i class="fas fa-wifi"></i>
                <span>Provedor LT20</span>
            </div>
        </div>
        
        <nav class="nav-links" id="navLinks">
            <?php if($auth->checkPermission('admin')): ?>
                <a href="dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                    <i class="fas fa-home"></i> <span>Dashboard</span>
                </a>
                <a href="clientes.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'clientes.php' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> <span>Clientes</span>
                </a>
                <a href="tecnicos.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'tecnicos.php' ? 'active' : ''; ?>">
                    <i class="fas fa-user-cog"></i> <span>Técnicos</span>
                </a>
                <a href="financeiro.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'financeiro.php' ? 'active' : ''; ?>">
                    <i class="fas fa-money-bill-wave"></i> <span>Financeiro</span>
                </a>
                <a href="monitoramento.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'monitoramento.php' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-line"></i> <span>Monitoramento</span>
                </a>
                <a href="estoque.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'estoque.php' ? 'active' : ''; ?>">
                    <i class="fas fa-boxes"></i> <span>Estoque</span>
                </a>
                <a href="mensagens.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'mensagens.php' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope"></i> <span>Mensagens</span>
                </a>
                <a href="perfil.php">
                    <i class="fas fa-user"></i> <span>Meu Perfil</span>
                </a>
                <a href="config.php">
                    <i class="fas fa-cog"></i> <span>Configurações</span>
                </a>
            <?php elseif($auth->checkPermission('tecnico')): ?>
                <a href="dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                    <i class="fas fa-home"></i> <span>Dashboard</span>
                </a>
                <a href="ordens_servico.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'ordens_servico.php' ? 'active' : ''; ?>">
                    <i class="fas fa-tasks"></i> <span>Ordens de Serviço</span>
                </a>
                <a href="materiais.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'materiais.php' ? 'active' : ''; ?>">
                    <i class="fas fa-box"></i> <span>Materiais</span>
                </a>
                <a href="perfil.php">
                    <i class="fas fa-user"></i> <span>Meu Perfil</span>
                </a>
            <?php elseif($auth->checkPermission('cliente')): ?>
                <a href="dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                    <i class="fas fa-home"></i> <span>Início</span>
                </a>
                <a href="faturas.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'faturas.php' ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice-dollar"></i> <span>Faturas</span>
                </a>
                <a href="chamados.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'chamados.php' ? 'active' : ''; ?>">
                    <i class="fas fa-headset"></i> <span>Suporte</span>
                </a>
                <a href="planos.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'planos.php' ? 'active' : ''; ?>">
                    <i class="fas fa-layer-group"></i> <span>Planos</span>
                </a>
                <a href="perfil.php">
                    <i class="fas fa-user"></i> <span>Meu Perfil</span>
                </a>
            <?php endif; ?>
        </nav>
        
        <div class="header-right">
            <div class="user-menu">
                <div class="user-avatar"><?php echo strtoupper(substr($user_nome, 0, 1)); ?></div>
                <div class="dropdown-menu">
                    <div class="dropdown-header">
                        <strong><?php echo $user_nome; ?></strong><br>
                        <small><?php echo ucfirst($user_tipo); ?></small>
                    </div>
                    <a href="perfil.php" class="dropdown-item">
                        <i class="fas fa-user"></i> Meu Perfil
                    </a>
                    <?php if($auth->checkPermission('admin')): ?>
                    <a href="config.php" class="dropdown-item">
                        <i class="fas fa-cog"></i> Configurações
                    </a>
                    <?php endif; ?>
                    <div class="dropdown-divider"></div>
                    <a href="../logout.php" class="dropdown-item">
                        <i class="fas fa-sign-out-alt"></i> Sair
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
// Menu Toggle para Mobile
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');
    const navLinks = document.getElementById('navLinks');
    
    if(menuToggle && navLinks) {
        menuToggle.addEventListener('click', function() {
            navLinks.classList.toggle('active');
            const icon = this.querySelector('i');
            if(navLinks.classList.contains('active')) {
                icon.classList.remove('fa-bars');
                icon.classList.add('fa-times');
            } else {
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
            }
        });
        
        // Fechar menu ao clicar em um link (mobile)
        const links = navLinks.querySelectorAll('a');
        links.forEach(link => {
            link.addEventListener('click', function() {
                navLinks.classList.remove('active');
                const icon = menuToggle.querySelector('i');
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
            });
        });
        
        // Fechar menu ao clicar fora
        document.addEventListener('click', function(event) {
            if(!navLinks.contains(event.target) && !menuToggle.contains(event.target)) {
                navLinks.classList.remove('active');
                const icon = menuToggle.querySelector('i');
                icon.classList.remove('fa-times');
                icon.classList.add('fa-bars');
            }
        });
        
        // Dropdown menu
        const userMenu = document.querySelector('.user-menu');
        const dropdownMenu = document.querySelector('.dropdown-menu');
        
        if(userMenu && dropdownMenu) {
            userMenu.addEventListener('click', function(e) {
                e.stopPropagation();
                dropdownMenu.style.display = dropdownMenu.style.display === 'block' ? 'none' : 'block';
            });
            
            // Fechar dropdown ao clicar fora
            document.addEventListener('click', function(e) {
                if(!userMenu.contains(e.target)) {
                    dropdownMenu.style.display = 'none';
                }
            });
        }
    }
});
</script>