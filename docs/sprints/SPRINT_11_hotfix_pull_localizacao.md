# Sprint 11 — Hotfix: pull 500 e lead criado em "Padrão"

## 1. Sintoma

Em produção, depois do cadastro pelo portal do MikroTik:

1. o lead aparecia no painel com a unidade **"Padrão"** (ou seja,
   `leads.location_id` gravado como `NULL`), em vez da unidade do portal;
2. o pull do roteador (`GET /api/v1/pending_users.php` com token válido) passava
   a responder **HTTP 500** enquanto existia lead pendente, e o usuário nunca era
   criado no hotspot.

O 500 não deixava rastro: nenhum endpoint registrava a exceção no log do
servidor. Sem acesso a log/banco de produção, o diagnóstico foi feito por
reprodução local (PHP 8.3 + MySQL 8, mesma árvore do `main`).

## 2. Diagnóstico (reprodução local)

O caminho autenticado do pull **não** falhava por token, migration ou ambiente:
com token inválido a API já respondia `403`, e `resolve_token_context()` e as
colunas da migration `014` funcionavam. A falha estava no processamento dos
leads:

| Cenário reproduzido | Comportamento |
|---|---|
| Lead com `location_id = NULL` e token do **estabelecimento** | `200`, username gerado (`emanuel1234`) |
| Dois leads homônimos em unidades diferentes, pull com token do estabelecimento | `200`, mas **username duplicado** no mesmo lote |
| `hotspot_username` legado com espaço à direita / caixa alta | colisão com o índice único `uq_leads_estab_location_username` (MySQL `1062`) → exceção |
| Recadastro com token do estabelecimento (`location_id = NULL`) | username é regerado no escopo `NULL`; o `ON DUPLICATE KEY UPDATE` grava esse valor no lead que está numa unidade onde o username já existe → `1062` → **500** |
| Duas execuções do pull em paralelo (scheduler + manual) | segunda gravação do mesmo username → `1062` → **500** |

### Causa raiz

1. **Token legado do estabelecimento não resolvia unidade.**
   `resolve_token_context()` caía no fallback de `estabelecimentos.cliente_token`
   devolvendo `location_id = NULL`. Todo lead cadastrado por um pacote gerado com
   esse token nascia sem unidade ("Padrão") e, no pull da unidade, era invisível.
2. **Username gerado no escopo errado.** `generate_hotspot_username()` só olhava
   `location_id IS NULL` quando o contexto era `NULL`, então o mesmo username podia
   já existir dentro da unidade onde o lead realmente estava — colisão no índice
   único na hora do `UPDATE`.
3. **Sem tratamento de `1062`.** `ensure_lead_hotspot_username()` e o upsert de
   `sync.php` gravavam direto. Qualquer colisão (corrida entre pulls, dado legado
   com espaço/caixa alta) virava exceção e HTTP 500.
4. **Erros internos não eram registrados.** Nenhum `catch (Throwable)` dos
   endpoints públicos escrevia no log, então um 500 em produção era invisível.
5. **UI induzia ao token errado.** `superadmin/editar.php` mostrava o token do
   estabelecimento no topo e um botão "Download Pacote ZIP (Fallback)", enquanto o
   token da unidade ficava na seção 5. O pacote gerado com o token do
   estabelecimento era exatamente o que criava leads em `NULL`.

## 3. Correção

### 3.1 Resolução de contexto e unidade (`config/app.php`)

- `establishment_single_active_location()`: devolve a única unidade ativa do
  estabelecimento (ou `null` com 0 ou 2+ unidades).
- `resolve_token_context()`: no fallback do token do estabelecimento, quando existe
  **uma única unidade ativa**, o contexto assume essa unidade (id, nome, MikroTik e
  `redirect_url`). Se a unidade ainda não tem IP próprio, mantém a configuração do
  estabelecimento (setups legados não mudam de comportamento). Com 0 ou 2+ unidades
  ativas, `location_id` continua `NULL` (ambíguo — precisa do token da unidade).
- `generate_hotspot_username()`: com `location_id` informado, unicidade é da
  unidade; com `NULL`, passa a valer o **estabelecimento inteiro** (um único
  roteador recebe todas as unidades nesse modo). Usernames existentes são
  comparados com `TRIM` + minúsculas, igual ao `utf8mb4_unicode_ci` do índice.
- `ensure_lead_hotspot_username()`: tenta persistir com sufixo novo em caso de
  `1062` (até 6 tentativas) e devolve o valor realmente gravado no banco.
- `is_duplicate_key_error()` e `log_internal_error()` (novos):
  - detectam `1062`/`Duplicate entry ... uq_leads_estab_location_username`
    (e o `UNIQUE` do SQLite nos testes);
  - registram o erro em `error_log` e em `logs/app.log` (403 na web, `*.log` no
    `.gitignore`, rotação em ~1 MB), com CPF de 11 dígitos mascarado.

### 3.2 Pull resiliente (`api/v1/pending_users.php`)

- Cada lead é processado em `try/catch` próprio: um dado legado corrompido é
  registrado no log e o pull continua com os outros.
- Leads pendentes com `location_id = NULL` são "adotados" pela unidade do token
  quando ela é a única ativa (se o username colidir, é limpo e regerado no escopo
  correto). O usuário que já existia antes do hotfix passa a sincronizar.
- Username repetido no mesmo lote é descartado (o roteador sobrescreveria a senha
  do primeiro).
- O `catch` externo responde `500` genérico **e** registra a exceção.

### 3.3 Escrita do lead (`api/v1/sync.php`)

- O upsert repete com sufixo em caso de `1062` (máx. 5 tentativas) em vez de 500.
- Falha de push para o MikroTik (que já não derrubava o cadastro) agora fica
  registrada no log em vez de falhar em silêncio.

### 3.4 Log de erros internos em todos os endpoints públicos

Todos os `catch (Throwable)` que respondem 500 passaram a chamar
`log_internal_error()`: `sync`, `pending_users`, `confirm_sync`, `sync_status`,
`visit`, `mac_check`, `leads`, `lead_delete`, `export`, `gerar_pacote`, superadmin
(`superlogin`, `superadmin_password`, `estabelecimento_*`, `location_*`). A
resposta ao cliente continua genérica (sem `SQLSTATE`, caminho ou dado pessoal).

### 3.5 Pacote e painel do Super-Admin

- `api/v1/gerar_pacote.php?id=<estab>`: com uma única unidade ativa, o pacote
  legado usa o **token/nome da unidade** (o portal deixa de criar lead em "Padrão").
- `superadmin/editar.php`: o botão de pacote legado só aparece quando **não há**
  unidade ativa, o token do estabelecimento é rotulado como **legado** e o texto
  orienta usar o Token da Unidade (seção 5, onde já existe "Pacote ZIP" por unidade).
- `docs/deploy-mikrotik.md`: nota sobre o fallback e o motivo de preferir o token
  da unidade.

### 3.6 Migration `015_backfill_pending_lead_location.sql`

Para os leads que **já** nasceram em "Padrão":

- quando o estabelecimento tem exatamente uma unidade ativa: `hotspot_username` é
  limpo e `location_id` recebe essa unidade;
- `consents` / `visits` desses leads acompanham a unidade;
- leads já `synced` e estabelecimentos com 0 ou 2+ unidades ativas **não** são
  tocados (não há como saber a unidade).

A migration é aplicada pelo motor `scripts/migrate.php` (`schema_migrations` com
checksum), validada em banco vazio e com dados.

## 4. Testes executados

| Teste | Resultado |
|---|---|
| `php tests/sprint11_pull_location_unit_test.php` (novo — SQLite em memória + helpers) | **35 passed, 0 failed** |
| `TEST_BASE_URL=… php tests/sprint11_pull_integration_test.php` (novo — PHP + MySQL reais) | **32 passed, 0 failed** |
| `php tests/sprint11_integration_tests.php` | **145 passed, 0 failed** |
| `php tests/sprint11_unit_tests.php` | **73 passed, 0 failed** |
| `php tests/sprint11_cors_deploy_test.php` | **141 passed, 0 failed** |
| `bash scripts/verificar_pre_deploy.sh` | **tudo OK** |
| `php scripts/migrate.php` em banco vazio (000 baseline + 013/014/015) | **4 migrations aplicadas, sem erro** |
| Reaplicação da 015 em banco com lead pendente `location_id = NULL` | **lead movido para a unidade e username limpo**; lead `synced` intacto |

Cobertura dos testes novos:

- token do estabelecimento resolve para a única unidade ativa (inclusive
  MikroTik/redirect) e mantém `NULL` com 0 ou 2+ unidades;
- cadastro com **CPF começando por zero** via token do estabelecimento: `201`,
  lead na unidade, `username = nome + 4 dígitos`, senha de 4 dígitos no pull;
- pull devolve `200` com lead legado `NULL`, senha criptografada corrompida e
  username legado colidente (sem 500, sem username duplicado no lote);
- ciclo `pull → confirm_sync → synced` zera a fila (sem loop de pendências);
- erro interno responde 500 genérico **e** aparece em `logs/app.log`.

## 5. Checklist de deploy

1. [ ] Aprovar a publicação (`main`; push dispara webhook/deploy runner).
2. [ ] Backup/export do banco antes do deploy (o runner também gera backup).
3. [ ] Conferir no hPanel que a migration `015` foi aplicada
       (`schema_migrations`).
4. [ ] `bash scripts/verificar_producao.sh` → 0 falhas (health/build/CORS).
5. [ ] No painel: unidade do cliente ativa e **Token da Unidade** copiado para o
       script do MikroTik (`SUBSTITUIR_PELO_TOKEN_DA_UNIDADE`).
6. [ ] Regerar o pacote ZIP pela unidade (seção 5 do Super-Admin) se o portal atual
       foi gerado com o token legado.

## 6. Critérios de aceite (produção)

- [ ] CPF começando por zero cadastra pelo portal e sincroniza sozinho.
- [ ] Username no MikroTik = primeiro nome normalizado + 4 últimos dígitos.
- [ ] Lead aparece no painel na unidade da loja (nunca em "Padrão").
- [ ] `GET /api/v1/pending_users.php` retorna `200` com o token em uso.
- [ ] Nenhum `Access-Control-Allow-Origin` improvisado / IP privado em
      `ALLOWED_ORIGINS`.
- [ ] Qualquer 500 futuro deixa registro em `logs/app.log` (e no log do PHP).
