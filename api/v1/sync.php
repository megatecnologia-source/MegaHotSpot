<?php
/**
 * api/v1/sync.php
 * Recebe o lead do portal captivo, valida consentimento LGPD, criptografa dados sensíveis,
 * registra consent/audit_log/visit e sincroniza com o MikroTik (Push/Pull).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
apply_portal_cors_headers('POST, OPTIONS', 'Content-Type, X-Auth-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed. Only POST is accepted."]);
    exit;
}

$inputJSON = file_get_contents('php://input');
$input     = json_decode($inputJSON, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($input)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid JSON payload."]);
    exit;
}

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? $input['token'] ?? ''));
if ($token === '') {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized. Token is missing."]);
    exit;
}

try {
    $pdo = DB::getInstance();
    $ctx = resolve_token_context($pdo, $token);

    if (!$ctx) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Forbidden. Invalid or inactive token."]);
        exit;
    }

    $estabelecimentoId = (int) $ctx['estabelecimento_id'];
    $locationId        = $ctx['location_id'] !== null ? (int) $ctx['location_id'] : null;

    // Extração e validação dos campos
    $nome           = trim((string) ($input['nome'] ?? ''));
    $cpfOriginal    = (string) ($input['cpf'] ?? '');
    $cpfLimpo       = normalize_cpf($cpfOriginal);
    $whatsappDigits = preg_replace('/\D/', '', (string) ($input['whatsapp'] ?? '')) ?? '';
    $email          = trim((string) ($input['email'] ?? ''));
    $instagramRaw   = $input['instagram'] ?? null;
    $dataNascimento = trim((string) ($input['data_nascimento'] ?? ''));
    $genero         = trim((string) ($input['genero'] ?? ''));
    $mac            = strtoupper(trim((string) ($input['mac'] ?? '')));
    $ip             = trim((string) ($input['ip'] ?? get_client_ip()));
    $senhaHotspot   = trim((string) ($input['senha_hotspot'] ?? ''));
    $consent        = $input['consent'] ?? false;

    if ($consent !== true && $consent !== 1 && $consent !== '1' && $consent !== 'true') {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Consentimento LGPD obrigatório."]);
        exit;
    }

    if ($nome === '' || !is_valid_cpf($cpfLimpo)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Nome completo e CPF válido são obrigatórios."]);
        exit;
    }

    if (strlen($whatsappDigits) < 10 || strlen($whatsappDigits) > 11) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "WhatsApp inválido. Informe DDD + número."]);
        exit;
    }

    // Regra v1 mantida: senha_hotspot = 4 últimos dígitos do WhatsApp
    $expectedPass = substr($whatsappDigits, -4);
    if ($senhaHotspot === '') {
        $senhaHotspot = $expectedPass;
    } elseif (!preg_match('/^\d{4}$/', $senhaHotspot) || $senhaHotspot !== $expectedPass) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Senha do hotspot deve corresponder aos 4 últimos dígitos do WhatsApp."]);
        exit;
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "E-mail inválido."]);
        exit;
    }
    $emailDb = $email !== '' ? $email : null;

    $instagram = parse_instagram($instagramRaw);
    if ($instagram === false) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Instagram inválido. Informe apenas o usuário sem '@' inicial e sem espaços."]);
        exit;
    }

    if (!is_valid_birthdate($dataNascimento, MIN_LEAD_AGE_YEARS)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Data de nascimento inválida ou idade mínima de " . MIN_LEAD_AGE_YEARS . " anos não atingida."]);
        exit;
    }

    if (!is_valid_gender($genero)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Gênero inválido."]);
        exit;
    }

    // Criptografia em repouso e hash de busca
    $cpfHash        = hash_cpf($cpfLimpo);
    $cpfLast4       = cpf_last4($cpfLimpo);
    $cpfMasked      = mask_cpf($cpfLast4);
    $cpfEncrypted   = encrypt_value($cpfLimpo);
    $senhaEncrypted = encrypt_value($senhaHotspot);
    $macDb          = ($mac !== '' && $mac !== '$(MAC)') ? substr($mac, 0, 17) : null;
    $ipDb           = $ip !== '' ? substr($ip, 0, 45) : null;

    // Verifica se já existe lead para determinar origem da visita (first vs recadastro)
    $stmtCheck = $pdo->prepare("
        SELECT id, location_id, hotspot_username FROM leads
        WHERE estabelecimento_id = :estab_id AND cpf_hash = :cpf_hash
        LIMIT 1
    ");
    $stmtCheck->execute([':estab_id' => $estabelecimentoId, ':cpf_hash' => $cpfHash]);
    $existingLead = $stmtCheck->fetch();
    $visitSource  = $existingLead ? 'recadastro' : 'first';

    $existingLocationId = ($existingLead && $existingLead['location_id'] !== null)
        ? (int) $existingLead['location_id']
        : null;
    $sameLocation = $existingLead && ($existingLocationId === $locationId);

    $hotspotUsername = ($existingLead && $sameLocation)
        ? trim((string) ($existingLead['hotspot_username'] ?? ''))
        : '';
    if ($hotspotUsername === '') {
        $hotspotUsername = generate_hotspot_username(
            $pdo,
            $estabelecimentoId,
            $locationId,
            $nome,
            $whatsappDigits,
            $existingLead ? (int) $existingLead['id'] : null
        );
    }

    $redirectUrl = parse_redirect_url($ctx['redirect_url'] ?? null);
    if ($redirectUrl === false) {
        $redirectUrl = null;
    }

    $pdo->beginTransaction();

    $upsertStmt = $pdo->prepare("
        INSERT INTO leads (
            estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash, hotspot_username,
            nome, whatsapp, email, instagram, data_nascimento, genero, mac_address,
            senha_hotspot, senha_hotspot_encrypted, mikrotik_sync_status, data_atualizacao
        ) VALUES (
            :estab_id, :loc_id, :cpf_masked, :cpf_enc, :cpf_last4, :cpf_hash, :hotspot_username,
            :nome, :whatsapp, :email, :instagram, :data_nascimento, :genero, :mac,
            NULL, :senha_enc, 'pending', NOW()
        )
        ON DUPLICATE KEY UPDATE
            location_id             = COALESCE(VALUES(location_id), location_id),
            cpf                     = VALUES(cpf),
            cpf_encrypted           = VALUES(cpf_encrypted),
            cpf_last4               = VALUES(cpf_last4),
            hotspot_username        = VALUES(hotspot_username),
            nome                    = VALUES(nome),
            whatsapp                = VALUES(whatsapp),
            email                   = VALUES(email),
            instagram               = VALUES(instagram),
            data_nascimento         = VALUES(data_nascimento),
            genero                  = VALUES(genero),
            mac_address             = COALESCE(VALUES(mac_address), mac_address),
            senha_hotspot           = NULL,
            senha_hotspot_encrypted = VALUES(senha_hotspot_encrypted),
            mikrotik_sync_status    = 'pending',
            data_atualizacao        = NOW()
    ");

    $upsertParams = [
        ':estab_id'         => $estabelecimentoId,
        ':loc_id'           => $locationId,
        ':cpf_masked'       => $cpfMasked,
        ':cpf_enc'          => $cpfEncrypted,
        ':cpf_last4'        => $cpfLast4,
        ':cpf_hash'         => $cpfHash,
        ':hotspot_username' => $hotspotUsername,
        ':nome'             => $nome,
        ':whatsapp'         => $whatsappDigits,
        ':email'            => $emailDb,
        ':instagram'        => $instagram,
        ':data_nascimento'  => $dataNascimento,
        ':genero'           => $genero,
        ':mac'              => $macDb,
        ':senha_enc'        => $senhaEncrypted,
    ];

    // Concorrência/recadastro em outra unidade pode colidir com o índice único de
    // username. Em vez de responder 500 e perder o cadastro, tenta o próximo sufixo
    // numérico (mantém o formato nome+4 dígitos).
    $baseHotspotUsername = $hotspotUsername;
    for ($upsertAttempt = 0; ; $upsertAttempt++) {
        try {
            $upsertStmt->execute($upsertParams);
            break;
        } catch (Throwable $upsertEx) {
            if (!is_duplicate_key_error($upsertEx) || $upsertAttempt >= 4) {
                throw $upsertEx;
            }
            $hotspotUsername = $baseHotspotUsername . ($upsertAttempt + 2);
            $upsertParams[':hotspot_username'] = $hotspotUsername;
        }
    }

    if ($existingLead) {
        $leadId = (int) $existingLead['id'];
    } else {
        $leadId = (int) $pdo->lastInsertId();
    }

    $textoConsentimento = trim((string) ($input['texto_consentimento'] ?? $ctx['lgpd_texto_consentimento'] ?? ''));
    if ($textoConsentimento === '') {
        $textoConsentimento = 'Autorizo o uso dos meus dados conforme a LGPD — Lei 13.709/2018.';
    }

    $stmtConsent = $pdo->prepare("
        INSERT INTO consents (lead_id, estabelecimento_id, location_id, versao_termo, texto_consentimento, ip_address, user_agent)
        VALUES (:lead_id, :estab_id, :loc_id, :versao, :texto, :ip, :ua)
    ");
    $stmtConsent->execute([
        ':lead_id'  => $leadId,
        ':estab_id' => $estabelecimentoId,
        ':loc_id'   => $locationId,
        ':versao'   => CONSENT_VERSION,
        ':texto'    => $textoConsentimento,
        ':ip'       => get_client_ip(),
        ':ua'       => get_user_agent(),
    ]);

    $stmtVisit = $pdo->prepare("
        INSERT INTO visits (lead_id, estabelecimento_id, location_id, mac_address, ip_address, source)
        VALUES (:lead_id, :estab_id, :loc_id, :mac, :ip, :source)
    ");
    $stmtVisit->execute([
        ':lead_id'  => $leadId,
        ':estab_id' => $estabelecimentoId,
        ':loc_id'   => $locationId,
        ':mac'      => $macDb,
        ':ip'       => $ipDb,
        ':source'   => $visitSource,
    ]);

    write_audit_log(
        $pdo,
        $estabelecimentoId,
        'lead',
        $leadId,
        $existingLead ? 'lead_recadastro' : 'lead_cadastro',
        ['location_id' => $locationId, 'versao_termo' => CONSENT_VERSION]
    );

    $pdo->commit();

    // Tentativa imediata de Push no MikroTik (graceful degradation)
    $hotspotCreated = false;
    if (!empty($ctx['mikrotik_ip'])) {
        require_once __DIR__ . '/router.php';
        try {
            $mkPass = resolve_mikrotik_password($ctx);
            $router = new MikroTikRouter(
                $ctx['mikrotik_ip'],
                (int) $ctx['mikrotik_port'],
                $ctx['mikrotik_api_user'],
                $mkPass
            );
            $result = $router->criarOuAtualizarUsuario($hotspotUsername, $senhaHotspot, $ctx['mikrotik_profile']);

            if ($result['ok']) {
                $hotspotCreated = true;
                $stmtSynced = $pdo->prepare("
                    UPDATE leads SET mikrotik_sync_status = 'synced', mikrotik_synced_at = NOW()
                    WHERE id = :id
                ");
                $stmtSynced->execute([':id' => $leadId]);
            }
        } catch (Throwable $routerEx) {
            // Falha de push não derruba o cadastro (o Pull assume), mas fica registrada.
            log_internal_error('sync push mikrotik lead ' . $leadId, $routerEx);
        }
    }

    http_response_code(201);
    echo json_encode([
        "status"               => "success",
        "hotspot_user_created" => $hotspotCreated,
        "sync_mode"            => $hotspotCreated ? "push" : "pull_pending",
        "lead_id"              => $leadId,
        "cpf_hash"             => $cpfHash,
        "username"             => $hotspotUsername,
        "redirect_url"         => $redirectUrl,
        "needs_revalidation"   => false,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_internal_error('sync', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
