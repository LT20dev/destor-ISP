// assets/js/tecnicos.js

// Abrir OS
function abrirOS(tecnicoId) {
    window.location.href = 'nova_ordem_servico.php?tecnico=' + tecnicoId;
}

// Ver OS do técnico
function verOS(tecnicoId) {
    window.location.href = 'ordens_servico.php?tecnico=' + tecnicoId;
}

// Atribuir OS
function atribuirOS(osId) {
    const tecnicoId = prompt('Digite o ID do técnico:');
    if(tecnicoId) {
        window.location.href = 'actions/atribuir_os.php?os_id=' + osId + '&tecnico_id=' + tecnicoId;
    }
}

// Iniciar OS
function iniciarOS(osId) {
    if(confirm('Deseja iniciar esta ordem de serviço?')) {
        window.location.href = 'actions/iniciar_os.php?os_id=' + osId;
    }
}

// Concluir OS
function concluirOS(osId) {
    if(confirm('Deseja concluir esta ordem de serviço?')) {
        window.location.href = 'actions/concluir_os.php?os_id=' + osId;
    }
}

// Cancelar OS
function cancelarOS(osId) {
    const motivo = prompt('Motivo do cancelamento:');
    if(motivo) {
        window.location.href = 'actions/cancelar_os.php?os_id=' + osId + '&motivo=' + encodeURIComponent(motivo);
    }
}

// Registrar uso de material
function registrarMaterial(osId) {
    const materialId = prompt('ID do material:');
    const quantidade = prompt('Quantidade:');
    
    if(materialId && quantidade) {
        window.location.href = 'actions/registrar_material.php?os_id=' + osId + '&material_id=' + materialId + '&quantidade=' + quantidade;
    }
}

// Ver materiais usados
function verMateriaisOS(osId) {
    window.location.href = 'materiais_usados.php?os_id=' + osId;
}

// Gerar relatório de OS
function gerarRelatorioOS(tecnicoId, periodo) {
    window.location.href = 'actions/relatorio_os.php?tecnico_id=' + tecnicoId + '&periodo=' + periodo;
}

// Atualizar localização do técnico
function atualizarLocalizacao(tecnicoId) {
    if(navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            function(position) {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;
                
                fetch('actions/atualizar_localizacao.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `tecnico_id=${tecnicoId}&lat=${lat}&lng=${lng}`
                });
            },
            function(error) {
                alert('Erro ao obter localização: ' + error.message);
            }
        );
    } else {
        alert('Geolocalização não suportada pelo navegador');
    }
}

// Calcular rota
function calcularRota(origem, destino) {
    window.open(`https://www.google.com/maps/dir/${origem}/${destino}`, '_blank');
}