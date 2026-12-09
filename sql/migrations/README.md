# Migrations SQL — MegaHotSpot

As migrations estão numeradas em ordem cronológica de `001` a `012`.
Um banco novo criado via `sql/schema.sql` possui exatamente a mesma estrutura final obtida ao aplicar `001` até `012`.

## Banco novo (instalação limpa)

```bash
mysql -u SEU_USUARIO -p seu_banco < sql/schema.sql
```

## Banco existente (atualização incremental)

> ⚠️ Faça backup completo do banco antes de executar qualquer migration em produção.

1. Para bancos já na Sprint 7 (antes da Sprint 8), execute apenas `008` até `012` em ordem:
   ```bash
   for f in sql/migrations/008_*.sql sql/migrations/009_*.sql sql/migrations/010_*.sql sql/migrations/011_*.sql sql/migrations/012_*.sql; do
     echo "Aplicando $f..."
     mysql -u SEU_USUARIO -p seu_banco < "$f"
   done
   ```
2. Para bancos criados do zero via migrations, execute `001` até `012`:
   ```bash
   for f in sql/migrations/0*.sql; do
     echo "Aplicando $f..."
     mysql -u SEU_USUARIO -p seu_banco < "$f"
   done
   ```
3. **Obrigatório após a migration 008 em bancos com dados existentes:** execute o script PHP que criptografa CPFs, `senha_hotspot` e `mikrotik_api_pass` legados usando `APP_ENCRYPTION_KEY`:
   ```bash
   php scripts/migrate_encrypt_existing.php
   ```

## Ordem dos arquivos

1. `001_schema_inicial.sql` — Tabelas base
2. `002_estabelecimentos_mikrotik.sql` — Colunas MikroTik
3. `003_estabelecimentos_auth_painel.sql` — Login do painel admin
4. `004_estabelecimentos_branding.sql` — Identidade visual
5. `005_estabelecimentos_lgpd.sql` — Campos LGPD
6. `006_indices_painel.sql` — Índices de listagem
7. `007_sprint7_pull_sync.sql` — Sync Pull CGNAT
8. `008_criptografia_dados_sensiveis.sql` — Colunas criptografadas, `cpf_hash` e `cpf_last4`
9. `009_consents_e_audit_logs.sql` — Trilha LGPD (`consents`) e auditoria (`audit_logs`)
10. `010_leads_campos_modelo.sql` — `instagram`, `data_nascimento`, `genero`
11. `011_locations.sql` — Unidades independentes (`locations`) e backfill
12. `012_visits.sql` — Tabela de visitas (`visits`)
