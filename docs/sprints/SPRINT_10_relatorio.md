# Sprint 10 — Relatório do executor (deploy 100% automático)

**Data:** 2026-12-14
**Branch:** `deploy-automatico` (a partir da `main` `4eaa402`)
**Plano:** `docs/sprints/SPRINT_10_ deployautomatico.md`
**Guia:** `docs/deploy-automatico.md`
**SPEC:** 1.4 — Sprint 10

---

## 1. Arquivos entregues

| Arquivo | Situação |
|---|---|
| `scripts/deploy_runner.php` | Criado — runner CLI (403 via web), lock, hash de mudança, valida env (só nomes), backup, migrations, seed, opcache, health interno, estado JSON e log |
| `scripts/migrate.php` | Criado — motor de migrations com `schema_migrations`, checksum SHA-256, baseline marcado e CLI (`--status`) |
| `sql/migrations/000_schema_inicial.sql` | Criado — baseline idempotente (sem `DROP`, `CREATE TABLE IF NOT EXISTS`) |
| `sql/migrations/001`..`012` | Mantidas sem alteração; marcadas como aplicadas no baseline |
| `sql/migrations/013_superadmins_must_change_password.sql` | Criada — coluna `must_change_password` (primeiro login) |
| `superadmin/assets/superadmin.css` | Criado — CSS local do Super Admin, sem framework/CDN |
| `superadmin/trocar_senha.php` + `api/v1/superadmin_password.php` | Criados — troca de senha obrigatória no primeiro login e opcional depois |
| `superadmin/login.php`, `novo.php`, `editar.php`, `index.php` | Reescritos sem Bootstrap CDN, mantendo campos e comportamentos |
| `sql/migrations/README.md` | Atualizado com a decisão do baseline e o caminho para banco legado |
| `api/v1/health.php` + `api/v1/.htaccess` | Criados — `GET /api/v1/health` (200 `{"status":"ok"}` / 503 `{"status":"error"}`) |
| `.github/workflows/deploy-check.yml` | Criado — fiscal externo pós-push na `main` (até 18 tentativas a cada 20 s) |
| `config/app.php` | `PAINEL_BASE_URL` e `API_BASE_URL` vindos do ambiente, com padrão de produção |
| `config/env.php` | Procura `.megahotspot.env` em `MEGAHOTSPOT_ENV_FILE`, um nível acima da raiz do site e no `HOME` |
| `.env.example` | Todas as 12 chaves obrigatórias, sem valores reais |
| `docs/deploy-automatico.md` | Guia curto: configuração única, fluxo, log, rollback, problemas |
| `SPEC.md`, `TASKS.md` | Registrada a decisão e as tarefas da Sprint 10 |
| `docs/deploy-hostinger.md` | Nota no topo apontando para o fluxo automático |

---

## 2. Decisões registradas

1. **Baseline (000):** o `sql/schema.sql` tem `DROP TABLE` no início; a migration `000` foi
   criada sem esses `DROP` e com `CREATE TABLE IF NOT EXISTS`, para nunca ser destrutiva.
   As `001`..`012` contêm `ALTER TABLE ADD COLUMN` (não idempotentes no MySQL) e por isso são
   **marcadas como aplicadas** pelo motor na primeira execução, com checksum SHA-256.
   - Banco vazio → aplica `000`, marca `001`..`012`.
   - Banco legado já no schema final → `000` é no-op, marca `001`..`012` (testado: superadmin
     existente preservado).
   - Banco legado anterior à Sprint 8 → o motor para com erro e indica atualização manual
     (README), para não pular migrations necessárias.
2. **Detecção de mudança:** hash SHA-256 de `sql/migrations/*.sql` + `sql/schema.sql` (se
   existir) + `VERSION` (se existir). Mudança só de código PHP não dispara migration.
3. **Pasta base de estado/lock/log/backups:** a pasta do `.megahotspot.env` (um nível acima de
   `public_html/`, ou `HOME`, conforme o layout da conta). Ficam lá
   `.megahotspot-deploy-state.json`, `.megahotspot-deploy.log`, `.megahotspot-deploy.lock` e
   `backups/`.
4. **Backup:** usa `mysqldump` se disponível; senão dump via PHP/PDO (testado no container
   PHP sem `mysqldump`). Só roda quando há migration pendente e o banco já tem tabelas.
   Mantém os 10 últimos.
5. **Seed/superadmin:** cria com `SUPERADMIN_EMAIL` + `password_hash(SUPERADMIN_PASSWORD)` se
   `superadmins` estiver vazia; nunca recria nem altera. O usuário nasce com
   `must_change_password = 1` e o primeiro login obriga a definir uma senha nova (ver seção 7).
6. **Health:** exige `APP_ENCRYPTION_KEY` válida, conexão com o banco e as 8 tabelas de negócio
   + `schema_migrations`. Resposta sempre genérica.
7. **Acesso web:** `scripts/deploy_runner.php` responde 403 fora de CLI; `scripts/` continua
   bloqueada no `.htaccess` da raiz.

---

## 3. Testes de aceite em dev (§7, itens 1–8) — resultados observados

Ambiente: PHP 8.3 em container + MySQL 8.0.46 em container; banco `megahotspot_test`; estado e
env em diretório temporário fora do repositório (via `MEGAHOTSPOT_ENV_FILE`).

| # | Teste | Resultado |
|---|---|---|
| 1 | `php -l` em todos os arquivos PHP (PHP 8.3) | ✅ sem erros |
| 2 | Banco vazio → `php scripts/deploy_runner.php` | ✅ exit 0; 9 tabelas criadas (8 de negócio + `schema_migrations`); `000` aplicada; `001`..`012` marcadas; superadmin criado (`$2y$10$…`); estado `ok`; log sem segredos |
| 3 | Rodar o runner de novo sem mudança | ✅ exit 0, nenhuma saída, state/log sem alteração, nada no banco |
| 4 | Adicionar migration de teste `013_...` → rodar 2x | ✅ 1º run: backup gerado + só a 013 executada + estado `ok` com `migrations_run: ["013_..."]`; 2º run: nada executado, 14 registros inalterados. Migration de teste removida depois |
| 5 | Remover `CRON_TOKEN` do env e forçar detecção | ✅ exit 2; log/estado: `Variáveis de ambiente obrigatórias ausentes: CRON_TOKEN`; grep por senha/email/token/key no log e no estado: 0 ocorrências |
| 6 | Acessar `scripts/deploy_runner.php` pelo navegador | ✅ HTTP 403 (`cli-server` SAPI => guarda CLI); no Apache local, `/scripts/deploy_runner.php` => 403 pelo `.htaccess` |
| 7 | `GET /api/v1/health` | ✅ com banco/env ok: `200 {"status":"ok"}`; banco ausente: `503 {"status":"error"}` sem SQLSTATE/caminho/segredo; POST => 405; rewrite `/api/v1/health` → `health.php` validado no Apache |
| 8 | Greps de segurança no diff | ✅ ver seção 4 |

Extras verificados: `php scripts/migrate.php --status` lista as 13 migrations; `migrate.php`
rodado 2x seguidas não executa nada; path de banco legado no schema final preservou o
superadmin e registrou 14 linhas em `schema_migrations`.

---

## 4. Verificação de segurança (item 8)

- `php -l` (PHP 8.3): OK.
- `megatecnologias.com.br` em código/portal/docs operacionais: nenhum.
- `Access-Control-Allow-Origin: *`: nenhum.
- CDN externo em `admin/`, `hotspot/`, `api/` e `superadmin/`: nenhum.
- Segredos no diff: nenhum (valores de teste ficaram apenas em `/tmp`, fora do repositório).
- `bash scripts/verificar_pre_deploy.sh`: OK.

---

## 5. Configuração única no hPanel (§5) — pendente com o Emanuel

1. [ ] Subdomínios `painel` e `api` → pasta `public_html`, com SSL (DNS A se externo).
2. [ ] Banco `u<id>_MegaHotSpot` + usuário `u<id>_dbadmin` com todos os privilégios.
3. [ ] `.megahotspot.env` um nível acima de `public_html`, permissão 600, com as 12 chaves.
4. [ ] Cron a cada 1 minuto apontando para `scripts/deploy_runner.php`.
5. [ ] Conferir hPanel → Implantações: repositório, branch `main`, pasta `public_html`, auto deploy.

**Comando de cron (modelo — trocar `<id>` e confirmar o caminho do PHP e da pasta que o hPanel
mostrar; o agente não tem acesso ao hPanel para confirmar os caminhos reais):**

```text
/usr/bin/php /home/u<id>/domains/megatecnologias.com/public_html/scripts/deploy_runner.php >> /home/u<id>/.megahotspot-deploy.log 2>&1
```

Se o hPanel mostrar PHP versionado (ex.: `/usr/bin/php8.3` ou caminho `alt/php83`) ou outro
layout de pasta, usar o caminho exibido por ele. Se o intervalo mínimo do cron for maior que
1 minuto, usar o menor permitido e registrar no guia.

---

## 6. Testes em produção (§7, itens 9–15) — não executados

Não foram executados: dependem da configuração única no hPanel e do merge desta branch na
`main`, que o plano condiciona à confirmação do Emanuel. Nada é afirmado sobre produção.

Pendências após o merge:
- [ ] 9. Push na `main` → implantação concluída no hPanel.
- [ ] 10. Em até ~2 min, `https://api.megatecnologias.com/api/v1/health` responde ok.
- [ ] 11. `https://megatecnologias.com` redireciona e abre o painel.
- [ ] 12. Login do superadmin com senha inicial.
- [ ] 13. Criar estabelecimento + location de teste, gerar pacote com `api.megatecnologias.com`, testar sync de lead e visita.
- [ ] 14. GitHub Actions verde no commit da `main`.
- [ ] 15. Segundo push na `main` → deploy repete sem recriar tabela, sem resetar superadmin e sem erro.

---

## 7. Pendências resolvidas nesta rodada

1. **Super Admin sem CDN/framework:** `superadmin/login.php`, `novo.php`, `editar.php` e
   `index.php` não carregam mais Bootstrap 5 nem Bootstrap Icons. O estilo vem de
   `superadmin/assets/superadmin.css` (CSS puro, versionado). Campos, ids, endpoints e
   comportamentos de JS foram mantidos; o visual segue o tema escuro já usado no painel.
2. **Troca de senha no primeiro login:** migration `013_superadmins_must_change_password.sql`
   adiciona `must_change_password TINYINT(1) NOT NULL DEFAULT 0`.
   - O seed do runner insere o superadmin inicial com `must_change_password = 1`.
   - `superlogin.php` devolve/armazena a marca na sessão; `superadmin/auth.php` redireciona
     para `superadmin/trocar_senha.php` enquanto a marca estiver ativa.
   - `api/v1/superadmin_password.php` exige sessão + CSRF, confere a senha atual, grava a nova
     com `password_hash()`, zera a marca e registra `superadmin_password_change` em
     `audit_logs`.
   - O link "Alterar senha" no painel permite trocar a senha a qualquer momento.
3. **Migrations posteriores ao baseline:** o motor agora marca apenas `001`..`012` no primeiro
   run e executa `013+` normalmente. Isso corrige o caso de uma migration nova ser registrada
   sem ser aplicada em banco vazio/legado.

Testes executados após as mudanças (PHP 8.3 + MySQL 8.0 em container):
- `php -l` em todos os PHP: OK.
- Banco vazio → `000` + `013` aplicadas, `001`..`012` marcadas, superadmin com
  `must_change_password = 1`.
- Migration `013` reaplicada por engano não ocorre (checksum/pendências).
- `superadmin_password.php`: sem sessão 401, sem CSRF 403, senha atual errada 401, troca válida
  200, `must_change_password` → 0 e linha em `audit_logs`.
- Login do superadmin marca a sessão; `auth.php` redireciona ao painel de troca; após a troca
  o painel abre.
- Páginas `index.php`, `novo.php`, `editar.php?id=1`, `trocar_senha.php` e `login.php`
  renderizam HTTP 200 com sessão válida; CSS local responde `text/css`; nenhum CDN no HTML.
- Nenhum `cdn.jsdelivr`, `unpkg` ou `cdnjs` em `superadmin/`.
