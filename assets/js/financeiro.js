// assets/js/financeiro.js

// Filtrar por período
function filtrarPeriodo(periodo) {
    window.location.href = 'financeiro.php?periodo=' + periodo;
}

// Gerar cobrança
function gerarCobranca(clienteId, valor, descricao) {
    const gateway = prompt('Gateway (asaas/efi):', 'asaas');
    
    if(gateway) {
        window.location.href = `actions/gerar_cobranca.php?cliente_id=${clienteId}&valor=${valor}&descricao=${encodeURIComponent(descricao)}&gateway=${gateway}`;
    }
}

// Receber pagamento
function receberPagamento(faturaId) {
    const valor = prompt('Valor recebido:');
    const forma = prompt('Forma de pagamento (dinheiro/cartao/pix/boleto):');
    
    if(valor && forma) {
        window.location.href = `actions/receber_pagamento.php?fatura_id=${faturaId}&valor=${valor}&forma=${forma}`;
    }
}

// Estornar pagamento
function estornarPagamento(faturaId) {
    const motivo = prompt('Motivo do estorno:');
    
    if(motivo && confirm('Tem certeza que deseja estornar este pagamento?')) {
        window.location.href = `actions/estornar_pagamento.php?fatura_id=${faturaId}&motivo=${encodeURIComponent(motivo)}`;
    }
}

// Gerar relatório financeiro
function gerarRelatorioFinanceiro(tipo, periodo) {
    window.location.href = `actions/relatorio_financeiro.php?tipo=${tipo}&periodo=${periodo}`;
}

// Exportar extrato
function exportarExtrato(formato) {
    const periodo = document.getElementById('periodo').value;
    window.location.href = `actions/exportar_extrato.php?formato=${formato}&periodo=${periodo}`;
}

// Filtrar por status
function filtrarStatus(status) {
    const url = new URL(window.location);
    url.searchParams.set('status', status);
    window.location.href = url.toString();
}

// Calcular totais
function calcularTotais() {
    const checkboxes = document.querySelectorAll('.fatura-checkbox:checked');
    let total = 0;
    
    checkboxes.forEach(checkbox => {
        const valor = parseFloat(checkbox.getAttribute('data-valor'));
        total += valor;
    });
    
    document.getElementById('totalSelecionado').textContent = total.toFixed(2);
}

// Selecionar todas as faturas
function selecionarTodas() {
    const checkboxes = document.querySelectorAll('.fatura-checkbox');
    const checked = document.getElementById('selectAll').checked;
    
    checkboxes.forEach(checkbox => {
        checkbox.checked = checked;
    });
    
    calcularTotais();
}

// Receber selecionadas
function receberSelecionadas() {
    const checkboxes = document.querySelectorAll('.fatura-checkbox:checked');
    
    if(checkboxes.length === 0) {
        alert('Selecione pelo menos uma fatura');
        return;
    }
    
    const ids = Array.from(checkboxes).map(cb => cb.value).join(',');
    const forma = prompt('Forma de pagamento:');
    
    if(forma) {
        window.location.href = `actions/receber_selecionadas.php?ids=${ids}&forma=${forma}`;
    }
}

// Imprimir boleto
function imprimirBoleto(faturaId) {
    window.open(`actions/imprimir_boleto.php?fatura_id=${faturaId}`, '_blank');
}

// Enviar boleto por email
function enviarBoletoEmail(faturaId, email) {
    if(confirm('Enviar boleto para ' + email + '?')) {
        window.location.href = `actions/enviar_boleto_email.php?fatura_id=${faturaId}&email=${email}`;
    }
}

// Enviar boleto por WhatsApp
function enviarBoletoWhatsApp(faturaId, telefone) {
    if(confirm('Enviar boleto para ' + telefone + '?')) {
        window.location.href = `actions/enviar_boleto_whatsapp.php?fatura_id=${faturaId}&telefone=${telefone}`;
    }
}

// Verificar pagamentos pendentes
function verificarPagamentos() {
    fetch('actions/verificar_pagamentos.php')
        .then(response => response.json())
        .then(data => {
            if(data.success && data.pagamentos.length > 0) {
                alert(`Foram encontrados ${data.pagamentos.length} pagamentos confirmados`);
                location.reload();
            }
        });
}

// setInterval(verificarPagamentos, 60000); // Verificar a cada minuto