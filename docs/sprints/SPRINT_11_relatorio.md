# Sprint 11 — Relatório de correções pós-homelab

## (a) O que mudou e por quê

### Correção 1 — CORS dos endpoints públicos do portal
- `config/app.php`: CORS separado em `apply_cors_headers()` (estrito, `ALLOWED_ORIGINS`) e
  `apply_portal_cors_headers()` (público do portal: `http://` + IPv4 privado `10/8`,
  `172.16/12`, `192.168/16`, com porta opcional, ou origem oficial). Reflete a origem exata,
  envia `Vary: Origin`, não usa `*` nem `Access-Control-Allow-Credentials`.
- `api/v1/sync.php`, `sync_status.php`, `visit.php`, `mac_check.php`: usam o CORS público e
  respondem preflight `OPTIONS` com `204`.
- Endpoints de painel/autenticados não recebem `Access-Control-Allow-Origin` para origem
  privada/pública fora de `ALLOWED_ORIGINS` (comportamento restrito mantido).

### Correção 2 ajustada + Alteração B — Username `nome + 4 dígitos` e CPF string
- `config/app.php`: normalização do primeiro nome, geração de username com sufixo numérico
  (`2`, `3`, ...) em colisão na mesma unidade, e resolução de username legado só em memória.
- `sql/migrations/014_sprint11_username_redirect.sql`: coluna `leads.hotspot_username` com
  índice único por estabelecimento/unidade; ajuste de largura da coluna legada `leads.cpf`
  para `VARCHAR(16)` (o CPF mascarado completo `***.***.***-XXXX` tem 16 caracteres e falhava
  em MySQL strict mode); `locations.redirect_url`; `sql/migrations/README.md` atualizado.
- `api/v1/sync.php`: persiste/reutiliza username por unidade, retorna `username` como string,
  mantém CPF em 11 dígitos com zero inicial (`cpf_hash`, `cpf_encrypted`, `cpf_last4`).
- `api/v1/pending_users.php`: devolve `username` string; lead legado pendente ganha username
  novo persistido antes de sair na fila.
- `api/v1/confirm_sync.php`: confirma por `hotspot_username` no escopo
  estabelecimento/unidade, retorna `received`/`updated`/`rejected`, registra rejeição no log
  com username mascarado e sem CPF completo.
- `api/v1/mac_check.php`, `sync_status.php`, `visit.php`: retornam username/redirect_url e
  aceitam lookup por username novo, CPF/hash e fallback legado de CPF com 11 dígitos.
- `hotspot/login.html` / `alogin.html`: usam username da API no login do MikroTik, mantêm CPF
  como string (sem coerção numérica) e preservam retorno automático/manual.
- `api/v1/router.php`: push usa o username novo.

### Alteração A — Redirecionamento pós-login por unidade
- `api/v1/location_create.php` / `location_update.php` e `superadmin/editar.php`: campo
  `redirect_url` editável no superadmin, validado (`http://`/`https://`, tamanho máximo 500,
  sem controle/espaços; `javascript:`, `data:`, `ftp:` e afins rejeitados com mensagem clara).
- URL vazia = `NULL` (libera direto). A API devolve `redirect_url` no sync/status/mac_check;
  o portal só define `dst` no formulário de login do MikroTik após o sync confirmado.

### Correção 3 — Script Pull e pacote do cliente
- `docs/mikrotik/mega-hotspot-sync.rsc`: versão validada com `output=user as-value` sem
  `keep-result`/arquivo temporário; policies `read,write,test`; `Dont Require Permissions: no`
  documentado (usar `yes` só se dono/executor não tiver as policies); sem `ftp`; placeholder
  `SUBSTITUIR_PELO_TOKEN_DA_UNIDADE`; log de confirmados/rejeitados; fila vazia em `debug`
  (sem erro/warning a cada 30s).
- `docs/mikrotik/instrucoes-pacote.txt`: instruções curtas (flash/hotspot, DNS, Walled Garden,
  script/scheduler, logs filtrados, aceite pré-login).
- `api/v1/gerar_pacote.php`: inclui `mikrotik/mega-hotspot-sync.rsc` (sem token real) e
  `LEIA-ME.txt` no ZIP da unidade.
- `docs/sprints/SPRINT_7_nat_cgnat.md` e `docs/api_reference.md` atualizados para o formato novo.

### Correção 4 — Checklist de implantação
- `docs/deploy-mikrotik.md`: checklist com as lições de campo (flash/hotspot, `/ip hotspot
  setup` sobrescrevendo, DNS sem loop, Walled Garden por `dst-host`, validação do AP, CGNAT
  sem push, teste pré-login do `/health`, cuidado com logs `system,info`/token) e Passo 10 de
  redirecionamento.

### Correção 5 — Excluir lead no painel
- `api/v1/lead_delete.php`: POST autenticado com CSRF, delete no escopo do estabelecimento,
  auditoria `lead_delete` com CPF mascarado, `hotspot_username`, status, flag
  `mikrotik_user_remains` e e-mail do admin (`ator_email`; sem CPF completo).
- `admin/index.php`: botão **Excluir** com confirmação (aviso extra para lead já synced),
  chamada ao endpoint e recarga da lista.
- `api/v1/login.php`: guarda `admin_email` na sessão para identificar quem excluiu.
- Lead `pending` sai da fila do pull imediatamente. Lead `synced` é removido do painel/banco e
  a resposta/auditoria registra que o usuário pode permanecer no MikroTik até expirar/remover.

## (b) Testes executados e resultado

Ambiente: host PHP 8.5 para lint/unitários; integração em Docker com PHP 8.3 + MySQL 8.0 e
migrations `000` + `013` + `014` aplicadas em banco vazio.

- `php tests/sprint11_unit_tests.php` — **73 passed, 0 failed** (CORS/gateway privado,
  redirecionamento válido/vazio/inválido, normalização de username, CPF com zero inicial,
  script sem keep-result/arquivo, placeholder, docs/checklist).
- `php tests/sprint8_unit_tests.php` — **34 passed, 0 failed** (regressão).
- `php tests/sprint11_integration_tests.php` — **145 passed, 0 failed**:
  - preflight `OPTIONS` 204 com `ACAO`/`Vary`/sem credenciais em `sync.php`,
    `sync_status.php`, `visit.php`, `mac_check.php` para `http://172.16.0.1`,
    `http://192.168.88.1`, `http://10.0.0.1`; origem pública negada; endpoint de painel sem
    `ACAO` para origem pública e para gateway privado;
  - cadastro com CPF `012.345.678-90` (zero inicial): hash/criptografia/`cpf_last4` corretos,
    username `emanuel4737` string no JSON, `pending_users` → `confirm_sync` → `synced` →
    fila zera (sem loop), retorno via `mac_check` por CPF zero e `visit` por username;
  - dois/três clientes com mesmo primeiro nome e mesmos 4 dígitos: `emanuel4737`,
    `emanuel47372`, `emanuel47373`;
  - compatibilidade legada: lead synced sem username usa CPF em memória (não persiste CPF);
    lead pending legado recebe/persiste username novo e confirma;
  - `redirect_url`: criação/atualização válida, vazia (`null`), rejeição de `javascript:`,
    `data:`, `ftp:` e URL com espaço com mensagem clara; API devolve URL atualizada/null;
  - exclusão de lead `pending` pelo endpoint do painel: exige CSRF, remove do banco e da fila,
    zera métrica de pendentes, audita com CPF mascarado e `ator_email`; exclusão de lead
    `synced` retorna `mikrotik_user_remains: true`; tentativa de excluir lead de outro
    estabelecimento retorna 404;
  - ciclo Pull simulado via API (pending → confirm → vazio success sem erro);
  - ZIP do pacote contém `hotspot/login.html`, `mikrotik/mega-hotspot-sync.rsc` com
    placeholder (sem token real) e `LEIA-ME.txt` com instruções.
- `bash scripts/verificar_pre_deploy.sh` — **tudo OK**.

Limitação do ambiente: não há RouterOS real disponível no desenvolvimento; o script foi
validado estaticamente (conteúdo/policies/placeholder/ausência de arquivo e `keep-result`) e o
fluxo de pull foi exercitado via API simulando o ciclo. O teste manual + scheduler no
MikroTik continua sendo o aceite de campo.

## (c) Passos de campo para o Emanuel

1. Fazer backup/export do banco antes do deploy (migration `014`).
2. Remover o workaround `http://172.16.0.1` de `ALLOWED_ORIGINS` no `.megahotspot.env` e
   confirmar que o cadastro pelo portal continua funcionando só com o CORS de gateway privado.
3. Após validar, **excluir o cliente/unidade de teste e o token exposto**; nunca reutilizar
   esse token. Gerar novo pacote ZIP para a unidade de teste/produção.
4. No MikroTik: substituir o script pelo `mikrotik/mega-hotspot-sync.rsc` do ZIP,
   trocar o placeholder pelo token da unidade, manter policy `read,write,test`, remover `ftp`
   (e `keep-result`/arquivo), deixar `Dont Require Permissions: no` salvo se o dono/executor
   não tiver essas policies. Testar manualmente (`/system script run mega-hotspot-sync`) e
   conferir scheduler de 30s e `/log print where topics~"script"` (nunca colar log
   `system,info`).
5. Retestar cadastro completo com CPF começando por zero e sem zero, confirmar username
   `nome+4dígitos` no MikroTik, navegação liberada e fim do loop de `pending`. Testar também
   dois clientes com mesmo primeiro nome/4 dígitos, login de retorno e exclusão de um lead
   `pending` pelo painel.
6. Opcional: configurar a URL de redirecionamento pós-login em Super-Admin → Editar cliente →
   Unidade; testar URL válida, vazia e rejeição de URL inválida no navegador do celular.

## (d) Desvios do plano e observações

- O plano citava `if (strlen($username) !== 11) continue;` em `confirm_sync.php`, mas o código
  real anterior não tinha essa linha; a implementação seguiu o fluxo novo de username
  persistido, com contagem de confirmados/rejeitados e log mascarado.
- `redirect_url` foi editável apenas no superadmin (o plano permitia superadmin e/ou painel do
  estabelecimento). A exclusão de lead foi implementada no painel do estabelecimento (o plano
  permitia painel e/ou superadmin).
- A migration `014` também amplia `leads.cpf` de `VARCHAR(14)` para `VARCHAR(16)`: o formato
  mascarado real da Sprint 8 (`***.***.***-XXXX`) tem 16 caracteres e fazia o `sync.php` falhar
  em MySQL strict mode; é a coluna legada mascarada, sem alterar `cpf_hash`/`cpf_encrypted`.
- O `audit_logs` não possui id de usuário do painel admin na sessão atual; a exclusão grava
  `ator_tipo='admin'`, `ator_id=NULL` e `ator_email` em `detalhes` para identificar quem
  excluiu sem inventar schema.
