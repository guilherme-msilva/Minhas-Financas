-- Migração para Etapa 1: Integração IA (Gemini) + Dry Run de revisão

ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS gemini_api_key VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS nubank_conta_id INT NULL,
    ADD COLUMN IF NOT EXISTS nubank_fechamento_dia TINYINT NOT NULL DEFAULT 3;

CREATE TABLE IF NOT EXISTS transacoes_rascunho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    batch_id VARCHAR(40) NOT NULL,
    data_compra DATE NOT NULL,
    valor DECIMAL(12,2) NOT NULL,
    descricao_original VARCHAR(255) NOT NULL,
    descricao_sugerida VARCHAR(255) NOT NULL,
    idcategoria_sugerida INT NULL,
    idconta INT NULL,
    parcela_atual INT NOT NULL DEFAULT 1,
    parcela_total INT NOT NULL DEFAULT 1,
    status_duplicidade ENUM('ok', 'exata', 'provavel') NOT NULL DEFAULT 'ok',
    duplicidade_info VARCHAR(255) NULL,
    aprovada TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rascunho_user (user_id),
    INDEX idx_rascunho_batch (batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
