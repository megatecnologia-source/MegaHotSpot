# Migrations SQL — MegaHotSpot

As migrations seguem numeração cronológica. Desde a Sprint 10 (deploy automático) elas são
aplicadas automaticamente por `scripts/deploy_runner.php` (via cron na Hostinger), usando o
motor `scripts/migrate.php` e a tabela de controle `schema_migrations`.

## Decisão de baseline (Sprint 10)

O plano da Sprint 10 pede que `sql/schema.sql` vire a migration `000` e que `001`..`012` sejam
revisadas contra esse baseline. Decisão tomada lendo os arquivos reais:

- `000_schema_inicial.sql` é o `sql/schema.sql` (estado final após a Sprint 8) **sem os
  `DROP TABLE`** e com `CREATE TABLE IF NOT EXISTS` em todas as 8 tabelas. É idempotente e
  nunca destrutiva.
- As migrations `001`..`012` foram mantidas como estão no repositório (são alterações
  incrementais com `ALTER TABLE ADD COLUMN`, que não são idempotentes no MySQL).
- Para não executá-las duas vezes, o motor (`scripts/migrate.php`) faz o **baseline marcado**:
  na primeira execução (tabela `schema_migrations` vazia), ele aplica `000` e registra
  `001`..`012` como já aplicadas, com o checksum SHA-256 de cada arquivo.
  - Em banco vazio: `000` cria tudo, `001`..`012` são marcadas e as migrations
    posteriores (ex.: `013`) são executadas em seguida.
  - Em banco legado já no schema final (Sprint 8): `000` não altera nada (`IF NOT EXISTS`),
    `001`..`012` são marcadas e as posteriores (`013+`) são executadas.
  - Em banco legado em versão anterior (Sprint 7 ou anterior): o motor **para com erro** e
    pede atualização manual (ver seção "Banco existente antigo" abaixo), para não pular
    migrations necessárias.
- A partir daí, toda migration nova (ex.: `013_*.sql`) é executada uma única vez, em ordem,
  e registrada em `schema_migrations`.

Consequência prática: `001`..`012` não devem ser editadas. Correções futuras entram como
migration nova (`013`, `014`, ...). O motor compara o checksum dos arquivos já aplicados e
falha se algum tiver sido alterado.

## Como as migrations rodam

- **Automático (produção):** o cron chama `php scripts/deploy_runner.php` a cada minuto.
  Ele detecta mudança no hash de `sql/migrations/*.sql` + `sql/schema.sql` + `VERSION`,
  valida o ambiente, gera backup, roda `migrate_run()`, cria o superadmin se a tabela
  `superadmins` estiver vazia, limpa opcache, faz health interno e grava estado/log.
- **Manual (dev):**
  ```bash
  php scripts/migrate.php --status   # mostra aplicadas e pendentes
  php scripts/migrate.php            # aplica as pendentes
  ```

`000` reflete o schema consolidado ao final da Sprint 8 (o baseline da Sprint 10). Mudanças
posteriores entram como migrations novas (`013`, `014`, ...) e são executadas normalmente sobre
o baseline. Não edite `000` nem `001`..`012` depois que houver banco em produção com checksum
registrado: o motor compara o checksum e falha se algum arquivo já aplicado for alterado.

> `sql/schema.sql` também representa o baseline da Sprint 8. Para instalações novas em dev,
> prefira `php scripts/migrate.php` (aplica o baseline e todas as migrations posteriores) em vez
> de importar `sql/schema.sql` diretamente.

## Banco existente antigo (Sprint 7 ou anterior)

Se o banco já existia antes da Sprint 8 e não está no schema final, atualize manualmente
uma única vez antes de ativar o deploy automático:

```bash
for f in sql/migrations/008_*.sql sql/migrations/009_*.sql sql/migrations/010_*.sql sql/migrations/011_*.sql sql/migrations/012_*.sql; do
  mysql -u SEU_USUARIO -p seu_banco < "$f"
done
php scripts/migrate_encrypt_existing.php
```

Depois disso o banco está no schema final e o baseline do runner reconhece o estado.

## Instalação manual do zero (dev, sem o runner)

```bash
mysql -u SEU_USUARIO -p seu_banco < sql/schema.sql
# ou
php scripts/migrate.php
```

## Ordem dos arquivos

1. `000_schema_inicial.sql` — Baseline: schema completo final (idempotente, sem DROP)
2. `001_schema_inicial.sql` — Tabelas base (histórico Sprint 1; marcada no baseline)
3. `002_estabelecimentos_mikrotik.sql` — Colunas MikroTik
4. `003_estabelecimentos_auth_painel.sql` — Login do painel admin
5. `004_estabelecimentos_branding.sql` — Identidade visual
6. `005_estabelecimentos_lgpd.sql` — Campos LGPD
7. `006_indices_painel.sql` — Índices de listagem
8. `007_sprint7_pull_sync.sql` — Sync Pull CGNAT
9. `008_criptografia_dados_sensiveis.sql` — Colunas criptografadas, `cpf_hash` e `cpf_last4`
10. `009_consents_e_audit_logs.sql` — Trilha LGPD (`consents`) e auditoria (`audit_logs`)
11. `010_leads_campos_modelo.sql` — `instagram`, `data_nascimento`, `genero`
12. `011_locations.sql` — Unidades independentes (`locations`) e backfill
13. `012_visits.sql` — Tabela de visitas (`visits`)
14. `013_superadmins_must_change_password.sql` — Coluna `must_change_password` (troca obrigatória no primeiro login)
15. `014_sprint11_username_redirect.sql` — Coluna `leads.hotspot_username` (username nome+4 dígitos), `locations.redirect_url` (redirecionamento pós-login) e ajuste de largura de `leads.cpf` para o CPF mascarado completo
