// assets/js/mensagens.js

// Enviar mensagem
function enviarMensagem() {
    const tipo = document.getElementById('tipoMensagem').value;
    const destinatarios = document.getElementById('destinatarios').value;
    const assunto = document.getElementById('assunto').value;
    const mensagem = document.getElementById('mensagem').value;
    
    if(!mensagem.trim()) {
        alert('Digite uma mensagem');
        return;
    }
    
    const formData = new FormData();
    formData.append('tipo', tipo);
    formData.append('destinatarios', destinatarios);
    formData.append('assunto', assunto);
    formData.append('mensagem', mensagem);
    
    fetch('actions/enviar_mensagem.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            alert('Mensagem enviada com sucesso!');
            document.getElementById('mensagem').value = '';
        } else {
            alert('Erro: ' + data.error);
        }
    });
}

// Enviar mensagem individual
function enviarMensagemIndividual(destinatarioId, tipo) {
    const mensagem = prompt('Digite a mensagem:');
    
    if(mensagem) {
        fetch('actions/enviar_mensagem_individual.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `destinatario_id=${destinatarioId}&tipo=${tipo}&mensagem=${encodeURIComponent(mensagem)}`
        })
        .then(response => response.json())
        .then(data => {
            alert(data.success ? 'Mensagem enviada!' : 'Erro: ' + data.error);
        });
    }
}

// Enviar mensagem em massa
function enviarMensagemEmMassa(tipo) {
    const mensagem = prompt('Digite a mensagem:');
    const confirmar = confirm('Deseja enviar esta mensagem para TODOS os destinatários?');
    
    if(mensagem && confirmar) {
        fetch('actions/enviar_mensagem_em_massa.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `tipo=${tipo}&mensagem=${encodeURIComponent(mensagem)}`
        })
        .then(response => response.json())
        .then(data => {
            alert(data.success ? `Mensagens enviadas: ${data.enviadas}` : 'Erro: ' + data.error);
        });
    }
}

// Agendar mensagem
function agendarMensagem() {
    const tipo = document.getElementById('tipoMensagem').value;
    const destinatarios = document.getElementById('destinatarios').value;
    const assunto = document.getElementById('assunto').value;
    const mensagem = document.getElementById('mensagem').value;
    const data = document.getElementById('dataAgendamento').value;
    const hora = document.getElementById('horaAgendamento').value;
    
    if(!mensagem.trim()) {
        alert('Digite uma mensagem');
        return;
    }
    
    const formData = new FormData();
    formData.append('tipo', tipo);
    formData.append('destinatarios', destinatarios);
    formData.append('assunto', assunto);
    formData.append('mensagem', mensagem);
    formData.append('data', data);
    formData.append('hora', hora);
    
    fetch('actions/agendar_mensagem.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        alert(data.success ? 'Mensagem agendada!' : 'Erro: ' + data.error);
    });
}

// Ver mensagens enviadas
function verMensagensEnviadas(tipo) {
    window.location.href = `mensagens_enviadas.php?tipo=${tipo}`;
}

// Template de mensagem
function usarTemplate(template) {
    const templates = {
        'boas_vindas': 'Olá! Seja bem-vindo à nossa provedora. Sua instalação está agendada para [DATA].',
        'vencimento': 'Olá! Sua fatura está vencendo em [DATA]. Valor: R$ [VALOR].',
        'atraso': 'Olá! Seu pagamento está atrasado. Por favor, regularize sua situação.',
        'instalacao': 'Olá! Sua instalação foi concluída com sucesso. Qualquer dúvida, entre em contato.',
        'manutencao': 'Olá! Sua manutenção foi realizada. Agradecemos pela preferência.'
    };
    
    if(templates[template]) {
        document.getElementById('mensagem').value = templates[template];
    }
}

// Anexar arquivo
function anexarArquivo(input) {
    const file = input.files[0];
    const fileName = document.getElementById('fileName');
    
    if(file) {
        fileName.textContent = file.name;
        fileName.style.display = 'block';
    }
}

// Preview de imagem
function previewImagem(input) {
    const file = input.files[0];
    const preview = document.getElementById('imagePreview');
    
    if(file) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            preview.innerHTML = `<img src="${e.target.result}" style="max-width: 200px; margin-top: 10px;">`;
        };
        
        reader.readAsDataURL(file);
    }
}

// Limpar formulário
function limparFormulario() {
    document.getElementById('mensagemForm').reset();
    document.getElementById('fileName').style.display = 'none';
    document.getElementById('imagePreview').innerHTML = '';
}

// Contar caracteres
function contarCaracteres() {
    const mensagem = document.getElementById('mensagem').value;
    const contador = document.getElementById('contadorCaracteres');
    const limite = 1000;
    
    contador.textContent = `${mensagem.length}/${limite}`;
    
    if(mensagem.length > limite) {
        contador.style.color = 'red';
    } else {
        contador.style.color = '#666';
    }
}

// document.getElementById('mensagem').addEventListener('input', contarCaracteres);

// Enviar para grupo específico
function enviarParaGrupo(grupo) {
    let destinatarios = '';
    
    switch(grupo) {
        case 'clientes_ativos':
            destinatarios = 'clientes_ativos';
            break;
        case 'clientes_atrasados':
            destinatarios = 'clientes_atrasados';
            break;
        case 'tecnicos':
            destinatarios = 'tecnicos';
            break;
        case 'todos':
            destinatarios = 'todos';
            break;
    }
    
    document.getElementById('destinatarios').value = destinatarios;
}

// Ver status de entrega
function verStatusMensagem(mensagemId) {
    fetch(`actions/get_status_mensagem.php?id=${mensagemId}`)
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                alert(`Status: ${data.status}\nEnviadas: ${data.enviadas}\nEntregues: ${data.entregues}\nLidas: ${data.lidas}`);
            }
        });
}

// Cancelar mensagem agendada
function cancelarMensagemAgendada(agendamentoId) {
    if(confirm('Cancelar esta mensagem agendada?')) {
        fetch(`actions/cancelar_mensagem_agendada.php?id=${agendamentoId}`)
            .then(response => response.json())
            .then(data => {
                alert(data.success ? 'Cancelada com sucesso!' : 'Erro: ' + data.error);
                if(data.success) location.reload();
            });
    }
}

// Relatório de mensagens
function gerarRelatorioMensagens(periodo) {
    window.location.href = `actions/relatorio_mensagens.php?periodo=${periodo}`;
}