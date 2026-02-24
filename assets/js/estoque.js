// assets/js/estoque.js

// Adicionar material
function adicionarMaterial() {
    const nome = prompt('Nome do material:');
    const tipo = prompt('Tipo (conector_rj45, conector_upc_apc, cabo_rede, cabo_fibra, roteador, onu, ont):');
    const quantidade = prompt('Quantidade:');
    const valor = prompt('Valor unitário:');
    
    if(nome && tipo && quantidade) {
        window.location.href = `actions/adicionar_material.php?nome=${encodeURIComponent(nome)}&tipo=${tipo}&quantidade=${quantidade}&valor=${valor || 0}`;
    }
}

// Editar material
function editarMaterial(id) {
    fetch(`actions/get_material.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                const material = data.material;
                const novaQuantidade = prompt('Nova quantidade:', material.quantidade);
                const novoValor = prompt('Novo valor unitário:', material.valor_unitario);
                
                if(novaQuantidade !== null) {
                    window.location.href = `actions/editar_material.php?id=${id}&quantidade=${novaQuantidade}&valor=${novoValor || material.valor_unitario}`;
                }
            }
        });
}

// Remover material
function removerMaterial(id) {
    if(confirm('Tem certeza que deseja remover este material?')) {
        window.location.href = `actions/remover_material.php?id=${id}`;
    }
}

// Movimentar estoque (entrada)
function entradaEstoque(id) {
    const quantidade = prompt('Quantidade de entrada:');
    const observacoes = prompt('Observações:');
    
    if(quantidade) {
        window.location.href = `actions/entrada_estoque.php?id=${id}&quantidade=${quantidade}&observacoes=${encodeURIComponent(observacoes || '')}`;
    }
}

// Movimentar estoque (saída)
function saidaEstoque(id) {
    const quantidade = prompt('Quantidade de saída:');
    const osId = prompt('ID da Ordem de Serviço (opcional):');
    const observacoes = prompt('Observações:');
    
    if(quantidade) {
        window.location.href = `actions/saida_estoque.php?id=${id}&quantidade=${quantidade}&os_id=${osId || ''}&observacoes=${encodeURIComponent(observacoes || '')}`;
    }
}

// Ver histórico
function verHistorico(id) {
    window.location.href = `historico_material.php?id=${id}`;
}

// Alerta de estoque baixo
function verificarEstoqueBaixo() {
    fetch('actions/verificar_estoque_baixo.php')
        .then(response => response.json())
        .then(data => {
            if(data.success && data.materiais.length > 0) {
                const nomes = data.materiais.map(m => m.nome).join(', ');
                alert(`⚠️ Estoque baixo: ${nomes}`);
            }
        });
}

// verificarEstoqueBaixo();

// Filtrar por tipo
function filtrarTipo(tipo) {
    const url = new URL(window.location);
    url.searchParams.set('tipo', tipo);
    window.location.href = url.toString();
}

// Buscar material
function buscarMaterial() {
    const search = document.getElementById('searchMaterial').value.toLowerCase();
    const rows = document.querySelectorAll('#estoqueTable tbody tr');
    
    rows.forEach(row => {
        const nome = row.cells[1].textContent.toLowerCase();
        const tipo = row.cells[2].textContent.toLowerCase();
        
        row.style.display = (nome.includes(search) || tipo.includes(search)) ? '' : 'none';
    });
}

// Gerar relatório de estoque
function gerarRelatorioEstoque(tipo) {
    window.location.href = `actions/relatorio_estoque.php?tipo=${tipo}`;
}

// Calcular valor total do estoque
function calcularValorTotal() {
    fetch('actions/calcular_valor_estoque.php')
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                document.getElementById('valorTotalEstoque').textContent = data.valor_total;
            }
        });
}

// calcularValorTotal();

// Imprimir inventário
function imprimirInventario() {
    window.print();
}

// Exportar estoque
function exportarEstoque(formato) {
    window.location.href = `actions/exportar_estoque.php?formato=${formato}`;
}