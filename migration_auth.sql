-- Migração para Passkey / Face ID (WebAuthn) e 2FA (TOTP) com exceções de IP/Subrede

ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS totp_secret VARCHAR(64) NULL,
    ADD COLUMN IF NOT EXISTS totp_enabled TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS user_passkeys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    credential_id VARCHAR(255) NOT NULL UNIQUE,
    public_key TEXT NOT NULL,
    sign_count INT NOT NULL DEFAULT 0,
    device_name VARCHAR(120) NOT NULL DEFAULT 'Dispositivo',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_passkey_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_2fa_whitelist (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    ip_or_cidr VARCHAR(64) NOT NULL,
    descricao VARCHAR(120) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_whitelist_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
