// assets/js/masks.js

// Máscara de CPF
document.addEventListener('DOMContentLoaded', function() {
    const cpfInputs = document.querySelectorAll('.cpf-mask');
    cpfInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if(value.length > 11) {
                value = value.substring(0, 11);
            }
            
            if(value.length > 3 && value.length <= 6) {
                value = value.replace(/(\d{3})(\d)/, '$1.$2');
            } else if(value.length > 6 && value.length <= 9) {
                value = value.replace(/(\d{3})(\d{3})(\d)/, '$1.$2.$3');
            } else if(value.length > 9) {
                value = value.replace(/(\d{3})(\d{3})(\d{3})(\d)/, '$1.$2.$3-$4');
            }
            
            e.target.value = value;
        });
    });
    
    // Máscara de Telefone
    const phoneInputs = document.querySelectorAll('.phone-mask');
    phoneInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if(value.length > 11) {
                value = value.substring(0, 11);
            }
            
            if(value.length > 2 && value.length <= 6) {
                value = value.replace(/(\d{2})(\d)/, '($1) $2');
            } else if(value.length > 6 && value.length <= 10) {
                value = value.replace(/(\d{2})(\d{1})(\d{4})/, '($1) $2 $3');
            } else if(value.length > 10) {
                value = value.replace(/(\d{2})(\d{1})(\d{4})(\d{4})/, '($1) $2 $3-$4');
            }
            
            e.target.value = value;
        });
    });
    
    // Máscara de CEP
    const cepInputs = document.querySelectorAll('.cep-mask');
    cepInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if(value.length > 8) {
                value = value.substring(0, 8);
            }
            
            if(value.length > 5) {
                value = value.replace(/(\d{5})(\d)/, '$1-$2');
            }
            
            e.target.value = value;
        });
    });
    
    // Máscara de Data
    const dateInputs = document.querySelectorAll('.date-mask');
    dateInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if(value.length > 8) {
                value = value.substring(0, 8);
            }
            
            if(value.length > 2 && value.length <= 4) {
                value = value.replace(/(\d{2})(\d)/, '$1/$2');
            } else if(value.length > 4) {
                value = value.replace(/(\d{2})(\d{2})(\d)/, '$1/$2/$3');
            }
            
            e.target.value = value;
        });
    });
    
    // Máscara de Moeda
    const moneyInputs = document.querySelectorAll('.money-mask');
    moneyInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = (value / 100).toFixed(2) + '';
            value = value.replace(".", ",");
            value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, "$1.");
            
            if(value.startsWith('.')) {
                value = '0' + value;
            }
            
            e.target.value = 'R$ ' + value;
        });
    });
    
    // Máscara de Velocidade (Mbps)
    const speedInputs = document.querySelectorAll('.speed-mask');
    speedInputs.forEach(input => {
        input.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            e.target.value = value ? value + ' Mbps' : '';
        });
    });
});

// Função para formatar CPF (helper)
function formatarCPF(cpf) {
    cpf = cpf.replace(/\D/g, '');
    return cpf.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
}

// Função para formatar CEP
function formatarCEP(cep) {
    cep = cep.replace(/\D/g, '');
    return cep.replace(/(\d{5})(\d{3})/, '$1-$2');
}