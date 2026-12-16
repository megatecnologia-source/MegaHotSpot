# Configuração do MikroTik — RouterOS 7.x (validado em 7.23.1)

Siga este guia para configurar o roteador de cada nova unidade (`location`). Todos os comandos podem ser executados via **Terminal** no WinBox.

> **Nota Sprint 11:** o portal de cada cliente roda no próprio gateway (`http://10.x`,
> `http://172.16–31.x` ou `http://192.168.x`) e a API pública aceita CORS apenas para
> `http://` + IP privado (ou origens oficiais de `ALLOWED_ORIGINS`). Não é mais necessário
> cadastrar o IP do gateway no `.env`; remova qualquer workaround desse tipo.
> O usuário do hotspot agora é **primeiro nome normalizado + 4 últimos dígitos do WhatsApp**
> (ex.: `emanuel4737`; em colisão na mesma unidade ganha sufixo numérico). A senha continua
> sendo os 4 últimos dígitos do WhatsApp. O CPF segue salvo no lead como identificador.

## Checklist de lições de campo (não repetir os erros do primeiro homelab)

- [ ] **Portal em `flash/hotspot`**: envie a pasta `hotspot/` do ZIP para `flash/` e deixe o
      profile do hotspot com `html-directory=flash/hotspot`. Subir na raiz do Files faz abrir
      a página padrão do MikroTik.
- [ ] **Cuidado com `/ip hotspot setup`**: o assistente sobrescreve `flash/hotspot` com os
      arquivos padrão e pode apagar Walled Garden e user profile. Rode o assistente antes do
      upload do portal e confira tudo depois de usá-lo.
- [ ] **DNS sem loop**: o DNS do MikroTik nunca pode apontar para ele mesmo (`172.16.0.1` no
      próprio MikroTik era o erro). Use DNS externo (ex.: AdGuard) com
      `allow-remote-requests=yes` e confira `/ip dns print`.
- [ ] **Walled Garden por `dst-host`**: libere `api.megatecnologias.com` em TCP/443 amarrado ao
      servidor do hotspot. Regra por IP fixo é frágil (o IP da hospedagem pode rotacionar).
- [ ] **Validar o AP antes**: AP doméstico antigo (ex.: Intelbras RF301) pode derrubar o link a
      cada poucos segundos com o Hotspot Server ativo; com um AP estável (ex.: Tenda N300) o
      link fica firme.
- [ ] **CGNAT não usa Push**: em NAT/CGNAT o botão "Testar MikroTik" do painel falha por desenho;
      o caminho é o sync Pull pelo script + scheduler de 30s.
- [ ] **Teste de aceitação pré-login**: aparelho sem login, dados móveis desligados e Wi-Fi do
      hotspot conectado; abrir `https://api.megatecnologias.com/api/v1/health` deve responder
      `{"status":"ok"}` antes de testar o cadastro.
- [ ] **Logs do script sem token**: para suporte use somente
      `/log print where topics~"script"`. Nunca cole log de `system,info`: a criação/alteração
      do script pode imprimir o source completo, incluindo o token da unidade.

---

## Passo 1 — Upload dos Arquivos
1. Abra o WinBox e conecte no roteador da unidade.
2. No menu lateral, clique em **Files**.
3. No Super-Admin, baixe o pacote personalizado da **unidade (`location`)** (ou do estabelecimento).
4. Envie a pasta `hotspot/` do ZIP para `flash/hotspot/` no MikroTik.
5. Confira se o profile do hotspot aponta `html-directory=flash/hotspot` (Passo 6).

O ZIP também traz `mikrotik/mega-hotspot-sync.rsc` (script Pull com placeholder do token) e
`LEIA-ME.txt` com o resumo destes passos.

---

## Passo 2 — DNS e Walled Garden (Liberação da API)
O roteador precisa de DNS externo funcionando e precisa permitir acesso à API central **ANTES**
do usuário estar autenticado.

```routeros
# DNS externo (exemplo com AdGuard); nunca colocar o IP do próprio MikroTik
/ip dns
set servers=94.140.14.14,94.140.15.15 allow-remote-requests=yes

# Conferir: não deve haver loop apontando para o próprio roteador
/ip dns print

# Walled Garden por destino (preferível a IP fixo); ajuste server= se houver mais de um hotspot
/ip hotspot walled-garden ip
add dst-host=api.megatecnologias.com protocol=tcp dst-port=443 action=accept \
    server=all comment="Mega Hotspot API"
```

Se preferir amarrar a um servidor específico, troque `server=all` pelo nome do servidor do
hotspot (ex.: `server=hotspot1`).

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
*Nota: Se o roteador usar certificado auto-assinado, a API central ignora a validação SSL especificamente na comunicação com o roteador. Em CGNAT o Push não funciona; o Pull do Passo 9 é o caminho.*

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
Aponta o hotspot para usar nossa pasta em `flash/hotspot`, método `http-chap` e opcionalmente `cookie` para facilitar o retorno automático.
```routeros
/ip hotspot profile
set [find name=default] html-directory=flash/hotspot login-by=http-chap,cookie http-cookie-lifetime=1d
```
*Nota: Substitua `default` pelo nome do profile ativo. Confira `/ip hotspot profile print` depois de rodar o assistente. Dispositivos iOS/Android com MAC aleatório podem exigir login manual quando o MAC ou cookie expirar.*

---

## Passo 7 — Configuração de Rede (Opcional)
Se o MikroTik tiver IP público ou VPN com Port Forward na porta 443, o modo Push libera imediatamente. Em redes CGNAT/NAT444, o Passo 9 resolve automaticamente.

---

## Passo 8 — Validação
1. Conecte no Wi-Fi com dados móveis desligados (teste pré-login).
2. Abra `https://api.megatecnologias.com/api/v1/health` no navegador cativo: deve responder
   `{"status":"ok"}`. Se não responder, revise DNS (Passo 2) e Walled Garden antes de seguir.
3. O portal deve abrir automaticamente.
4. Faça o cadastro completo (com Instagram opcional, data de nascimento >= 13 anos, gênero e checkbox LGPD).
5. Em CGNAT, aguarde o polling automático do portal (até 35s) liberar o acesso; o usuário criado
   no MikroTik deve ser `nome+4dígitos` (ex.: `emanuel4737`).
6. No WinBox, verifique `/ip hotspot active`.

---

## Passo 9 — Sincronização Pull (CGNAT) e Polling do Portal

> ✅ Obrigatório para roteadores atrás de NAT ou CGNAT. Recomendado também como redundância em IP público.

### 9.1 — Cadastrar o Script de Sync
Use o arquivo `mikrotik/mega-hotspot-sync.rsc` que vem no ZIP da unidade (ou copie o script oficial em `docs/mikrotik/mega-hotspot-sync.rsc`).

1. WinBox → System → Scripts → `[+]`
2. **Name:** `mega-hotspot-sync`
3. **Policy:** marcar `read`, `write`, `test` (sem `write` não cria usuário)
4. **Dont Require Permissions:** deixar `no` (padrão) quando o dono do script e o scheduler
   têm `read,write,test`; marque `yes` somente se o dono/executor não tiver essas policies.
   Não marque `ftp` — o script não usa arquivo temporário (`fetch output=user as-value`, sem
   `keep-result`).
5. **Source:** colar o conteúdo de `mikrotik/mega-hotspot-sync.rsc`
6. Substituir `SUBSTITUIR_PELO_TOKEN_DA_UNIDADE` pelo **Token da Unidade (`location`)** exibido no Super-Admin (ou token do estabelecimento em unidades legadas). Nunca versionar o token real.

> **Nota (hotfix de pull):** o token legado do estabelecimento continua aceito, mas quando o
> estabelecimento tem **exatamente uma unidade ativa** a API resolve sozinha para essa unidade
> (o lead deixa de nascer como "Padrão"). Mesmo assim, prefira sempre o **Token da Unidade**:
> com duas ou mais unidades ativas o token do estabelecimento não identifica a unidade e o pull
> pode devolver usuários de unidades diferentes.

### 9.2 — Criar o Scheduler (30s)
```routeros
/system scheduler add name=mega-hotspot-sync interval=30s on-event=mega-hotspot-sync policy=read,write,test comment="Mega Hotspot - Sync Pull"
```
> **Nota Sprint 8/11:** O `login.html` não usa mais espera fixa de 15s; após o `sync.php`, o portal faz polling em `/api/v1/sync_status.php` a cada 3 segundos por até 35 segundos, sincronizando perfeitamente com o ciclo de 30s do scheduler acima. Caso o tempo expire, o usuário vê um botão **Tentar novamente** sem travar a tela.

### 9.3 — Testar manualmente
```routeros
/system script run mega-hotspot-sync
/log print where topics~"script"
```
O log deve mostrar `MegaSync: Criado usuario ...` (ou `Atualizado usuario ...`) e, ao final,
`MegaSync: Confirmados N de N usuario(s); rejeitados: 0.`. Quando não houver pendentes, o script
não gera erro nem warning (apenas log `debug`). **Nunca** use `/log print` sem filtro ou cole
saídas com tópicos `system,info` em chamados: a criação do script pode exibir o token.

---

## Passo 10 — Redirecionamento pós-login (opcional)
No Super-Admin, em **Editar cliente → Unidade**, preencha **URL de Redirecionamento Pós-login**
(`http://` ou `https://`; vazio = liberar direto). A URL só é usada pelo portal depois que o
sync é confirmado e o login no MikroTik é submetido. `javascript:`, `data:` e outras URLs
inválidas são rejeitadas com mensagem clara.
