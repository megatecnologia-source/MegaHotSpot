-- 010: Novos campos do modelo em leads (Sprint 8 — 8.9)

ALTER TABLE `leads`
  ADD COLUMN `instagram`       VARCHAR(100) DEFAULT NULL AFTER `email`,
  ADD COLUMN `data_nascimento` DATE DEFAULT NULL AFTER `instagram`,
  ADD COLUMN `genero`          VARCHAR(20) DEFAULT NULL AFTER `data_nascimento`;
