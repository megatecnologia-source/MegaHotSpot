-- 006: Índices auxiliares para consultas do painel admin (Sprint 6)

ALTER TABLE `leads`
  ADD INDEX `idx_leads_estab_data` (`estabelecimento_id`, `data_cadastro`);
