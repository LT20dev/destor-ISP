<?php
// includes/footer.php
?>

<footer class="footer">
    <div class="footer-container">
        <div class="footer-content">
            <div class="footer-section">
                <h4>Provedor LT20</h4>
                <p>Sistema completo de gestão para provedores de internet</p>
            </div>
            
            <div class="footer-section">
                <h4>Versão</h4>
                <p>v1.0.0</p>
            </div>
            
            <div class="footer-section">
                <h4>© 2026</h4>
                <p>Todos os direitos reservados</p>
            </div>
        </div>
        
        <div class="footer-bottom">
            <p>Desenvolvido com ❤️ para provedores de internet</p>
        </div>
    </div>
</footer>

</body>
</html>

<style>
/* Footer Styles */
.footer {
    background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
    color: #f9fafb;
    padding: 2rem 0;
    margin-top: auto;
    width: 100%;
}

.footer-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 1.5rem;
}

.footer-content {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 2rem;
    padding-bottom: 2rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.footer-section h4 {
    font-size: 1.1rem;
    margin-bottom: 1rem;
    color: #fff;
    font-weight: 600;
}

.footer-section p {
    color: #d1d5db;
    line-height: 1.6;
    margin: 0;
    font-size: 0.95rem;
}

.footer-bottom {
    text-align: center;
    padding-top: 1.5rem;
    margin-top: 1.5rem;
}

.footer-bottom p {
    color: #9ca3af;
    margin: 0;
    font-size: 0.9rem;
}

/* Garantir que o footer fique no rodapé */
html, body {
    height: 100%;
    min-height: 100%;
}

body {
    display: flex;
    flex-direction: column;
}

.container {
    flex: 1 0 auto;
}

.footer {
    flex-shrink: 0;
}

/* Versão mobile */
@media (max-width: 768px) {
    .footer-content {
        grid-template-columns: 1fr;
        text-align: center;
    }
    
    .footer-section {
        margin-bottom: 1.5rem;
    }
}
</style>