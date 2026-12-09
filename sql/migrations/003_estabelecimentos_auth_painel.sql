-- 003: Credenciais do painel admin em estabelecimentos (Sprint 3)

ALTER TABLE `estabelecimentos`
  ADD COLUMN `email_login`   VARCHAR(255) NOT NULL UNIQUE AFTER `nome`,
  ADD COLUMN `password_hash` VARCHAR(255) NOT NULL AFTER `email_login`;
