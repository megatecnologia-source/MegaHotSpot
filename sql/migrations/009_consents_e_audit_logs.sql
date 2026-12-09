-- 009: Tabelas de consentimentos LGPD e auditoria (Sprint 8 — 8.5)

CREATE TABLE IF NOT EXISTS `consents` (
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
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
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
