// assets/js/header.js

document.addEventListener('DOMContentLoaded', function() {
    // Fechar dropdown ao clicar fora
    document.addEventListener('click', function(event) {
        const dropdowns = document.querySelectorAll('.dropdown-menu');
        const userMenus = document.querySelectorAll('.user-menu');
        
        dropdowns.forEach((dropdown, index) => {
            if (!userMenus[index].contains(event.target)) {
                dropdown.style.display = 'none';
            }
        });
    });
    
    // Toggle menu mobile
    const menuToggle = document.querySelector('.menu-toggle');
    const navLinks = document.querySelector('.nav-links');
    
    if(menuToggle && navLinks) {
        menuToggle.addEventListener('click', function() {
            navLinks.classList.toggle('active');
            this.innerHTML = navLinks.classList.contains('active') ? 
                '<i class="fas fa-times"></i>' : '<i class="fas fa-bars"></i>';
        });
    }
    
    // Fechar menu mobile ao clicar em um link
    document.querySelectorAll('.nav-links a').forEach(link => {
        link.addEventListener('click', function() {
            navLinks.classList.remove('active');
            if(menuToggle) {
                menuToggle.innerHTML = '<i class="fas fa-bars"></i>';
            }
        });
    });
});