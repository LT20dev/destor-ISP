-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 24/02/2026 às 00:50
-- Versão do servidor: 8.4.7-7
-- Versão do PHP: 8.1.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `provedorgestor`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `cargos`
--

CREATE TABLE `cargos` (
  `id` int NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `descricao` text COLLATE utf8mb4_general_ci,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `categorias_financeiras`
--

CREATE TABLE `categorias_financeiras` (
  `id` int NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `tipo` enum('receita','despesa') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'despesa',
  `descricao` text COLLATE utf8mb4_general_ci,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `clientes`
--

CREATE TABLE `clientes` (
  `id` int NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `cpf` varchar(14) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `telefone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `endereco` text COLLATE utf8mb4_general_ci,
  `cep` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bairro` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cidade` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `estado` varchar(2) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('ativo','inativo','bloqueado','pendente') COLLATE utf8mb4_general_ci DEFAULT 'ativo',
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `clientes_planos`
--

CREATE TABLE `clientes_planos` (
  `id` int NOT NULL,
  `cliente_id` int NOT NULL,
  `plano_id` int NOT NULL,
  `data_contratacao` date NOT NULL,
  `data_vencimento` date DEFAULT NULL,
  `status` enum('ativo','cancelado','suspenso') COLLATE utf8mb4_general_ci DEFAULT 'ativo',
  `observacoes` text COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `configuracoes`
--

CREATE TABLE `configuracoes` (
  `id` int NOT NULL,
  `chave` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `valor` text COLLATE utf8mb4_general_ci,
  `tipo` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `configuracoes`
--

INSERT INTO `configuracoes` (`id`, `chave`, `valor`, `tipo`) VALUES
(1, 'asaas_api_key', '', 'api'),
(2, 'efi_client_id', '', 'api'),
(3, 'efi_client_secret', '', 'api'),
(4, 'whatsapp_token', '', 'api'),
(5, 'whatsapp_phone_id', '', 'api'),
(6, 'email_smtp_host', '', 'email'),
(7, 'email_smtp_port', '', 'email'),
(8, 'email_username', '', 'email'),
(9, 'email_password', '', 'email'),
(10, 'mikrotik_host', '189.33.48.4:8728', 'mikrotik'),
(11, 'mikrotik_user', 'MinhaApi', 'mikrotik'),
(12, 'mikrotik_password', '6yK34Pw721@', 'mikrotik'),
(16, 'mikrotik_api_token', '6yK34Pw721@', NULL),
(20, 'webhook_secret', '', NULL),
(27, 'empresa_nome', 'Provedor LT20', NULL),
(28, 'empresa_cnpj', '', NULL),
(29, 'empresa_endereco', '', NULL),
(30, 'empresa_telefone', '', NULL),
(31, 'empresa_email', '', NULL),
(32, 'dias_vencimento', '10', NULL),
(33, 'taxa_multa', '2.00', NULL),
(34, 'taxa_juros', '1.00', NULL),
(35, 'plano_padrao', '', NULL);

-- --------------------------------------------------------

--
-- Estrutura para tabela `contas_pagar`
--

CREATE TABLE `contas_pagar` (
  `id` int NOT NULL,
  `categoria_id` int DEFAULT NULL,
  `descricao` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `valor` decimal(10,2) NOT NULL,
  `data_vencimento` date NOT NULL,
  `data_pagamento` date DEFAULT NULL,
  `status` enum('pendente','pago','cancelado') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendente',
  `observacoes` text COLLATE utf8mb4_general_ci,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `contratos`
--

CREATE TABLE `contratos` (
  `id` int NOT NULL,
  `cliente_id` int NOT NULL,
  `modelo_id` int NOT NULL,
  `data_inicio` date NOT NULL,
  `data_fim` date DEFAULT NULL,
  `status` enum('ativo','encerrado','cancelado') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'ativo',
  `observacoes` text COLLATE utf8mb4_general_ci,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `exportacoes_fiscais`
--

CREATE TABLE `exportacoes_fiscais` (
  `id` int NOT NULL,
  `tipo` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `formato` varchar(10) COLLATE utf8mb4_general_ci NOT NULL,
  `ano_referencia` int NOT NULL,
  `mes_referencia` int NOT NULL,
  `filtros` text COLLATE utf8mb4_general_ci,
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `faturas`
--

CREATE TABLE `faturas` (
  `id` int NOT NULL,
  `cliente_id` int NOT NULL,
  `plano_id` int DEFAULT NULL,
  `valor` decimal(10,2) NOT NULL,
  `data_vencimento` date NOT NULL,
  `data_pagamento` date DEFAULT NULL,
  `status` enum('pendente','pago','vencido','cancelado') COLLATE utf8mb4_general_ci DEFAULT 'pendente',
  `codigo_barras` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `link_boleto` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `observacoes` text COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `materiais`
--

CREATE TABLE `materiais` (
  `id` int NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `tipo` enum('conector_rj45','conector_upc_apc','cabo_rede','cabo_fibra','roteador','onu','ont','outros') COLLATE utf8mb4_general_ci NOT NULL,
  `quantidade` int DEFAULT '0',
  `unidade` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `valor_unitario` decimal(10,2) DEFAULT NULL,
  `status` enum('disponivel','indisponivel') COLLATE utf8mb4_general_ci DEFAULT 'disponivel',
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `mensagens`
--

CREATE TABLE `mensagens` (
  `id` int NOT NULL,
  `remetente_id` int DEFAULT NULL,
  `destinatario_id` int DEFAULT NULL,
  `tipo` enum('whatsapp','email','sistema') COLLATE utf8mb4_general_ci NOT NULL,
  `assunto` varchar(200) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mensagem` text COLLATE utf8mb4_general_ci NOT NULL,
  `status` enum('enviada','entregue','lida','falha') COLLATE utf8mb4_general_ci DEFAULT 'enviada',
  `data_envio` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `modelos_contrato`
--

CREATE TABLE `modelos_contrato` (
  `id` int NOT NULL,
  `nome` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `tipo` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `versao` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT '1.0',
  `conteudo` longtext COLLATE utf8mb4_general_ci NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `monitoramento_mikrotik`
--

CREATE TABLE `monitoramento_mikrotik` (
  `id` int NOT NULL,
  `cliente_id` int DEFAULT NULL,
  `ip` varchar(15) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mac` varchar(17) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('online','offline') COLLATE utf8mb4_general_ci DEFAULT 'offline',
  `ultima_atualizacao` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `monitoramento_mikrotik`
--

INSERT INTO `monitoramento_mikrotik` (`id`, `cliente_id`, `ip`, `mac`, `status`, `ultima_atualizacao`) VALUES
(1, NULL, '200.10.0.10', '00:EB:D8:46:83:DB', 'online', '2026-02-23 10:55:30'),
(2, NULL, '200.10.0.77', '38:6B:1C:78:23:A7', 'online', '2026-02-23 10:55:30'),
(3, NULL, '200.10.0.123', '74:DA:88:02:2C:A3', 'online', '2026-02-23 10:55:30'),
(4, NULL, '200.10.0.184', '38:6B:1C:76:7B:C5', 'online', '2026-02-23 10:55:30'),
(5, NULL, '200.10.0.188', '38:6B:1C:93:A7:9D', 'online', '2026-02-23 10:55:30'),
(6, NULL, '200.10.0.202', '38:6B:1C:93:9C:23', 'online', '2026-02-23 10:55:30'),
(7, NULL, '200.10.0.205', '58:D9:D5:C4:F7:30', 'online', '2026-02-23 10:55:30'),
(8, NULL, '200.10.0.240', 'AC:84:C6:CF:F0:C5', 'online', '2026-02-23 10:55:30'),
(9, NULL, '200.10.0.243', 'AC:84:C6:7A:F2:CD', 'online', '2026-02-23 10:55:30'),
(10, NULL, '200.10.0.245', 'B0:4E:26:AD:03:35', 'online', '2026-02-23 10:55:30'),
(11, NULL, '200.10.0.81', 'C0:25:2F:0F:C8:41', 'online', '2026-02-23 10:55:30'),
(12, NULL, '200.10.0.134', 'CC:32:E5:FA:B4:6E', 'online', '2026-02-23 10:55:30'),
(13, NULL, '200.10.0.141', '00:EB:D8:E3:10:89', 'online', '2026-02-23 10:55:30'),
(14, NULL, '200.10.0.163', '00:5F:67:87:AF:CF', 'online', '2026-02-23 10:55:30'),
(15, NULL, '200.10.0.64', '1C:3B:F3:90:C9:A7', 'online', '2026-02-23 10:55:30'),
(16, NULL, '200.10.0.74', '38:6B:1C:B4:66:99', 'online', '2026-02-23 10:55:30'),
(17, NULL, '200.10.0.76', '10:BE:F5:D7:F2:67', 'online', '2026-02-23 10:55:30'),
(18, NULL, '200.10.0.98', '38:6B:1C:9E:1E:55', 'online', '2026-02-23 10:55:30'),
(19, NULL, '200.10.0.131', '00:EB:D8:46:81:AF', 'online', '2026-02-23 10:55:30'),
(20, NULL, '200.10.0.254', 'EC:75:0C:00:89:49', 'online', '2026-02-23 10:55:30'),
(21, NULL, '200.10.0.12', '38:6B:1C:6E:B0:15', 'online', '2026-02-23 10:55:30'),
(22, NULL, '200.10.0.20', '38:6B:1C:76:6D:C7', 'online', '2026-02-23 10:55:30'),
(23, NULL, '200.10.0.63', '38:6B:1C:78:20:EF', 'online', '2026-02-23 10:55:30'),
(24, NULL, '200.10.0.119', '00:EB:D8:46:82:11', 'online', '2026-02-23 10:55:30'),
(25, NULL, '200.10.0.221', 'CC:32:E5:FE:73:69', 'online', '2026-02-23 10:55:30'),
(26, NULL, '200.10.0.15', '3C:8C:F8:80:ED:B9', 'online', '2026-02-23 10:55:30'),
(27, NULL, '200.10.0.39', '38:6B:1C:B2:F5:B7', 'online', '2026-02-23 10:55:30'),
(28, NULL, '200.10.0.48', 'B0:19:21:CD:25:4F', 'online', '2026-02-23 10:55:30'),
(29, NULL, '200.10.0.102', '38:6B:1C:4C:96:53', 'online', '2026-02-23 10:55:30'),
(30, NULL, '200.10.0.112', '1C:3B:F3:90:E2:0F', 'online', '2026-02-23 10:55:30'),
(31, NULL, '200.10.0.247', '38:6B:1C:78:23:B3', 'online', '2026-02-23 10:55:30'),
(32, NULL, '200.10.0.248', '38:6B:1C:B3:13:4B', 'online', '2026-02-23 10:55:30'),
(33, NULL, '200.10.0.249', 'CC:32:E5:A0:E5:07', 'online', '2026-02-23 10:55:30'),
(34, NULL, '', '', 'online', '2026-02-23 10:54:15'),
(35, NULL, '', 'C0:25:2', 'offline', '2026-02-23 10:03:15');

-- --------------------------------------------------------

--
-- Estrutura para tabela `ordens_servico`
--

CREATE TABLE `ordens_servico` (
  `id` int NOT NULL,
  `cliente_id` int NOT NULL,
  `tecnico_id` int DEFAULT NULL,
  `setor_id` int DEFAULT NULL,
  `tipo` enum('instalacao','manutencao','visita_tecnica','suporte') COLLATE utf8mb4_general_ci NOT NULL,
  `descricao` text COLLATE utf8mb4_general_ci NOT NULL,
  `endereco` text COLLATE utf8mb4_general_ci,
  `data_agendamento` datetime DEFAULT NULL,
  `data_execucao` datetime DEFAULT NULL,
  `status` enum('aberta','agendada','executando','concluida','cancelada') COLLATE utf8mb4_general_ci DEFAULT 'aberta',
  `prioridade` enum('baixa','media','alta','urgente') COLLATE utf8mb4_general_ci DEFAULT 'media',
  `observacoes` text COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `planos`
--

CREATE TABLE `planos` (
  `id` int NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `descricao` text COLLATE utf8mb4_general_ci,
  `velocidade_download` int NOT NULL,
  `velocidade_upload` int NOT NULL,
  `preco` decimal(10,2) NOT NULL,
  `status` enum('ativo','inativo') COLLATE utf8mb4_general_ci DEFAULT 'ativo',
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `planos`
--

INSERT INTO `planos` (`id`, `nome`, `descricao`, `velocidade_download`, `velocidade_upload`, `preco`, `status`, `data_cadastro`) VALUES
(1, 'Básico 10Mbps', 'Plano básico com 10Mbps de download e 5Mbps de upload', 10, 5, 89.90, 'ativo', '2026-02-13 03:22:49'),
(2, 'Intermediário 50Mbps', 'Plano intermediário com 50Mbps de download e 25Mbps de upload', 50, 25, 149.90, 'ativo', '2026-02-13 03:22:49'),
(3, 'Avançado 100Mbps', 'Plano avançado com 100Mbps de download e 50Mbps de upload', 100, 50, 199.90, 'ativo', '2026-02-13 03:22:49');

-- --------------------------------------------------------

--
-- Estrutura para tabela `setores`
--

CREATE TABLE `setores` (
  `id` int NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `descricao` text COLLATE utf8mb4_general_ci,
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `criado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `tecnicos`
--

CREATE TABLE `tecnicos` (
  `id` int NOT NULL,
  `usuario_id` int DEFAULT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `cpf` varchar(14) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `telefone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `especialidade` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('ativo','inativo','ferias') COLLATE utf8mb4_general_ci DEFAULT 'ativo',
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `uso_materiais`
--

CREATE TABLE `uso_materiais` (
  `id` int NOT NULL,
  `ordem_servico_id` int DEFAULT NULL,
  `material_id` int NOT NULL,
  `quantidade` int NOT NULL,
  `data_uso` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `observacoes` text COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int NOT NULL,
  `tipo` enum('admin','tecnico','cliente') COLLATE utf8mb4_general_ci NOT NULL,
  `nome` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `senha` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `cpf` varchar(14) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `telefone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `endereco` text COLLATE utf8mb4_general_ci,
  `status` enum('ativo','inativo','bloqueado') COLLATE utf8mb4_general_ci DEFAULT 'ativo',
  `cargo_id` int DEFAULT NULL,
  `setor_id` int DEFAULT NULL,
  `data_cadastro` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `ultimo_login` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Despejando dados para a tabela `usuarios`
--

INSERT INTO `usuarios` (`id`, `tipo`, `nome`, `email`, `senha`, `cpf`, `telefone`, `endereco`, `status`, `cargo_id`, `setor_id`, `data_cadastro`, `ultimo_login`) VALUES
(1, 'admin', 'Administrador', 'admin@provedor.com', '$2a$12$aUlA3245X0y8jo9XMwep0uSLuwtY7XU8rHxGaOkBkBdbhr5Stm6p6', NULL, NULL, NULL, 'ativo', NULL, NULL, '2026-02-13 03:22:49', '2026-02-23 23:21:05');

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `cargos`
--
ALTER TABLE `cargos`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `categorias_financeiras`
--
ALTER TABLE `categorias_financeiras`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `clientes`
--
ALTER TABLE `clientes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cpf` (`cpf`),
  ADD KEY `usuario_id` (`usuario_id`);

--
-- Índices de tabela `clientes_planos`
--
ALTER TABLE `clientes_planos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cliente_id` (`cliente_id`),
  ADD KEY `plano_id` (`plano_id`);

--
-- Índices de tabela `configuracoes`
--
ALTER TABLE `configuracoes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `chave` (`chave`);

--
-- Índices de tabela `contas_pagar`
--
ALTER TABLE `contas_pagar`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `contratos`
--
ALTER TABLE `contratos`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `exportacoes_fiscais`
--
ALTER TABLE `exportacoes_fiscais`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `faturas`
--
ALTER TABLE `faturas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cliente_id` (`cliente_id`),
  ADD KEY `plano_id` (`plano_id`);

--
-- Índices de tabela `materiais`
--
ALTER TABLE `materiais`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `mensagens`
--
ALTER TABLE `mensagens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `remetente_id` (`remetente_id`),
  ADD KEY `destinatario_id` (`destinatario_id`);

--
-- Índices de tabela `modelos_contrato`
--
ALTER TABLE `modelos_contrato`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `monitoramento_mikrotik`
--
ALTER TABLE `monitoramento_mikrotik`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cliente_id` (`cliente_id`);

--
-- Índices de tabela `ordens_servico`
--
ALTER TABLE `ordens_servico`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cliente_id` (`cliente_id`),
  ADD KEY `tecnico_id` (`tecnico_id`),
  ADD KEY `ordens_servico_setor_fk` (`setor_id`);

--
-- Índices de tabela `planos`
--
ALTER TABLE `planos`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `setores`
--
ALTER TABLE `setores`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `tecnicos`
--
ALTER TABLE `tecnicos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cpf` (`cpf`),
  ADD KEY `usuario_id` (`usuario_id`);

--
-- Índices de tabela `uso_materiais`
--
ALTER TABLE `uso_materiais`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ordem_servico_id` (`ordem_servico_id`),
  ADD KEY `material_id` (`material_id`);

--
-- Índices de tabela `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `cpf` (`cpf`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `cargos`
--
ALTER TABLE `cargos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `categorias_financeiras`
--
ALTER TABLE `categorias_financeiras`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `clientes`
--
ALTER TABLE `clientes`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `clientes_planos`
--
ALTER TABLE `clientes_planos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `configuracoes`
--
ALTER TABLE `configuracoes`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=105;

--
-- AUTO_INCREMENT de tabela `contas_pagar`
--
ALTER TABLE `contas_pagar`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `contratos`
--
ALTER TABLE `contratos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `exportacoes_fiscais`
--
ALTER TABLE `exportacoes_fiscais`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `faturas`
--
ALTER TABLE `faturas`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `materiais`
--
ALTER TABLE `materiais`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `mensagens`
--
ALTER TABLE `mensagens`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `modelos_contrato`
--
ALTER TABLE `modelos_contrato`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `monitoramento_mikrotik`
--
ALTER TABLE `monitoramento_mikrotik`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT de tabela `ordens_servico`
--
ALTER TABLE `ordens_servico`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `planos`
--
ALTER TABLE `planos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de tabela `setores`
--
ALTER TABLE `setores`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `tecnicos`
--
ALTER TABLE `tecnicos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `uso_materiais`
--
ALTER TABLE `uso_materiais`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de tabela `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `clientes`
--
ALTER TABLE `clientes`
  ADD CONSTRAINT `clientes_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `clientes_planos`
--
ALTER TABLE `clientes_planos`
  ADD CONSTRAINT `clientes_planos_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `clientes_planos_ibfk_2` FOREIGN KEY (`plano_id`) REFERENCES `planos` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `faturas`
--
ALTER TABLE `faturas`
  ADD CONSTRAINT `faturas_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `faturas_ibfk_2` FOREIGN KEY (`plano_id`) REFERENCES `planos` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `mensagens`
--
ALTER TABLE `mensagens`
  ADD CONSTRAINT `mensagens_ibfk_1` FOREIGN KEY (`remetente_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `mensagens_ibfk_2` FOREIGN KEY (`destinatario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `monitoramento_mikrotik`
--
ALTER TABLE `monitoramento_mikrotik`
  ADD CONSTRAINT `monitoramento_mikrotik_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `ordens_servico`
--
ALTER TABLE `ordens_servico`
  ADD CONSTRAINT `ordens_servico_ibfk_1` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ordens_servico_ibfk_2` FOREIGN KEY (`tecnico_id`) REFERENCES `tecnicos` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ordens_servico_setor_fk` FOREIGN KEY (`setor_id`) REFERENCES `setores` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `tecnicos`
--
ALTER TABLE `tecnicos`
  ADD CONSTRAINT `tecnicos_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `uso_materiais`
--
ALTER TABLE `uso_materiais`
  ADD CONSTRAINT `uso_materiais_ibfk_1` FOREIGN KEY (`ordem_servico_id`) REFERENCES `ordens_servico` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `uso_materiais_ibfk_2` FOREIGN KEY (`material_id`) REFERENCES `materiais` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
