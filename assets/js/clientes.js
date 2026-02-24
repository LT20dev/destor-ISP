// assets/js/clientes.js

// Abrir modal
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'block';
}

// Fechar modal
function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Fechar modal ao clicar fora
window.onclick = function(event) {
    if(event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}

// Filtrar tabela
function filterTable() {
    const searchInput = document.getElementById('search').value.toLowerCase();
    const statusFilter = document.getElementById('statusFilter').value;
    const table = document.getElementById('clientesTable');
    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    
    for(let i = 0; i < rows.length; i++) {
        const row = rows[i];
        const cells = row.getElementsByTagName('td');
        const nome = cells[1].textContent.toLowerCase();
        const cpf = cells[2].textContent.toLowerCase();
        const email = cells[3].textContent.toLowerCase();
        const statusCell = row.querySelector('.status-badge');
        const status = statusCell ? statusCell.textContent.toLowerCase() : '';
        
        let show = true;
        
        // Filtro de busca
        if(searchInput && !(nome.includes(searchInput) || cpf.includes(searchInput) || email.includes(searchInput))) {
            show = false;
        }
        
        // Filtro de status
        if(statusFilter && statusFilter !== status) {
            show = false;
        }
        
        row.style.display = show ? '' : 'none';
    }
}

// Visualizar cliente
function viewCliente(id) {
    window.location.href = 'cliente_detalhes.php?id=' + id;
}

// Editar cliente
function editCliente(id) {
    fetch('actions/get_cliente.php?id=' + id)
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                const cliente = data.cliente;
                document.getElementById('editClienteForm').innerHTML = `
                    <input type="hidden" name="action" value="editar">
                    <input type="hidden" name="id" value="${cliente.id}">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome *</label>
                            <input type="text" name="nome" value="${cliente.nome}" required>
                        </div>
                        <div class="form-group">
                            <label>CPF *</label>
                            <input type="text" name="cpf" class="cpf-mask" value="${formatarCPF(cliente.cpf)}" required>
                        </div>
                    </div>
                    <!-- ... resto do formulário ... -->
                `;
                openModal('modalEdicao');
            }
        });
}

// Deletar cliente
function deleteCliente(id) {
    if(confirm('Tem certeza que deseja excluir este cliente? Esta ação não pode ser desfeita.')) {
        window.location.href = 'actions/delete_cliente.php?id=' + id;
    }
}

// Bloquear/Desbloquear cliente
function toggleClienteStatus(id, status) {
    if(confirm(`Deseja ${status === 'ativo' ? 'bloquear' : 'desbloquear'} este cliente?`)) {
        window.location.href = 'actions/toggle_cliente.php?id=' + id;
    }
}

// Gerar boleto
function gerarBoleto(clienteId) {
    if(confirm('Deseja gerar um novo boleto para este cliente?')) {
        window.location.href = 'actions/gerar_boleto.php?cliente_id=' + clienteId;
    }
}

// Enviar mensagem WhatsApp
function enviarWhatsApp(telefone) {
    const mensagem = prompt('Digite a mensagem:');
    if(mensagem) {
        window.location.href = 'actions/enviar_whatsapp.php?telefone=' + telefone + '&mensagem=' + encodeURIComponent(mensagem);
    }
}

// Enviar email
function enviarEmail(email) {
    const assunto = prompt('Assunto:');
    const mensagem = prompt('Mensagem:');
    if(assunto && mensagem) {
        window.location.href = 'actions/enviar_email.php?email=' + email + '&assunto=' + encodeURIComponent(assunto) + '&mensagem=' + encodeURIComponent(mensagem);
    }
}

// Exportar para Excel
function exportarExcel() {
    window.location.href = 'actions/exportar_clientes_excel.php';
}

// Exportar para PDF
function exportarPDF() {
    window.location.href = 'actions/exportar_clientes_pdf.php';
}

// Buscar CEP
function buscarCEP(cep) {
    cep = cep.replace(/\D/g, '');
    
    if(cep.length === 8) {
        fetch(`https://viacep.com.br/ws/${cep}/json/`)
            .then(response => response.json())
            .then(data => {
                if(!data.erro) {
                    document.querySelector('input[name="endereco"]').value = data.logradouro;
                    document.querySelector('input[name="bairro"]').value = data.bairro;
                    document.querySelector('input[name="cidade"]').value = data.localidade;
                    document.querySelector('select[name="estado"]').value = data.uf;
                } else {
                    alert('CEP não encontrado');
                }
            })
            .catch(error => {
                console.error('Erro ao buscar CEP:', error);
            });
    }
}

// Atualizar estatísticas em tempo real
function atualizarEstatisticas() {
    fetch('actions/get_estatisticas.php')
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                document.querySelector('.stat-number.online').textContent = data.online;
                document.querySelector('.stat-number.offline').textContent = data.offline;
                document.querySelector('.stat-number.atrasados').textContent = data.atrasados;
            }
        });
}

// setInterval(atualizarEstatisticas, 30000); // Atualizar a cada 30 segundos