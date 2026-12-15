-- 013: Marca o superadmin para trocar a senha no primeiro login (Sprint 10)
-- A coluna entra com default 0; o seed do deploy define 1 para o superadmin inicial.
ALTER TABLE `superadmins`
    ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password_hash`;
