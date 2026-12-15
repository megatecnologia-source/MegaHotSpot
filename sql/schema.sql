-- Mega Hotspot SaaS — Schema consolidado (baseline da Sprint 8, migrations 001 a 012)
-- Para instalações novas, prefira: php scripts/migrate.php
-- (aplica este baseline e as migrations posteriores, ex.: 013)
-- Executar direto com: mysql -u USER -p seu_banco < sql/schema.sql

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `visits`;
DROP TABLE IF EXISTS `consents`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `leads`;
DROP TABLE IF EXISTS `locations`;
DROP TABLE IF EXISTS `usuarios_admin`;
DROP TABLE IF EXISTS `estabelecimentos`;
DROP TABLE IF EXISTS `superadmins`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `superadmins` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `email`         VARCHAR(255) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `criado_em`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `estabelecimentos` (
  `id`                          INT AUTO_INCREMENT PRIMARY KEY,
  `cliente_token`               CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4 fallback',
  `nome`                        VARCHAR(255) NOT NULL,
  `logo_url`                    VARCHAR(500) DEFAULT NULL,
  `email_login`                 VARCHAR(255) NOT NULL UNIQUE,
  `password_hash`               VARCHAR(255) NOT NULL,
  -- Integração MikroTik (legado / fallback)
  `mikrotik_ip`                 VARCHAR(45)  NOT NULL DEFAULT '',
  `mikrotik_port`               SMALLINT UNSIGNED NOT NULL DEFAULT 443,
  `mikrotik_api_user`           VARCHAR(100) NOT NULL DEFAULT '',
  `mikrotik_api_pass`           VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Legado — não gravar em texto puro',
  `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL COMMENT 'AES-256-GCM base64',
  `mikrotik_profile`            VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest',
  -- Branding do portal captivo
  `cor_primaria`                VARCHAR(7)   NOT NULL DEFAULT '#6C63FF',
  `cor_secundaria`              VARCHAR(7)   NOT NULL DEFAULT '#4CAF50',
  `cor_fundo1`                  VARCHAR(7)   NOT NULL DEFAULT '#0f0f1a',
  `cor_fundo2`                  VARCHAR(7)   NOT NULL DEFAULT '#1a1a3e',
  `boas_vindas`                 VARCHAR(255) DEFAULT NULL,
  -- LGPD (Lei 13.709/2018)
  `lgpd_nome_empresa`           VARCHAR(255) DEFAULT NULL,
  `lgpd_cnpj`                   VARCHAR(18)  DEFAULT NULL,
  `lgpd_email_dpo`              VARCHAR(255) DEFAULT NULL,
  `lgpd_url_politica`           VARCHAR(500) DEFAULT NULL,
  `lgpd_texto_consentimento`    TEXT         DEFAULT NULL,
  -- Controle
  `ativo`                       TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`                TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `locations` (
  `id`                          INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`          INT NOT NULL,
  `cliente_token`               CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4 — X-Auth-Token da unidade',
  `nome`                        VARCHAR(255) NOT NULL,
  `tipo`                        ENUM('restaurante','loja','academia','clinica') NOT NULL DEFAULT 'restaurante',
  `endereco`                    VARCHAR(255) DEFAULT NULL,
  `mikrotik_ip`                 VARCHAR(45) NOT NULL DEFAULT '',
  `mikrotik_port`               SMALLINT UNSIGNED NOT NULL DEFAULT 443,
  `mikrotik_api_user`           VARCHAR(100) NOT NULL DEFAULT '',
  `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL,
  `mikrotik_profile`            VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest',
  `ativo`                       TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`                TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `usuarios_admin` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`  INT NOT NULL,
  `login`               VARCHAR(100) NOT NULL UNIQUE,
  `password_hash`       VARCHAR(255) NOT NULL,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `leads` (
  `id`                      INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`      INT NOT NULL,
  `location_id`             INT DEFAULT NULL,
  `cpf`                     VARCHAR(14) DEFAULT NULL COMMENT 'Legado mascarado (***.***.***-XX) — remoção planejada em sprint futura',
  `cpf_encrypted`           TEXT DEFAULT NULL COMMENT 'AES-256-GCM base64',
  `cpf_last4`               CHAR(4) DEFAULT NULL,
  `cpf_hash`                CHAR(64) DEFAULT NULL COMMENT 'SHA-256 do CPF somente números',
  `nome`                    VARCHAR(255) NOT NULL,
  `whatsapp`                VARCHAR(20) NOT NULL,
  `email`                   VARCHAR(255) DEFAULT NULL,
  `instagram`               VARCHAR(100) DEFAULT NULL,
  `data_nascimento`         DATE DEFAULT NULL,
  `genero`                  VARCHAR(20) DEFAULT NULL,
  `mac_address`             VARCHAR(17) DEFAULT NULL,
  `data_cadastro`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `data_atualizacao`        TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `senha_hotspot`           VARCHAR(10) DEFAULT NULL COMMENT 'Legado — substituído por senha_hotspot_encrypted na Sprint 8',
  `senha_hotspot_encrypted` TEXT DEFAULT NULL COMMENT 'AES-256-GCM base64',
  `mikrotik_sync_status`    ENUM('pending','synced','error') NOT NULL DEFAULT 'pending',
  `mikrotik_synced_at`      TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `uq_lead_por_estabelecimento_hash` (`estabelecimento_id`, `cpf_hash`),
  INDEX `idx_leads_estab_data` (`estabelecimento_id`, `data_cadastro`),
  INDEX `idx_sync_status` (`estabelecimento_id`, `mikrotik_sync_status`),
  INDEX `idx_location_sync` (`location_id`, `mikrotik_sync_status`),
  INDEX `idx_mac_address` (`estabelecimento_id`, `mac_address`),
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `consents` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `lead_id`             INT NOT NULL,
  `estabelecimento_id`  INT NOT NULL,
  `location_id`         INT DEFAULT NULL,
  `versao_termo`        VARCHAR(20) NOT NULL DEFAULT '1.0',
  `texto_consentimento` TEXT NOT NULL,
  `ip_address`          VARCHAR(45) DEFAULT NULL,
  `user_agent`          VARCHAR(255) DEFAULT NULL,
  `criado_em`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_consents_lead` (`lead_id`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id` INT DEFAULT NULL,
  `ator_tipo`          ENUM('lead','admin','superadmin') NOT NULL,
  `ator_id`            INT DEFAULT NULL,
  `acao`               VARCHAR(100) NOT NULL,
  `detalhes`           TEXT DEFAULT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `criado_em`          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_estab` (`estabelecimento_id`, `criado_em`),
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `visits` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `lead_id`            INT NOT NULL,
  `estabelecimento_id` INT NOT NULL,
  `location_id`        INT DEFAULT NULL,
  `mac_address`        VARCHAR(17) DEFAULT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `started_at`         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `ended_at`           TIMESTAMP NULL DEFAULT NULL,
  `duration_seconds`   INT DEFAULT NULL,
  `bytes`              BIGINT DEFAULT NULL,
  `source`             ENUM('first','return','recadastro') NOT NULL DEFAULT 'first',
  INDEX `idx_visits_estab_date` (`estabelecimento_id`, `started_at`),
  INDEX `idx_visits_lead` (`lead_id`, `started_at`),
  INDEX `idx_visits_location` (`location_id`, `started_at`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
