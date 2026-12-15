# Referência da API (v1)

A API do MegaHotSpot é baseada em REST e comunica-se exclusivamente via JSON.

## 🔑 Autenticação

Existem dois métodos de autenticação:
1.  **X-Auth-Token:** Usado pelo Portal Captivo e pelo script Pull do MikroTik. O token é o UUID da unidade (`location`) com fallback para o UUID do estabelecimento.
2.  **Sessão PHP:** Usado pelos painéis administrativos após o login.

## 🌐 CORS

- **Endpoints públicos do portal** (`sync.php`, `sync_status.php`, `visit.php`, `mac_check.php`):
  refletem `Origin` quando for `http://` + IPv4 privado (`10.0.0.0/8`, `172.16.0.0/12`,
  `192.168.0.0/16`, com porta opcional) ou uma origem de `ALLOWED_ORIGINS`. Preflight `OPTIONS`
  responde `204`, com `Vary: Origin` e sem `Access-Control-Allow-Credentials`. Nunca `*`.
- **Painel/superadmin e endpoints autenticados:** continuam restritos a `ALLOWED_ORIGINS`.
- Requisições sem `Origin` (ex.: cURL/MikroTik) seguem normalmente com `X-Auth-Token`.

---

## 📡 Endpoints Públicos (Captive Portal)

### `POST /api/v1/sync.php`
Envia os dados do lead capturado no portal para o servidor central.

**Headers:**
*   `X-Auth-Token`: `UUID-DA-UNIDADE-OU-ESTABELECIMENTO`
*   `Content-Type`: `application/json`

**Body:**
```json
{
  "nome": "Fulano de Tal",
  "cpf": "012.345.678-90",
  "whatsapp": "11999998888",
  "email": "fulano@email.com",
  "mac": "AA:BB:CC:DD:EE:FF",
  "senha_hotspot": "8888",
  "consent": true,
  "data_nascimento": "1995-04-20",
  "genero": "masculino",
  "instagram": "fulano"
}
```

**Regras principais:**
*   `cpf` é tratado como string de 11 dígitos (zero inicial preservado) e validado pelos dígitos verificadores.
*   `username` do hotspot = primeiro nome normalizado (minúsculas, sem acento, só letras) + 4 últimos dígitos do WhatsApp; colisão na mesma unidade recebe sufixo numérico (`2`, `3`, ...).
*   Senha do hotspot = 4 últimos dígitos do WhatsApp.
*   `redirect_url` (opcional na unidade) só aceita `http://` ou `https://`; vazio retorna `null`.

**Respostas:**
*   `201 Created`: Lead salvo. Retorna `hotspot_user_created`, `sync_mode`, `lead_id`, `cpf_hash`, `username` e `redirect_url`.
*   `400 Bad Request`: Dados inválidos, consentimento ausente ou URL de redirecionamento inválida.
*   `401 Unauthorized`: Token ausente.
*   `403 Forbidden`: Token inválido ou inativo.

---

### `GET /api/v1/sync_status.php`
Consulta o status de sincronização de um lead (polling do portal).

**Headers:** `X-Auth-Token`
**Query:** `cpf_hash={sha256 do CPF somente números}`

**Resposta 200:** `{"status":"pending|synced","mikrotik_synced_at":"...","username":"nome1234","redirect_url":null}`

---

### `POST /api/v1/visit.php`
Registra visita de retorno/recadastro.

**Headers:** `X-Auth-Token`, `Content-Type: application/json`
**Body:** `{"username":"nome1234","cpf_hash":"...","mac":"...","ip":"...","source":"return"}`
(também aceita `lead_id`; para compatibilidade legada aceita `username` com CPF de 11 dígitos).

**Resposta 201:** `{"status":"success","visit_id":10,"deduplicated":false,"needs_revalidation":false}`

---

### `POST /api/v1/mac_check.php`
Verifica se MAC ou CPF pertence a um lead do estabelecimento/unidade e se exige revalidação.

**Headers:** `X-Auth-Token`, `Content-Type: application/json`
**Body:** `{"cpf":"01234567890","mac":"AA:BB:CC:DD:EE:FF"}` ou `{"cpf_hash":"..."}`

**Resposta 200:** `{"status":"success","known":true,"eligible":true,"needs_revalidation":false,"lead_id":1,"cpf_hash":"...","username":"nome1234","redirect_url":null}` (nunca retorna CPF completo nem senha).

---

## 🛠️ Endpoints de Infra (MikroTik Sync)

### `GET /api/v1/pending_users.php`
Consultado pelo Scheduler do MikroTik para buscar usuários `pending` da unidade.

**Headers:** `X-Auth-Token`

**Resposta 200:**
```json
{"status":"success","total":1,"usuarios":[{"username":"emanuel4737","password":"4737","profile":"hotspot-guest"}]}
```
`username` é sempre string; leads legados pendentes recebem o username novo persistido no banco antes de sair na fila.

---

### `POST /api/v1/confirm_sync.php`
Chamado pelo MikroTik para confirmar os usernames criados/atualizados localmente.

**Headers:** `X-Auth-Token`, `Content-Type: application/json`
**Body:** `{"usernames":["emanuel4737"]}`

**Resposta 200:** `{"status":"success","received":1,"updated":1,"rejected":0}`
Rejeições são registradas no log do servidor com username mascarado (sem CPF completo).

---

## 📊 Endpoints Administrativos (Requer Sessão)

### `GET /api/v1/leads.php`
Lista os leads do estabelecimento logado com paginação, busca e filtro por unidade.

**Parâmetros:** `page`, `per_page` (padrão 50), `busca`, `location_id`.

---

### `POST /api/v1/lead_delete.php`
Exclui um lead do estabelecimento logado. Exige sessão do painel e CSRF (`X-CSRF-TOKEN` ou `csrf_token`).
**Body JSON/form:** `{"id": 123}`

*   Lead `pending`: sai imediatamente da fila de `pending_users.php`.
*   Lead `synced`: é removido do painel/banco; o usuário já criado no MikroTik pode continuar existindo até expirar ou ser removido manualmente (a resposta retorna `mikrotik_user_remains: true`).
*   A ação grava `audit_logs` com `acao = lead_delete`, CPF mascarado e sem CPF completo.

---

### `GET /api/v1/export.php`
Gera o download de um arquivo CSV com todos os leads do estabelecimento (CPF mascarado).
