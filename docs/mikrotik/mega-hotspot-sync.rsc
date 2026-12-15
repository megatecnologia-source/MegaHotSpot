# ============================================================
# MEGA HOTSPOT SYNC — Script de Sincronizacao Pull (RouterOS 7+)
# Configurar via: System > Scripts > [+]
# Nome: mega-hotspot-sync
# Policy: read,write,test
# Dont Require Permissions: no (default; use yes somente se o dono/executor nao tiver as policies)
# Sem ftp e sem arquivo temporario: fetch output=user as-value
# ============================================================

:local apiBase "https://api.megatecnologias.com/api/v1"
:local clienteToken "SUBSTITUIR_PELO_TOKEN_DA_UNIDADE"

# --- 1. Buscar usuarios pendentes (corpo em memoria, sem arquivo) ---
:local resPendentes [/tool fetch check-certificate=no \
    url=($apiBase . "/pending_users.php") \
    http-method=get \
    http-header-field="X-Auth-Token: $clienteToken" \
    output=user \
    as-value]

:if (($resPendentes->"status") != "finished") do={
    :log warning "MegaSync: Falha ao buscar pendentes. Abortando."
    :error "fetch failed"
}

:local bodyPendentes ($resPendentes->"data")
:local parsed [:deserialize value=$bodyPendentes from=json]

:if ([:typeof $parsed] = "nothing") do={
    :log warning "MegaSync: Resposta invalida da API."
    :error "invalid json"
}

:local statusResp ($parsed->"status")
:if ($statusResp != "success") do={
    :log warning "MegaSync: API retornou erro."
    :error "api error"
}

:local usuarios ($parsed->"usuarios")
:local total [:len $usuarios]

:if ($total = 0) do={
    :log debug "MegaSync: Nenhum usuario pendente."
} else={
    :log info ("MegaSync: Processando " . $total . " usuario(s) pendente(s).")

    # --- 2. Criar ou atualizar usuarios no hotspot ---
    :local confirmados ""
    :local separador ""

    :foreach u in=$usuarios do={
        :local uname ($u->"username")
        :local upass ($u->"password")
        :local uprof ($u->"profile")

        :local existe [/ip hotspot user find name=$uname]
        :if ([:len $existe] > 0) do={
            /ip hotspot user set [find name=$uname] password=$upass profile=$uprof
            :log info ("MegaSync: Atualizado usuario " . $uname)
        } else={
            /ip hotspot user add name=$uname password=$upass profile=$uprof \
                comment="Mega Hotspot Sync"
            :log info ("MegaSync: Criado usuario " . $uname)
        }

        :set confirmados ($confirmados . $separador . "\"" . $uname . "\"")
        :set separador ","
    }

    # --- 3. Confirmar sincronizacao no servidor central ---
    :local bodyConfirm ("{\"usernames\":[" . $confirmados . "]}")
    :local resConf [/tool fetch check-certificate=no \
        url=($apiBase . "/confirm_sync.php") \
        http-method=post \
        http-header-field="X-Auth-Token: $clienteToken\r\nContent-Type: application/json" \
        http-data=$bodyConfirm \
        output=user \
        as-value]

    :if (($resConf->"status") = "finished") do={
        :local parsedConf [:deserialize value=($resConf->"data") from=json]
        :local confirmadosResp 0
        :local rejeitadosResp 0
        :if ([:typeof $parsedConf] != "nothing") do={
            :local updatedVal ($parsedConf->"updated")
            :local rejectedVal ($parsedConf->"rejected")
            :if ([:typeof $updatedVal] != "nothing") do={
                :set confirmadosResp $updatedVal
            }
            :if ([:typeof $rejectedVal] != "nothing") do={
                :set rejeitadosResp $rejectedVal
            }
        }
        :log info ("MegaSync: Confirmados " . $confirmadosResp . " de " . $total . " usuario(s); rejeitados: " . $rejeitadosResp . ".")
    } else={
        :log warning "MegaSync: Falha ao confirmar sincronizacao no servidor."
    }
}
