# SPEC — Mega Hotspot SaaS
**Metodologia:** Specification-Driven Development (SDD)  
**Versão:** 1.4 — Sprint 10 (Deploy automático + pendências resolvidas)  
**Data:** 2026-12-14  

---

## 1. Visão Geral do Produto

Plataforma SaaS multi-tenant para **captura de leads e controle de visitas via portal captivo Wi-Fi** com MikroTik Hotspot.

### Problema que resolve
Estabelecimentos comerciais (restaurantes, lojas, academias, clínicas) têm clientes conectando ao Wi-Fi sem capturar nenhum dado nem medir frequência de retorno. Este sistema transforma cada conexão em um lead qualificado (nome, CPF protegido por criptografia, WhatsApp, e-mail opcional, Instagram opcional, data de nascimento, gênero) e registra cada visita por unidade (`location`), acessível via painel web com link direto para WhatsApp.

### Atores do sistema
| Ator | Descrição |
|---|---|
| **Usuário Final** | Cliente do estabelecimento que quer Wi-Fi grátis |
| **Dono do Estabelecimento** | Acessa o painel para ver leads, frequência de visitas e exportar CSV |
| **Super Admin** | Mega Tecnologias — cadastra e gerencia estabelecimentos e unidades (`locations`) |

---

## 2. Stack Tecnológica

| Camada | Tecnologia |
|---|---|
| Linguagem | PHP 8.x (funcional/procedural limpo, sem frameworks) |
| Banco de dados | MySQL (InnoDB, utf8mb4) |
| Servidor | Hostinger Business Plan |
| Domínio API | https://api.megatecnologias.com |
| Domínio Painel | https://painel.megatecnologias.com |
| Router | MikroTik RouterOS 7.22.3 |
| Frontend | HTML + Vanilla CSS + Vanilla JS (sem frameworks, sem CDN externo) |
| Criptografia em repouso | OpenSSL AES-256-GCM (chave em `APP_ENCRYPTION_KEY`) + SHA-256 para lookup de CPF |
| Deploy | Git + webhook do GitHub → `public_html/` na Hostinger (branch `main`) + cron `scripts/deploy_runner.php` (Sprint 10) |
| Variáveis de ambiente | `getenv()` + arquivo `~/.megahotspot.env` fora do `public_html/` (Sprint 9) |

---

## 3. Arquitetura do Sistema

```
┌─────────────────────────────────────────────────────────┐
│                   MIKROTIK ROUTEROS 7                   │
│  ┌─────────────────────────────────────────────────┐   │
│  │  Hotspot Server → serve /hotspot/*.html          │   │
│  │  REST API → :443/rest/ip/hotspot/user            │   │
│  │  Scheduler (30s) → pull /api/v1/pending_users    │   │
│  └─────────────────────────────────────────────────┘   │
└───────────────────┬──────────────────────┬──────────────┘
                    │ browser / scheduler   │ cURL do servidor
                    ▼                       ▼
┌─────────────────────────────────────────────────────────┐
│         HOSTINGER — api.megatecnologias.com             │
│                                                         │
│  /api/v1/sync.php          ← cadastro/atualização lead  │
│  /api/v1/sync_status.php   ← polling status MikroTik    │
│  /api/v1/visit.php         ← registro de visitas        │
│  /api/v1/mac_check.php     ← elegibilidade retorno MAC  │
│  /api/v1/pending_users.php ← pull CGNAT                 │
│  /api/v1/confirm_sync.php  ← confirmação pull CGNAT     │
│  /api/v1/login.php         ← auth do painel admin       │
│  /api/v1/leads.php         ← listagem JSON + métricas   │
│  /api/v1/export.php        ← exportação CSV mascarada   │
│  /api/v1/router.php        ← service MikroTik REST API  │
│                                                         │
│  /admin/                   ← painel dos clientes        │
│  /superadmin/              ← painel do super-admin      │
│                                                         │
│  MySQL: banco configurado via variáveis de ambiente     │
└─────────────────────────────────────────────────────────┘
                    ▲
                    │ login via browser
┌─────────────────────────────────────────────────────────┐
│     painel.megatecnologias.com                          │
│     Dono do estabelecimento + Super Admin               │
└─────────────────────────────────────────────────────────┘
```

---

## 4. Fluxo de Negócio Completo

### 4.1 Primeiro acesso do usuário final
> **Regra imutável v1:** Usuário no MikroTik = CPF somente números (ex.: `52998224725`). Senha = 4 últimos dígitos do **WhatsApp**.

```
1. Usuário conecta no Wi-Fi da unidade (location)
2. MikroTik intercepta HTTP e redireciona para login.html
3. login.html exibe aba "Primeiro Acesso"
4. Usuário preenche:
   - Nome completo (obrigatório)
   - CPF (obrigatório, validado)
   - WhatsApp com DDD (obrigatório, 10-11 dígitos)
   - E-mail (opcional)
   - Instagram (opcional; se preenchido, sem '@' inicial e sem espaços)
   - Data de nascimento (obrigatória, idade mínima de 13 anos)
   - Gênero (obrigatório: feminino, masculino, outro, prefiro_nao_informar)
   - Checkbox de consentimento LGPD (obrigatório)
5. JavaScript no browser:
   a. Valida todos os campos e consentimento
   b. Extrai senha = últimos 4 dígitos numéricos do WhatsApp
   c. POST para /api/v1/sync.php com X-Auth-Token da unidade (ou fallback do estabelecimento)
6. sync.php:
   a. Valida X-Auth-Token → identifica location + estabelecimento ativos
   b. Revalida consentimento LGPD (retorna 400 se não consentido)
   c. Normaliza CPF → gera cpf_hash (SHA-256), cpf_last4 e cpf_encrypted (AES-256-GCM)
   d. Criptografa senha_hotspot (AES-256-GCM)
   e. Faz UPSERT em leads (chave única: estabelecimento_id + cpf_hash)
   f. Grava linha em consents (versão '1.0', IP, user-agent) e audit_logs
   g. Grava linha em visits com source='first' (ou 'recadastro' se atualização)
   h. Tenta push via MikroTik REST API (timeout 5s); se falhar, mantém status 'pending'
   i. Retorna 201 com hotspot_user_created, sync_mode e cpf_hash
7. JavaScript:
   a. Se hotspot_user_created == true → submete form oculto ao MikroTik imediatamente
   b. Se hotspot_user_created == false (ex.: CGNAT) → faz polling em GET /api/v1/sync_status.php?cpf_hash=... a cada 3s por até 35s
   c. Quando status == 'synced' → submete form ao MikroTik (salva credencial local para retorno rápido opcional)
   d. Se status == 'error' ou expirar 35s → exibe aviso claro com botão "Tentar novamente"
```

### 4.2 Retorno do usuário (automático por MAC/cookie e manual)
```
1. MikroTik redireciona para login.html com $(mac) e $(ip)
2. Se o dispositivo possuir MAC já vinculado ao local e credencial/cookie local válido:
   a. Portal consulta POST /api/v1/mac_check.php (com X-Auth-Token)
   b. Se needs_revalidation == true (> 6 meses sem atualizar) → abre aba de atualização/revalidação (ver 4.3)
   c. Se elegível e válido → registra visita (POST /api/v1/visit.php, source='return') e submete login ao MikroTik sem redigitar CPF + senha
   Limitação conhecida: iOS e Android modernos utilizam MAC aleatório por rede/sessão; quando o MAC mudar ou o cookie expirar, o fluxo cai automaticamente no login manual.
3. Login manual (aba "Já tenho cadastro"):
   a. Usuário informa CPF + 4 últimos dígitos do WhatsApp
   b. Portal consulta status/revalidação; se > 6 meses, abre aba de recadastro
   c. Caso contrário, registra visita (source='return') e submete ao MikroTik (alogin.html também confirma visita de retorno se ainda não registrada)
```

### 4.3 Recadastro e revalidação periódica (6 meses — Marco Civil)
```
1. Prazo de revalidação: 6 meses a partir de COALESCE(data_atualizacao, data_cadastro)
2. Quando um lead com > 6 meses retorna (via MAC ou login manual) ou faz novo envio:
   a. API sinaliza needs_revalidation = true
   b. Portal abre a aba de atualização com mensagem informativa para confirmar/atualizar dados (WhatsApp, e-mail, Instagram, nascimento, gênero) e renovar o consentimento LGPD
   c. Ao enviar, sync.php atualiza data_atualizacao = NOW(), grava novo consentimento, registra visita com source='recadastro' e renova usuário no MikroTik
```

---

## 5. Modelo de Dados — Schema Completo

### Tabela: `superadmins`
```sql
CREATE TABLE `superadmins` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `email`         VARCHAR(255) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `criado_em`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `estabelecimentos`
```sql
CREATE TABLE `estabelecimentos` (
  `id`                         INT AUTO_INCREMENT PRIMARY KEY,
  `cliente_token`              CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4 — fallback de X-Auth-Token',
  `nome`                       VARCHAR(255) NOT NULL,
  `logo_url`                   VARCHAR(500) DEFAULT NULL,
  `email_login`                VARCHAR(255) NOT NULL UNIQUE,
  `password_hash`              VARCHAR(255) NOT NULL,
  -- Integração MikroTik (legado / fallback para primeira location)
  `mikrotik_ip`                VARCHAR(45) NOT NULL DEFAULT '',
  `mikrotik_port`              SMALLINT UNSIGNED NOT NULL DEFAULT 443,
  `mikrotik_api_user`          VARCHAR(100) NOT NULL DEFAULT '',
  `mikrotik_api_pass`          VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Legado — não gravar em texto puro',
  `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL COMMENT 'AES-256-GCM base64',
  `mikrotik_profile`           VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest',
  -- Branding (portal captivo)
  `cor_primaria`               VARCHAR(7)   NOT NULL DEFAULT '#6C63FF',
  `cor_secundaria`             VARCHAR(7)   NOT NULL DEFAULT '#4CAF50',
  `cor_fundo1`                 VARCHAR(7)   NOT NULL DEFAULT '#0f0f1a',
  `cor_fundo2`                 VARCHAR(7)   NOT NULL DEFAULT '#1a1a3e',
  `boas_vindas`                VARCHAR(255) DEFAULT NULL,
  -- LGPD
  `lgpd_nome_empresa`          VARCHAR(255) DEFAULT NULL,
  `lgpd_cnpj`                  VARCHAR(18)  DEFAULT NULL,
  `lgpd_email_dpo`             VARCHAR(255) DEFAULT NULL,
  `lgpd_url_politica`          VARCHAR(500) DEFAULT NULL,
  `lgpd_texto_consentimento`   TEXT         DEFAULT NULL,
  -- Controle
  `ativo`                      TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`               TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `locations`
```sql
CREATE TABLE `locations` (
  `id`                          INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`          INT NOT NULL,
  `cliente_token`               CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4 — X-Auth-Token próprio da unidade',
  `nome`                        VARCHAR(255) NOT NULL,
  `tipo`                        ENUM('restaurante','loja','academia','clinica') NOT NULL DEFAULT 'restaurante',
  `endereco`                    VARCHAR(255) DEFAULT NULL,
  `mikrotik_ip`                 VARCHAR(45) NOT NULL DEFAULT '',
  `mikrotik_port`               SMALLINT UNSIGNED NOT NULL DEFAULT 443,
  `mikrotik_api_user`           VARCHAR(100) NOT NULL DEFAULT '',
  `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL,
  `mikrotik_profile`            VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest',
  `ativo`                       TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`                TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `leads`
```sql
CREATE TABLE `leads` (
  `id`                       INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`       INT NOT NULL,
  `location_id`              INT DEFAULT NULL,
  `cpf`                      VARCHAR(14) DEFAULT NULL COMMENT 'Legado mascarado (***.***.***-XX) — remoção planejada',
  `cpf_encrypted`            TEXT DEFAULT NULL COMMENT 'CPF completo criptografado (AES-256-GCM)',
  `cpf_last4`                CHAR(4) DEFAULT NULL COMMENT 'Últimos 4 dígitos para exibição mascarada',
  `cpf_hash`                 CHAR(64) DEFAULT NULL COMMENT 'SHA-256 do CPF somente números',
  `nome`                     VARCHAR(255) NOT NULL,
  `whatsapp`                 VARCHAR(20) NOT NULL,
  `email`                    VARCHAR(255) DEFAULT NULL,
  `instagram`                VARCHAR(100) DEFAULT NULL,
  `data_nascimento`          DATE DEFAULT NULL,
  `genero`                   VARCHAR(20) DEFAULT NULL,
  `mac_address`              VARCHAR(17) DEFAULT NULL,
  `data_cadastro`            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `data_atualizacao`         TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `senha_hotspot`            VARCHAR(10) DEFAULT NULL COMMENT 'Legado — não gravar em texto puro',
  `senha_hotspot_encrypted`  TEXT DEFAULT NULL COMMENT 'Senha hotspot criptografada (AES-256-GCM)',
  `mikrotik_sync_status`     ENUM('pending','synced','error') NOT NULL DEFAULT 'pending',
  `mikrotik_synced_at`       TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `uq_lead_por_estabelecimento_hash` (`estabelecimento_id`, `cpf_hash`),
  INDEX `idx_sync_status` (`estabelecimento_id`, `mikrotik_sync_status`),
  INDEX `idx_location_sync` (`location_id`, `mikrotik_sync_status`),
  INDEX `idx_mac_address` (`estabelecimento_id`, `mac_address`),
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `consents`
```sql
CREATE TABLE `consents` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `lead_id`            INT NOT NULL,
  `estabelecimento_id` INT NOT NULL,
  `location_id`        INT DEFAULT NULL,
  `versao_termo`       VARCHAR(20) NOT NULL DEFAULT '1.0',
  `texto_consentimento` TEXT NOT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `user_agent`         VARCHAR(255) DEFAULT NULL,
  `criado_em`          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_consents_lead` (`lead_id`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `audit_logs`
```sql
CREATE TABLE `audit_logs` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id` INT DEFAULT NULL,
  `ator_tipo`          ENUM('lead','admin','superadmin') NOT NULL,
  `ator_id`            INT DEFAULT NULL,
  `acao`               VARCHAR(100) NOT NULL,
  `detalhes`           TEXT DEFAULT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `criado_em`          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_estab` (`estabelecimento_id`, `criado_em`),
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `visits`
```sql
CREATE TABLE `visits` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `lead_id`            INT NOT NULL,
  `estabelecimento_id` INT NOT NULL,
  `location_id`        INT DEFAULT NULL,
  `mac_address`        VARCHAR(17) DEFAULT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `started_at`         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `ended_at`           TIMESTAMP NULL DEFAULT NULL,
  `duration_seconds`   INT DEFAULT NULL,
  `bytes`              BIGINT DEFAULT NULL,
  `source`             ENUM('first','return','recadastro') NOT NULL DEFAULT 'first',
  INDEX `idx_visits_estab_date` (`estabelecimento_id`, `started_at`),
  INDEX `idx_visits_lead` (`lead_id`, `started_at`),
  INDEX `idx_visits_location` (`location_id`, `started_at`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Tabela: `usuarios_admin` (reserva futura)
```sql
CREATE TABLE `usuarios_admin` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`  INT NOT NULL,
  `login`               VARCHAR(100) NOT NULL UNIQUE,
  `password_hash`       VARCHAR(255) NOT NULL,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 6. Contratos de API

### POST `/api/v1/sync.php`
**Auth:** Header `X-Auth-Token: {location_token | cliente_token}`  
**CORS:** Reflete `Origin` apenas se presente em `ALLOWED_ORIGINS`; requisições sem `Origin` permitidas mediante `X-Auth-Token`.  
**Content-Type:** `application/json`

**Request body:**
```json
{
  "nome":            "João Silva",
  "cpf":             "123.456.789-09",
  "whatsapp":        "11999990000",
  "email":           "joao@email.com",
  "instagram":       "joaosilva",
  "data_nascimento": "1995-04-20",
  "genero":          "masculino",
  "consent":         true,
  "mac":             "AA:BB:CC:DD:EE:FF",
  "ip":              "192.168.88.50",
  "senha_hotspot":   "0000"
}
```

**Regras de validação:**
- `consent` obrigatório (`true`); caso contrário retorna `400`.
- `instagram` opcional; se informado, não pode começar com `@` nem conter espaços.
- `data_nascimento` obrigatória; data válida (`YYYY-MM-DD`) com idade mínima de **13 anos**.
- `genero` obrigatório; um de `feminino`, `masculino`, `outro`, `prefiro_nao_informar`.

**Responses:**
| Código | Body | Quando |
|---|---|---|
| 201 | `{"status":"success","hotspot_user_created":true,"sync_mode":"push","cpf_hash":"...","lead_id":1,"needs_revalidation":false}` | Lead salvo + usuário criado no MikroTik |
| 201 | `{"status":"success","hotspot_user_created":false,"sync_mode":"pull_pending","cpf_hash":"...","lead_id":1,"needs_revalidation":false}` | Lead salvo, aguardando Scheduler pull |
| 400 | `{"status":"error","message":"..."}` | Campos obrigatórios/consentimento ausentes ou inválidos |
| 401 | `{"status":"error","message":"Token ausente."}` | Sem header |
| 403 | `{"status":"error","message":"Token inválido."}` | Token não encontrado ou inativo |
| 405 | `{"status":"error","message":"Method Not Allowed."}` | Não é POST |
| 500 | `{"status":"error","message":"Erro interno no servidor."}` | Exceção PHP/PDO |

### GET `/api/v1/sync_status.php`
**Auth:** Header `X-Auth-Token: {location_token | cliente_token}`  
**Query params:** `?cpf_hash={sha256}`  
**Response 200:** `{"status":"pending"|"synced"|"error","mikrotik_synced_at":"..."}`

### POST `/api/v1/visit.php`
**Auth:** Header `X-Auth-Token: {location_token | cliente_token}`  
**Request body:** `{"lead_id": 1, "cpf_hash": "...", "mac": "AA:BB:CC:DD:EE:FF", "ip": "192.168.88.50", "source": "return"}`  
**Response 201:** `{"status":"success","visit_id":10,"needs_revalidation":false}`

### POST `/api/v1/mac_check.php`
**Auth:** Header `X-Auth-Token: {location_token | cliente_token}`  
**Request body:** `{"mac": "AA:BB:CC:DD:EE:FF", "cpf_hash": "..."}`  
**Response 200:** `{"status":"success","known":true,"eligible":true,"needs_revalidation":false,"lead_id":1,"cpf_hash":"..."}` (nunca retorna CPF completo nem senha)

### POST `/api/v1/login.php`
**Auth:** Nenhuma (endpoint público)  
**Request body:** `{ "email": "admin@bar.com", "password": "minhasenha" }`  
**Responses:** `200`, `400`, `401`

### GET `/api/v1/leads.php`
**Auth:** `$_SESSION['estabelecimento_id']` (sessão PHP ativa)  
**Query params:** `?page=1&per_page=50&busca=joao&location_id=1`  
**Response 200:**
```json
{
  "total": 120,
  "pagina": 1,
  "por_pagina": 50,
  "metricas": {
    "visitas_hoje": 18,
    "novos_hoje": 7,
    "recorrentes_hoje": 11,
    "pendentes": 0
  },
  "leads": [
    {
      "id": 1,
      "cpf": "***.***.***-09",
      "nome": "João Silva",
      "whatsapp": "11999990000",
      "email": "joao@email.com",
      "instagram": "joaosilva",
      "data_nascimento": "1995-04-20",
      "genero": "masculino",
      "location_id": 1,
      "location_nome": "Unidade Matriz",
      "mac_address": "AA:BB:CC:DD:EE:FF",
      "data_cadastro": "2026-05-12T15:00:00",
      "data_atualizacao": null,
      "mikrotik_sync_status": "synced",
      "total_visitas": 3,
      "ultima_visita": "2026-12-08T18:10:00",
      "visitas_30d": 3,
      "visitas_60d": 3,
      "needs_revalidation": false
    }
  ]
}
```

### GET `/api/v1/export.php`
**Auth:** `$_SESSION['estabelecimento_id']`  
**Query params opcional:** `?location_id=1`  
**Response:** CSV UTF-8 com BOM (`;` separador)  
**Colunas CSV:** `Nome;CPF;WhatsApp;E-mail;Instagram;Data Nascimento;Gênero;Unidade;Total Visitas;Última Visita;Endereço MAC;Data Cadastro;Data Atualização` (CPF sempre mascarado `***.***.***-XX`)

---

## 7. Especificação do Portal Captivo (MikroTik)

### Variáveis disponíveis no template MikroTik (RouterOS 7)
```
$(mac)              — MAC address do dispositivo
$(ip)               — IP do dispositivo
$(username)         — username preenchido
$(link-login-only)  — URL de submit do login
$(link-orig)        — URL original requisitada
$(link-orig-esc)    — URL original URL-encoded
$(chap-id)          — ID do CHAP challenge
$(chap-challenge)   — CHAP challenge string
$(error)            — mensagem de erro do MikroTik
```

### Bloco de configuração por cliente/unidade — HOTSPOT_CONFIG
```html
<script>
const HOTSPOT_CONFIG = {
  apiUrl         : "https://api.megatecnologias.com/api/v1/sync.php",
  syncStatusUrl  : "https://api.megatecnologias.com/api/v1/sync_status.php",
  visitUrl       : "https://api.megatecnologias.com/api/v1/visit.php",
  macCheckUrl    : "https://api.megatecnologias.com/api/v1/mac_check.php",
  token          : "UUID-DA-LOCATION-OU-ESTABELECIMENTO",
  nome           : "Nome do Estabelecimento",
  locationNome   : "Nome da Unidade",
  logoUrl        : "https://api.megatecnologias.com/logos/nome-slug.png",
  corPrimaria    : "#6C63FF",
  corSecundaria  : "#4CAF50",
  corFundo1      : "#0f0f1a",
  corFundo2      : "#1a1a3e",
  boasVindas     : "Bem-vindo! Conecte-se ao Wi-Fi grátis.",
  consentVersion : "1.0",
  lgpd: {
    nomeEmpresa : "Empresa Ltda.",
    cnpj        : "00.000.000/0001-00",
    emailDpo    : "privacidade@empresa.com.br",
    urlPolitica : "",
    textoConsentimento: "Autorizo o uso dos meus dados conforme a LGPD — Lei 13.709/2018.",
    textoRodape : "Dados protegidos. Não compartilhamos com terceiros sem autorização."
  }
};
</script>
```

---

## 8. Regras de Codificação (Invariáveis)

1. **PDO obrigatório** com Prepared Statements em toda query SQL — zero concatenação
2. **Respostas JSON** com `Content-Type: application/json` e HTTP status correto
3. **Sessão segura**: `session_regenerate_id(true)` após qualquer login e cookie `httponly`
4. **Isolamento multi-tenant**: toda query filtrada por `estabelecimento_id` (e `location_id` quando aplicável)
5. **Senhas de painel**: sempre `password_hash($pass, PASSWORD_DEFAULT)` / `password_verify()`
6. **Criptografia em repouso**: CPF, `senha_hotspot` e `mikrotik_api_pass` sempre criptografados com AES-256-GCM via `config/crypto.php`; zero segredos/credenciais no código (`config/db.php` lê apenas variáveis de ambiente)
7. **CORS restrito**: nunca usar `Access-Control-Allow-Origin: *`; validar contra `ALLOWED_ORIGINS`
8. **Frontend sem CDN**: todos os assets do portal captivo e painéis devem ser locais (zero `cdn.jsdelivr`, `unpkg`, `cdnjs`)
9. **Graceful degradation na API do MikroTik**: falha de conectividade não bloqueia o lead; o pull (30s) + polling (3s até 35s) conclui a liberação
10. **LGPD e auditoria**: consentimento obrigatório validado no frontend e backend, com registro em `consents` e `audit_logs`
11. **Cores**: sempre validar formato HEX (`#RRGGBB`) antes de salvar no banco
12. **Deploy**: produção segue exclusivamente a branch `main`; push em branch de trabalho nunca publica
13. **Segredos**: nenhuma senha, chave ou credencial em código, docs, seeds, logs ou `.htaccess` versionado
14. **Proteção de pastas**: `config/`, `sql/`, `logs/`, `scripts/`, `tests/`, `docs/` e `hotspot/` retornam 403 na web

---

## 9. Deploy, Ambientes e Atualizações (Sprint 9)

### 9.1 Ambientes e domínios

| Ambiente | Domínio | Raiz | Branch |
|---|---|---|---|
| Produção (Hostinger Business, LAMP) | `https://megatecnologias.com` | `public_html/` | `main` |
| API | `https://api.megatecnologias.com/api/v1/` | mesma `public_html/` | `main` |
| Painel | `https://painel.megatecnologias.com/{admin,superadmin}/` | mesma `public_html/` | `main` |
| Desenvolvimento local | `http://localhost` | raiz do repositório | branch de trabalho |

- `api` e `painel` são subdomínios da **mesma raiz** `public_html/`; não existe pasta separada por
  subdomínio.
- O domínio oficial é `megatecnologias.com` (sem `.br`) em todo o código, docs e pacotes do portal.

### 9.2 Estrutura publicada em `public_html/`

```
public_html/
├── .htaccess              # HTTPS, sem listagem, bloqueio de pastas/arquivos sensíveis
├── admin/                 # painel do estabelecimento
├── api/v1/                # endpoints JSON
├── config/                # db.php, crypto.php, security.php, app.php, env.php (403 na web)
├── logs/                  # logs de aplicação (403 na web, escrita pelo servidor)
├── scripts/               # setup_db.sh, build_release.sh, migrate_encrypt_existing.php (403)
├── sql/                   # schema.sql, seed.sql, migrations/ (403)
├── superadmin/            # painel mestre
├── tests/                 # mocks e testes (403)
├── uploads/logos/         # logos enviadas pelos painéis (sem execução de scripts)
└── hotspot/               # template do ZIP do MikroTik (403 na web; lido pelo PHP)
```

- `hotspot/` **precisa** estar no servidor porque `api/v1/gerar_pacote.php` monta o ZIP a partir
  dele, mas **não** é servido pela web (o `.htaccess` da raiz responde 403).
- Uploads em `uploads/logos/` nunca executam PHP/scripts (`.htaccess` local + MIME validado).

### 9.3 Variáveis de ambiente

Chaves obrigatórias (ver `.env.example`): `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`,
`APP_ENCRYPTION_KEY`, `APP_ENV`, `ALLOWED_ORIGINS`.

- Produção: arquivo `/home/u<id>/.megahotspot.env` (um nível acima de `public_html/`, permissão
  `600`), carregado por `config/env.php`. Variáveis já presentes no ambiente (hPanel/`SetEnv`)
  têm prioridade e nunca são sobrescritas.
- Ausência de variável obrigatória falha fechado, com mensagem genérica ao visitante.
- Segredos **nunca** entram no Git, nos docs, nos seeds ou nos logs.

### 9.4 Primeiro deploy (resumo)

1. PHP 8.2 + extensões (`pdo_mysql`, `curl`, `json`, `mbstring`, `zip`, `openssl`, `fileinfo`) e
   `display_errors = Off`.
2. Domínio principal `megatecnologias.com` + subdomínios `api` e `painel` na mesma `public_html/`,
   com SSL Let's Encrypt e HTTPS forçado.
3. Banco novo MySQL (`u<id>_MegaHotSpot` / `u<id>_dbadmin`) criado no hPanel.
4. `~/.megahotspot.env` criado fora da raiz web com as variáveis da §9.3.
5. Git da Hostinger apontando para `main`, auto deploy ligado e webhook do GitHub ativo.
6. Primeiro pull, permissões (`755`/`644`), importação de `sql/schema.sql` e seed com hashes
   gerados fora do repositório.
7. Smoke tests: login admin + superadmin, `sync.php` (201), `pending_users.php`, `leads.php`,
   `export.php` com CPF mascarado e geração do ZIP do portal com `api.megatecnologias.com`.

Passo a passo completo: `docs/deploy-hostinger.md`.

### 9.5 Atualizações posteriores

1. Testar em dev na branch de trabalho (push não publica).
2. PR → revisão → merge na `main` → push na `main` → webhook → pull automático na Hostinger.
3. Migration de banco executada manualmente, com backup/export prévio.
4. Variável de ambiente nova configurada em `~/.megahotspot.env` **antes** do deploy.
5. Conferir log de deploy no hPanel e repetir os smoke tests.

### 9.6 Critérios de aceite de deploy

- `https://api.megatecnologias.com/config/db.php`, `/sql/schema.sql`, `/logs/`,
  `/hotspot/login.html` e `/.env` respondem 403/404 — nunca conteúdo.
- Painéis abrem em HTTPS e autenticam; API responde JSON com status HTTP correto.
- Nenhum segredo no repositório; `bash scripts/verificar_pre_deploy.sh` passa antes de cada merge.

---

## 10. Deploy automático (Sprint 10)

**Decisão do Emanuel (2026-12-14):** deploy 100% automático — depois de uma configuração
inicial única no hPanel, o dia a dia é só `commit → push na main`.

### 10.1 Componentes

| Componente | Função |
|---|---|
| `scripts/deploy_runner.php` | Runner CLI do deploy (cron a cada 1 min). Lock em arquivo fora de `public_html/`, detecção de mudança por hash SHA-256 de `sql/migrations/*.sql` + `sql/schema.sql` + `VERSION`, validação de ambiente (log só de nomes), backup antes de migrar, migrations, seed do superadmin (somente se `superadmins` vazia), `opcache_reset`, health interno, estado JSON e log |
| `scripts/migrate.php` | Motor de migrations com tabela `schema_migrations` (nome, checksum SHA-256, data). Baseline `000` aplicado e `001`..`012` marcadas como aplicadas; migrations já aplicadas nunca podem ser editadas |
| `sql/migrations/000_schema_inicial.sql` | Baseline idempotente (`CREATE TABLE IF NOT EXISTS`, sem `DROP`) igual ao schema final |
| `api/v1/health.php` + `api/v1/.htaccess` | `GET /api/v1/health` → `200 {"status":"ok","build":"<sha256 de config/app.php>"}` ou `503 {"status":"error"}` (genérico, sem segredos) |
| `.github/workflows/deploy-check.yml` | Fiscal externo no push da `main`: tenta por ~6 min health da API (com `build` igual ao commit), preflight CORS do portal para gateways privados, painel e redirecionamento da raiz. Sem secrets, sem banco |
| `config/env.php`, `config/app.php` | Carrega `.megahotspot.env` fora do `public_html/`; `PAINEL_BASE_URL` e `API_BASE_URL` vindos do ambiente com padrão de produção |

### 10.2 Chaves de ambiente obrigatórias

`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENCRYPTION_KEY`, `APP_ENV`, `ALLOWED_ORIGINS`,
`PAINEL_BASE_URL`, `API_BASE_URL`, `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD`, `CRON_TOKEN`.

Chave ausente faz o runner falhar listando apenas o nome da chave (nunca o valor).

### 10.3 Arquivos de controle (fora de `public_html/`)

Na mesma pasta do `.megahotspot.env`: `.megahotspot-deploy-state.json`,
`.megahotspot-deploy.log` (rotação ~1 MB), `.megahotspot-deploy.lock` e `backups/`
(dumps `megahotspot-AAAAMMDD-HHMMSS.sql`, últimos 10).

### 10.4 Fluxo

1. Configuração única no hPanel: subdomínios na mesma `public_html/`, banco, `.megahotspot.env`
   (600), cron de 1 min para `scripts/deploy_runner.php`, Git na `main`.
2. Push na `main` → Hostinger atualiza arquivos → cron detecta hash novo → backup (se houver
   migration pendente e dados) → migrations → seed se necessário → health → estado/log.
3. GitHub Actions confirma health, painel e raiz.
4. Nada mudou → runner sai em silêncio sem tocar no banco.

### 10.5 Regras

- O runner só roda em CLI (acesso web responde 403).
- Migration aplicada nunca é editada; correção é migration nova.
- Falha em migration para a execução, não grava o hash aplicado e tenta de novo no próximo ciclo.
- Seed nunca recria nem reseta senha de superadmin existente.
- Sem endpoint web de deploy; sem segredo no repositório, nos docs ou nos logs.
- Guia operacional: `docs/deploy-automatico.md`.

### 10.6 Pendências resolvidas

- **Sem CDN no Super Admin:** `superadmin/login.php`, `novo.php`, `editar.php` e `index.php` não
  carregam Bootstrap nem Bootstrap Icons; usam `superadmin/assets/superadmin.css` (CSS puro,
  local). Nenhum framework ou CDN externo no painel.
- **Troca de senha no primeiro login:** migration `013_superadmins_must_change_password.sql`
  adiciona `must_change_password`. O seed do runner cria o superadmin inicial com a marca em 1;
  `superadmin/auth.php` redireciona para `superadmin/trocar_senha.php`, que valida a senha atual,
  grava a nova e registra `superadmin_password_change` em `audit_logs`. A troca também fica
  disponível a qualquer momento no link "Alterar senha".
- Migrations posteriores ao baseline (`013+`) são executadas após a marcação de `001`..`012`,
  nunca marcadas sem execução.


