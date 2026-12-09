-- 001: Schema inicial (tabelas base)

CREATE TABLE IF NOT EXISTS `superadmins` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `email`         VARCHAR(255) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `criado_em`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `estabelecimentos` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `cliente_token` CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4',
  `nome`          VARCHAR(255) NOT NULL,
  `ativo`         TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usuarios_admin` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id` INT NOT NULL,
  `login`              VARCHAR(100) NOT NULL UNIQUE,
  `password_hash`      VARCHAR(255) NOT NULL,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `leads` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id` INT NOT NULL,
  `cpf`                VARCHAR(14) NOT NULL,
  `nome`               VARCHAR(255) NOT NULL,
  `whatsapp`           VARCHAR(20) NOT NULL,
  `email`              VARCHAR(255) DEFAULT NULL,
  `mac_address`        VARCHAR(17) DEFAULT NULL,
  `data_cadastro`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `data_atualizacao`   TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_lead_por_estabelecimento` (`estabelecimento_id`, `cpf`),
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
