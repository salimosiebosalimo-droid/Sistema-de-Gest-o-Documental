-- SGDI - Sistema de Gestão Documental
-- Database Schema

-- Criar banco de dados
CREATE DATABASE IF NOT EXISTS sgdi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sgdi;

-- Tabela de usuários
CREATE TABLE IF NOT EXISTS usuarios (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    senha VARCHAR(255) NOT NULL,
    perfil ENUM('Leitor', 'Técnico', 'Gestor', 'Administrador') NOT NULL DEFAULT 'Leitor',
    departamento VARCHAR(100),
    ativo BOOLEAN DEFAULT TRUE,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ultimo_acesso TIMESTAMP NULL,
    reset_token VARCHAR(255) NULL,
    reset_expires TIMESTAMP NULL
);

-- Tabela de documentos
CREATE TABLE IF NOT EXISTS documentos (
    id INT PRIMARY KEY AUTO_INCREMENT,
    numero_protocolo VARCHAR(50) UNIQUE NOT NULL,
    tipo ENUM('Entrante', 'Interno') NOT NULL,
    remetente VARCHAR(100),
    assunto VARCHAR(200) NOT NULL,
    descricao TEXT,
    categoria VARCHAR(100),
    prioridade ENUM('Baixa', 'Média', 'Alta', 'Urgente') DEFAULT 'Média',
    prazo DATE NULL,
    anexo VARCHAR(255) NULL,
    usuario_criador INT NOT NULL,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_criador) REFERENCES usuarios(id)
);

-- Tabela de tramitações
CREATE TABLE IF NOT EXISTS tramitacoes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    documento_id INT NOT NULL,
    usuario_origem INT NOT NULL,
    usuario_destino INT NOT NULL,
    despacho TEXT,
    observacoes TEXT,
    estado ENUM('Em Tramitação', 'Concluído', 'Arquivado') DEFAULT 'Em Tramitação',
    data_tramitacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    data_conclusao TIMESTAMP NULL,
    FOREIGN KEY (documento_id) REFERENCES documentos(id),
    FOREIGN KEY (usuario_origem) REFERENCES usuarios(id),
    FOREIGN KEY (usuario_destino) REFERENCES usuarios(id)
);

-- Tabela de histórico
CREATE TABLE IF NOT EXISTS historico (
    id INT PRIMARY KEY AUTO_INCREMENT,
    documento_id INT NOT NULL,
    usuario_id INT NOT NULL,
    acao VARCHAR(255) NOT NULL,
    descricao TEXT,
    data_acao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (documento_id) REFERENCES documentos(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Tabela de notificações
CREATE TABLE IF NOT EXISTS notificacoes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    usuario_id INT NOT NULL,
    mensagem TEXT NOT NULL,
    tipo ENUM('info', 'warning', 'success', 'error') DEFAULT 'info',
    lida BOOLEAN DEFAULT FALSE,
    data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Tabela de plano de classificação
CREATE TABLE IF NOT EXISTS plano_classificacao (
    id INT PRIMARY KEY AUTO_INCREMENT,
    codigo VARCHAR(50) UNIQUE NOT NULL,
    nome VARCHAR(255) NOT NULL,
    descricao TEXT,
    temporalidade_ativa INT DEFAULT 5, -- anos em arquivo ativo
    temporalidade_inativa INT DEFAULT 15, -- anos em arquivo inativo
    destino_final ENUM('Eliminação', 'Guarda Permanente') DEFAULT 'Eliminação'
);

-- Tabela de arquivo
CREATE TABLE IF NOT EXISTS arquivo (
    id INT PRIMARY KEY AUTO_INCREMENT,
    documento_id INT NOT NULL,
    classificacao_id INT,
    tipo_arquivo ENUM('Ativo', 'Inativo') DEFAULT 'Ativo',
    data_arquivamento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    data_eliminacao TIMESTAMP NULL,
    observacoes TEXT,
    FOREIGN KEY (documento_id) REFERENCES documentos(id),
    FOREIGN KEY (classificacao_id) REFERENCES plano_classificacao(id)
);

-- Tabela de configurações do sistema
CREATE TABLE IF NOT EXISTS configuracoes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    chave VARCHAR(100) UNIQUE NOT NULL,
    valor TEXT,
    descricao VARCHAR(200)
);

-- Inserir usuário administrador padrão
INSERT IGNORE INTO usuarios (nome, email, senha, perfil, departamento) VALUES
('Administrador', 'admin@sgdi.com', MD5('admin123'), 'Administrador', 'TI');

-- Inserir plano de classificação básico
INSERT IGNORE INTO plano_classificacao (codigo, nome, descricao, temporalidade_ativa, temporalidade_inativa, destino_final) VALUES
('ADM-001', 'Documentos Administrativos', 'Documentos administrativos diversos', 5, 15, 'Eliminação'),
('FIN-001', 'Documentos Financeiros', 'Documentos financeiros e contábeis', 5, 20, 'Guarda Permanente'),
('RH-001', 'Documentos de RH', 'Documentos de recursos humanos', 10, 30, 'Guarda Permanente');

-- Inserir configurações padrão
INSERT IGNORE INTO configuracoes (chave, valor, descricao) VALUES
('smtp_host', 'localhost', 'Servidor SMTP para notificações'),
('smtp_port', '587', 'Porta SMTP'),
('smtp_user', '', 'Usuário SMTP'),
('smtp_pass', '', 'Senha SMTP'),
('system_name', 'SGDI - Sistema de Gestão Documental', 'Nome do sistema'),
('system_email', 'noreply@sgdi.com', 'Email do sistema');

-- Índices para melhor performance
-- Note: MySQL does not support IF NOT EXISTS for CREATE INDEX, so we create them without it
-- If they already exist, the script will fail, but since tables are IF NOT EXISTS, indices might already be there
-- For simplicity, we'll comment out the indices or handle in PHP
-- CREATE INDEX idx_documentos_numero ON documentos(numero_protocolo);
-- CREATE INDEX idx_documentos_tipo ON documentos(tipo);
-- CREATE INDEX idx_documentos_data ON documentos(data_criacao);
-- CREATE INDEX idx_tramitacoes_documento ON tramitacoes(documento_id);
-- CREATE INDEX idx_tramitacoes_estado ON tramitacoes(estado);
-- CREATE INDEX idx_historico_documento ON historico(documento_id);
-- CREATE INDEX idx_notificacoes_usuario ON notificacoes(usuario_id);
-- CREATE INDEX idx_arquivo_documento ON arquivo(documento_id);
