<?php
/**
 * api/v1/pending_users.php
 * Retorna usuários pendentes para sincronização Pull pelo MikroTik.
 * Username = primeiro nome normalizado + 4 últimos dígitos do WhatsApp (único por unidade).
 * Descriptografa password (senha_hotspot) apenas na resposta.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
if ($token === '') {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Token ausente."]);
    exit;
}

try {
    $pdo = DB::getInstance();
    $ctx = resolve_token_context($pdo, $token);

    if (!$ctx) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Token inválido ou inativo."]);
        exit;
    }

    $estabId    = (int) $ctx['estabelecimento_id'];
    $locationId = $ctx['location_id'] !== null ? (int) $ctx['location_id'] : null;

    // Leads antigos criados com o token legado do estabelecimento ficaram com
    // location_id NULL e nunca eram vistos pelo pull da unidade. Quando o
    // estabelecimento tem uma única unidade ativa, "adota" esses leads na unidade
    // antes de gerar o username (o pull passa a enxergá-los e sincroniza).
    $adoptLocationId = null;
    if ($locationId !== null) {
        $single = establishment_single_active_location($pdo, $estabId);
        if ($single !== null && (int) $single['id'] === $locationId) {
            $adoptLocationId = $locationId;
        }
    }

    if ($locationId !== null) {
        if ($adoptLocationId !== null) {
            $stmtLeads = $pdo->prepare("
                SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                       senha_hotspot, senha_hotspot_encrypted
                FROM leads
                WHERE estabelecimento_id = ?
                  AND (location_id = ? OR location_id IS NULL)
                  AND mikrotik_sync_status = 'pending'
                ORDER BY id ASC
                LIMIT 20
            ");
            $stmtLeads->execute([$estabId, $locationId]);
        } else {
            $stmtLeads = $pdo->prepare("
                SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                       senha_hotspot, senha_hotspot_encrypted
                FROM leads
                WHERE estabelecimento_id = ? AND location_id = ? AND mikrotik_sync_status = 'pending'
                ORDER BY id ASC
                LIMIT 20
            ");
            $stmtLeads->execute([$estabId, $locationId]);
        }
    } else {
        $stmtLeads = $pdo->prepare("
            SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                   senha_hotspot, senha_hotspot_encrypted
            FROM leads
            WHERE estabelecimento_id = ? AND mikrotik_sync_status = 'pending'
            ORDER BY id ASC
            LIMIT 20
        ");
        $stmtLeads->execute([$estabId]);
    }

    $leads    = $stmtLeads->fetchAll();
    $usuarios = [];
    $seen     = [];

    foreach ($leads as $l) {
        $leadId = (int) ($l['id'] ?? 0);

        // Um lead problemático (dado legado corrompido, colisão etc.) não pode
        // derrubar o pull inteiro: registra no log do servidor e segue.
        try {
            if ($l['location_id'] === null && $adoptLocationId !== null) {
                $stmtAdopt = $pdo->prepare("
                    UPDATE leads SET location_id = :loc
                    WHERE id = :id AND location_id IS NULL
                ");
                try {
                    $stmtAdopt->execute([':loc' => $adoptLocationId, ':id' => $leadId]);
                } catch (Throwable $adoptEx) {
                    if (!is_duplicate_key_error($adoptEx)) {
                        throw $adoptEx;
                    }
                    // Username já existe na unidade de destino: gera um novo no escopo certo.
                    $stmtClear = $pdo->prepare("
                        UPDATE leads SET location_id = :loc, hotspot_username = NULL
                        WHERE id = :id AND location_id IS NULL
                    ");
                    $stmtClear->execute([':loc' => $adoptLocationId, ':id' => $leadId]);
                    $l['hotspot_username'] = null;
                }
                $l['location_id'] = $adoptLocationId;
            }

            $passDecrypted = !empty($l['senha_hotspot_encrypted'])
                ? decrypt_value($l['senha_hotspot_encrypted'])
                : (string) ($l['senha_hotspot'] ?? '');

            if (empty($passDecrypted)) {
                continue;
            }

            $username = ensure_lead_hotspot_username($pdo, $l);
            if ($username === '') {
                continue;
            }

            // Dois leads com o mesmo username (dado legado) fariam o roteador
            // sobrescrever a senha do primeiro. Mantém só o primeiro do lote.
            $usernameKey = strtolower($username);
            if (isset($seen[$usernameKey])) {
                error_log('[MegaHotspot] pending_users: username duplicado no lote ignorado (lead ' . $leadId . ').');
                continue;
            }
            $seen[$usernameKey] = true;

            $usuarios[] = [
                "username" => (string) $username,
                "password" => (string) $passDecrypted,
                "profile"  => $ctx['mikrotik_profile'],
            ];
        } catch (Throwable $leadEx) {
            log_internal_error('pending_users lead ' . $leadId, $leadEx);
            continue;
        }
    }

    echo json_encode([
        "status"   => "success",
        "total"    => count($usuarios),
        "usuarios" => $usuarios,
    ]);
} catch (Throwable $e) {
    log_internal_error('pending_users', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno."]);
}
