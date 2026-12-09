# Dicionário do Banco de Dados

O banco de dados utiliza a engine **InnoDB** e codificação **utf8mb4_unicode_ci**.  
O schema consolidado está em `sql/schema.sql` e o histórico incremental em `sql/migrations/` (`001` a `012`).

## 🏗️ Esquema de Tabelas

### 1. `superadmins`
Contas de acesso total à plataforma (Mega Tecnologias).

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador único interno. |
| `email` | VARCHAR(255) | E-mail de acesso único. |
| `password_hash` | VARCHAR(255) | Hash bcrypt/Argon2 da senha. |
| `criado_em` | TIMESTAMP | Data de criação. |

### 2. `estabelecimentos`
Armazena os clientes SaaS, branding, textos LGPD e credenciais fallback.

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador único interno. |
| `cliente_token` | CHAR(36) | UUID v4 fallback para `X-Auth-Token`. |
| `nome` | VARCHAR(255) | Nome fantasia do estabelecimento. |
| `email_login` | VARCHAR(255) | E-mail de login no painel admin. |
| `password_hash` | VARCHAR(255) | Hash da senha do painel admin. |
| `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user` | — | Configurações MikroTik legado / fallback. |
| `mikrotik_api_pass_encrypted` | TEXT | Senha da API MikroTik criptografada (AES-256-GCM). |
| `mikrotik_api_pass` | VARCHAR(255) | Coluna legada (mantida vazia após migração). |
| `cor_primaria`, `cor_secundaria`, `cor_fundo1`, `cor_fundo2`, `boas_vindas`, `logo_url` | — | Branding do portal captivo. |
| `lgpd_nome_empresa`, `lgpd_cnpj`, `lgpd_email_dpo`, `lgpd_url_politica`, `lgpd_texto_consentimento` | — | Metadados e termo LGPD. |
| `ativo` | TINYINT(1) | Status (1=Ativo, 0=Bloqueado). |

### 3. `locations`
Unidades físicas independentes vinculadas a um estabelecimento (cada uma com seu MikroTik e token próprio).

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador da unidade. |
| `estabelecimento_id` | INT (FK) | Estabelecimento dono da unidade. |
| `cliente_token` | CHAR(36) | UUID v4 exclusivo da unidade (`X-Auth-Token`). |
| `nome` | VARCHAR(255) | Nome da unidade (ex.: "Matriz", "Unidade Centro"). |
| `tipo` | ENUM | `restaurante`, `loja`, `academia`, `clinica`. |
| `endereco` | VARCHAR(255) | Endereço físico da unidade. |
| `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_profile` | — | Configurações do roteador da unidade. |
| `mikrotik_api_pass_encrypted` | TEXT | Senha da API MikroTik criptografada (AES-256-GCM). |
| `ativo` | TINYINT(1) | Status da unidade. |

### 4. `leads`
Contém os dados dos usuários finais com proteção de dados sensíveis em repouso.

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador único. |
| `estabelecimento_id` | INT (FK) | Estabelecimento do lead. |
| `location_id` | INT (FK, NULL) | Última unidade associada ao cadastro/atualização. |
| `cpf_encrypted` | TEXT | CPF completo criptografado (AES-256-GCM). |
| `cpf_last4` | CHAR(4) | 4 últimos dígitos para exibição mascarada (`***.***.***-XX`). |
| `cpf_hash` | CHAR(64) | Hash SHA-256 do CPF (somente números) para lookup e chave única. |
| `cpf` | VARCHAR(14) | Coluna legada (armazena apenas formato mascarado; remoção planejada). |
| `nome` | VARCHAR(255) | Nome completo. |
| `whatsapp` | VARCHAR(20) | WhatsApp com DDD. |
| `email` | VARCHAR(255) | E-mail (opcional). |
| `instagram` | VARCHAR(100) | Usuário do Instagram sem `@` (opcional). |
| `data_nascimento` | DATE | Data de nascimento (idade mínima 13 anos). |
| `genero` | VARCHAR(20) | `feminino`, `masculino`, `outro`, `prefiro_nao_informar`. |
| `mac_address` | VARCHAR(17) | Último MAC registrado. |
| `senha_hotspot_encrypted` | TEXT | 4 últimos dígitos do WhatsApp criptografados (AES-256-GCM). |
| `mikrotik_sync_status` | ENUM | `pending`, `synced`, `error`. |
| `data_cadastro`, `data_atualizacao`, `mikrotik_synced_at` | TIMESTAMP | Controle temporal e prazo de 6 meses. |

### 5. `consents`
Trilha LGPD de consentimentos aceitos no portal captivo.

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador do registro. |
| `lead_id`, `estabelecimento_id`, `location_id` | INT (FK) | Vínculos do titular e unidade. |
| `versao_termo` | VARCHAR(20) | Versão do termo vigente (ex.: `1.0`). |
| `texto_consentimento` | TEXT | Texto exibido e aceito no momento do envio. |
| `ip_address` | VARCHAR(45) | IP de origem da requisição. |
| `user_agent` | VARCHAR(255) | User-Agent do navegador no portal. |
| `criado_em` | TIMESTAMP | Data/hora do consentimento. |

### 6. `audit_logs`
Registro de auditoria de ações críticas (`lead_cadastro`, `lead_recadastro`, alterações administrativas).

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador do log. |
| `estabelecimento_id` | INT (FK, NULL) | Estabelecimento relacionado. |
| `ator_tipo` | ENUM | `lead`, `admin`, `superadmin`. |
| `ator_id` | INT | ID do ator quando aplicável. |
| `acao` | VARCHAR(100) | Nome da ação auditada. |
| `detalhes` | TEXT | Contexto não sensível em JSON/texto. |
| `ip_address` | VARCHAR(45) | IP de origem. |
| `criado_em` | TIMESTAMP | Data/hora do evento. |

### 7. `visits`
Histórico de conexões/visitas para cálculo de retorno e frequência (30/60 dias).

| Coluna | Tipo | Descrição |
| :--- | :--- | :--- |
| `id` | INT (PK) | Identificador da visita. |
| `lead_id`, `estabelecimento_id`, `location_id` | INT (FK) | Vínculos do visitante e da unidade. |
| `mac_address`, `ip_address` | VARCHAR | Dados da sessão no MikroTik. |
| `started_at`, `ended_at`, `duration_seconds`, `bytes` | — | Métricas da visita. |
| `source` | ENUM | `first`, `return`, `recadastro`. |

---

## 🔒 Relacionamentos e Integridade

- **Chave única de lead:** `UNIQUE KEY uq_lead_por_estabelecimento_hash (estabelecimento_id, cpf_hash)` evita duplicidade por estabelecimento sem armazenar CPF em texto puro.
- **Compatibilidade multi-unidade:** Registros legados sem `location_id` (`NULL`) permanecem visíveis no painel do estabelecimento.
- **Cascata:** Remoção de estabelecimento remove `locations`, `leads`, `visits`, `consents` e `audit_logs` vinculados via `ON DELETE CASCADE`; remoção de uma `location` preserva o histórico com `ON DELETE SET NULL`.
