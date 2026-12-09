-- [LEGADO — NÃO EXECUTAR EM NOVAS INSTALAÇÕES]
-- Incorporado em sql/migrations/003_estabelecimentos_auth_painel.sql e sql/schema.sql.

ALTER TABLE `estabelecimentos` 
ADD COLUMN `email_login` VARCHAR(255) UNIQUE AFTER `nome`,
ADD COLUMN `password_hash` VARCHAR(255) AFTER `email_login`;
