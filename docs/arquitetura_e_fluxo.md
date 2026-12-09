# Arquitetura e Fluxo de Dados

Este documento detalha o funcionamento interno do MegaHotSpot e como os dados fluem entre o usuário, o roteador MikroTik e o servidor central.

## 🏗️ Arquitetura Geral

O sistema é composto por três componentes principais:
1. **Portal Captivo (MikroTik):** Interface HTML/JS hospedada no roteador que captura os dados do usuário e autentica a conexão.
2. **Servidor Central (Hostinger):** API PHP que processa os leads, valida consentimentos LGPD, registra visitas por unidade (`locations`), criptografa dados sensíveis em repouso e gerencia múltiplos estabelecimentos.
3. **Painéis Administrativos:** Interfaces web para o dono do negócio (Admin) e para a Mega Tecnologias (Super Admin).

## 🔄 Fluxo de Captura de Lead e Polling (Sprint 8)

```mermaid
sequenceDiagram
    participant U as Usuário
    participant M as MikroTik
    participant S as Servidor API

    U->>M: Conecta no Wi-Fi da unidade (location)
    M->>U: Redireciona para login.html com $(mac) e $(ip)
    U->>U: Preenche Nome, CPF, WhatsApp, E-mail/Instagram, Nascimento, Gênero e Consentimento
    U->>S: POST /api/v1/sync.php (X-Auth-Token da location/estabelecimento)
    S->>S: Criptografa CPF e senha_hotspot (AES-256-GCM) + grava lead, consent, audit_log e visit (first/recadastro)
    S->>M: Tenta criar usuário via REST API (Push, timeout 5s)
    alt Sucesso no Push
        S-->>U: 201 (hotspot_user_created: true, sync_mode: push)
        U->>M: Submete form oculto imediatamente
    else Falha no Push (CGNAT / IP Privado)
        S-->>U: 201 (hotspot_user_created: false, sync_mode: pull_pending, cpf_hash)
        loop Polling a cada 3s por até 35s
            U->>S: GET /api/v1/sync_status.php?cpf_hash=...
            S-->>U: status: pending | synced | error
        end
        U->>M: Quando synced, submete form oculto (ou exibe botão Tentar novamente)
    end
    M-->>U: Libera Internet e abre alogin.html
```

## 🔁 Fluxo de Retorno, MAC/Cookie e Revalidação (6 Meses)

1. **Retorno automático por MAC/cookie:** Ao carregar `login.html` com `$(mac)`, se o dispositivo possuir credencial local vinculada, o portal consulta `POST /api/v1/mac_check.php`. Caso o MAC corresponda ao lead do local e não exija revalidação (`< 6 meses`), o portal registra a visita (`POST /api/v1/visit.php`, `source='return'`) e libera automaticamente.  
   *Limitação conhecida:* iOS e Android modernos utilizam MAC aleatório por rede/sessão; quando o MAC mudar ou não houver cookie válido, o portal utiliza o login manual (CPF + 4 últimos dígitos do WhatsApp).
2. **Revalidação após 6 meses (Marco Civil):** Se `COALESCE(data_atualizacao, data_cadastro)` tiver mais de 6 meses, `needs_revalidation = true` é sinalizado e o usuário confirma/atualiza seus dados e consentimento antes de liberar (`source='recadastro'`).
3. **Confirmação pós-login (`alogin.html`):** Quando o MikroTik redireciona para `alogin.html` após autenticação bem-sucedida, o portal registra/confirma a visita de retorno via `POST /api/v1/visit.php` caso ainda não tenha sido registrada no fluxo atual.

## 📡 Sincronização Híbrida (Push vs Pull)

Para garantir que o sistema funcione tanto em redes com IP público quanto em redes atrás de CGNAT (NAT444), mantemos dois métodos de sincronização:
- **Modo Push (Sincronização Imediata):** A API central conecta à REST API do MikroTik da `location` (descriptografando `mikrotik_api_pass_encrypted` apenas em memória durante a chamada).
- **Modo Pull (Sincronização via Scheduler):** O MikroTik consulta `/api/v1/pending_users.php` a cada 30 segundos (recebendo `username` e `password` descriptografados na resposta TLS apenas para os pendentes) e confirma via `/api/v1/confirm_sync.php` usando `cpf_hash` (ou CPF limpo).

## 🔐 Isolamento Multi-Tenant e Segurança

- **Tokens por unidade (`locations`):** Cada unidade possui seu próprio `cliente_token` UUID v4, com fallback automático para o `cliente_token` do `estabelecimentos` para compatibilidade.
- **Criptografia em repouso:** CPF completo, `senha_hotspot` e `mikrotik_api_pass` são criptografados com AES-256-GCM (`APP_ENCRYPTION_KEY`). Buscas usam `cpf_hash` (SHA-256) e painéis exibem apenas CPF mascarado (`***.***.***-XX`).
- **CORS restrito:** Apenas origens configuradas em `ALLOWED_ORIGINS` recebem `Access-Control-Allow-Origin`.
