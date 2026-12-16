-- 015: Corrige leads criados com o token legado do estabelecimento (location_id NULL)
-- e que por isso apareciam como "Padrão" no painel e nunca eram vistos pelo pull da unidade.
--
-- Regra: quando o estabelecimento tem exatamente UMA unidade ativa, os leads pendentes
-- sem unidade passam a pertencer a ela. Antes de mover, o hotspot_username é limpo para
-- o pull gerar um username único já no escopo da unidade (evita colisão no índice
-- uq_leads_estab_location_username). Leads já sincronizados não são tocados.
--
-- Estabelecimentos com 0 ou 2+ unidades ativas permanecem como estão (o token legado
-- não permite saber a unidade); nesse caso use o Token da Unidade no portal/script.

UPDATE `leads` l
INNER JOIN (
    SELECT `estabelecimento_id`, MIN(`id`) AS `location_id`
    FROM `locations`
    WHERE `ativo` = 1
    GROUP BY `estabelecimento_id`
    HAVING COUNT(*) = 1
) u ON u.`estabelecimento_id` = l.`estabelecimento_id`
SET l.`hotspot_username` = NULL
WHERE l.`location_id` IS NULL
  AND l.`mikrotik_sync_status` = 'pending';

UPDATE `leads` l
INNER JOIN (
    SELECT `estabelecimento_id`, MIN(`id`) AS `location_id`
    FROM `locations`
    WHERE `ativo` = 1
    GROUP BY `estabelecimento_id`
    HAVING COUNT(*) = 1
) u ON u.`estabelecimento_id` = l.`estabelecimento_id`
SET l.`location_id` = u.`location_id`
WHERE l.`location_id` IS NULL
  AND l.`mikrotik_sync_status` = 'pending';

UPDATE `consents` c
INNER JOIN `leads` l ON l.`id` = c.`lead_id`
INNER JOIN (
    SELECT `estabelecimento_id`, MIN(`id`) AS `location_id`
    FROM `locations`
    WHERE `ativo` = 1
    GROUP BY `estabelecimento_id`
    HAVING COUNT(*) = 1
) u ON u.`estabelecimento_id` = l.`estabelecimento_id`
SET c.`location_id` = u.`location_id`
WHERE c.`location_id` IS NULL
  AND l.`location_id` = u.`location_id`
  AND l.`mikrotik_sync_status` = 'pending';

UPDATE `visits` v
INNER JOIN `leads` l ON l.`id` = v.`lead_id`
INNER JOIN (
    SELECT `estabelecimento_id`, MIN(`id`) AS `location_id`
    FROM `locations`
    WHERE `ativo` = 1
    GROUP BY `estabelecimento_id`
    HAVING COUNT(*) = 1
) u ON u.`estabelecimento_id` = l.`estabelecimento_id`
SET v.`location_id` = u.`location_id`
WHERE v.`location_id` IS NULL
  AND l.`location_id` = u.`location_id`
  AND l.`mikrotik_sync_status` = 'pending';
