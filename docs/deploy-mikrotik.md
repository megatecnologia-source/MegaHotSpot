# Configuração do MikroTik — RouterOS 7.22.3

Siga este guia para configurar o roteador de cada nova unidade (`location`). Todos os comandos podem ser executados via **Terminal** no WinBox.

> **Nota Sprint 9 (primeiro deploy):** nada muda na configuração do MikroTik por causa do
> primeiro deploy. O único endereço usado é `api.megatecnologias.com` (sem `.br`), já presente
> no Walled Garden (Passo 2) e embutido no `login.html` do pacote gerado pelo painel.
> O que precisa estar pronto é o servidor: `https://api.megatecnologias.com/api/v1/sync.php`
> respondendo com HTTPS válido e CORS configurado (`ALLOWED_ORIGINS`).

---

## Passo 1 — Upload dos Arquivos
1. Abra o WinBox e conecte no roteador da unidade.
2. No menu lateral, clique em **Files**.
3. No Super-Admin, baixe o pacote personalizado da **unidade (`location`)** (ou do estabelecimento).
4. Arraste a pasta `hotspot/` do ZIP para a raiz do Files no MikroTik (`flash/hotspot/` ou `hotspot/`).

---

## Passo 2 — Walled Garden (Liberação da API)
O roteador precisa permitir acesso à API central ANTES do usuário estar autenticado.
```routeros
/ip hotspot walled-garden ip
add dst-host=api.megatecnologias.com action=accept comment="Mega Hotspot API"
```

---

## Passo 3 — Criar Profile de Usuário
Define a velocidade e o tempo de sessão do Wi-Fi grátis.
```routeros
/ip hotspot user profile
add name=hotspot-guest rate-limit=5M/5M shared-users=1 session-timeout=2h \
    status-autorefresh=1m transparent-proxy=no
```

---

## Passo 4 — Habilitar REST API (SSL)
```routeros
/ip service
set www-ssl disabled=no port=443
```
*Nota: Se o roteador usar certificado auto-assinado, a API central ignora a validação SSL especificamente na comunicação com o roteador.*

---

## Passo 5 — Usuário de API
Crie um usuário exclusivo para a integração (use uma senha forte e nunca registre senhas reais em repositório).
```routeros
/user
add name=api-megahotspot password=TROCAR_AQUI group=full \
    comment="Integracao Mega Hotspot SaaS"
```

---

## Passo 6 — Configurar Hotspot Server Profile
Aponta o hotspot para usar nossa pasta, método `http-chap` e opcionalmente `cookie` para facilitar o retorno automático.
```routeros
/ip hotspot profile
set [find name=default] html-directory=hotspot login-by=http-chap,cookie http-cookie-lifetime=1d
```
*Nota: Substitua `default` pelo nome do profile ativo. Dispositivos iOS/Android com MAC aleatório podem exigir login manual quando o MAC ou cookie expirar.*

---

## Passo 7 — Configuração de Rede (Opcional)
Se o MikroTik tiver IP público ou VPN com Port Forward na porta 443, o modo Push libera imediatamente. Em redes CGNAT/NAT444, o Passo 9 resolve automaticamente.

---

## Passo 8 — Validação
1. Conecte no Wi-Fi.
2. O portal deve abrir automaticamente.
3. Faça o cadastro completo (com Instagram opcional, data de nascimento >= 13 anos, gênero e checkbox LGPD).
4. Em CGNAT, aguarde o polling automático do portal (até 35s) liberar o acesso.
5. No WinBox, verifique `/ip hotspot active`.

---

## Passo 9 — Sincronização Pull (CGNAT) e Polling do Portal

> ✅ Obrigatório para roteadores atrás de NAT ou CGNAT. Recomendado também como redundância em IP público.

### 9.1 — Cadastrar o Script de Sync
1. WinBox → System → Scripts → `[+]`
2. **Name:** `mega-hotspot-sync`
3. **Policy:** marcar `read`, `write`, `test`
4. **Source:** copiar o script da seção correspondente em `docs/sprints/SPRINT_7_nat_cgnat.md`
5. Substituir `SUBSTITUIR_PELO_TOKEN_UUID_DO_CLIENTE` pelo **Token da Unidade (`location`)** exibido no Super-Admin (ou token do estabelecimento em unidades legadas).

### 9.2 — Criar o Scheduler (30s)
```routeros
/system scheduler add name=mega-hotspot-sync interval=30s on-event=mega-hotspot-sync policy=read,write,test
```
> **Nota Sprint 8:** O `login.html` não usa mais espera fixa de 15s; após o `sync.php`, o portal faz polling em `/api/v1/sync_status.php` a cada 3 segundos por até 35 segundos, sincronizando perfeitamente com o ciclo de 30s do scheduler acima. Caso o tempo expire, o usuário vê um botão **Tentar novamente** sem travar a tela.

### 9.3 — Testar manualmente
```routeros
/system script run mega-hotspot-sync
/log print where topics~"info"
```
