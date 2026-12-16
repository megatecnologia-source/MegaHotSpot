<?php
/**
 * api/v1/lead_delete.php
 * Exclui um lead do estabelecimento logado, com auditoria sem CPF completo.
 * Lead pending sai da fila do pull; lead já synced pode continuar no MikroTik até expirar/remover.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

secure_session_start();
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

if (!isset($_SESSION['estabelecimento_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Não autenticado."]);
    exit;
}

validate_csrf_token();

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$leadId = (int) ($input['id'] ?? 0);
if ($leadId <= 0) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID do lead inválido."]);
    exit;
}

$estabelecimentoId = (int) $_SESSION['estabelecimento_id'];

try {
    $pdo = DB::getInstance();

    $stmtLead = $pdo->prepare("
        SELECT id, location_id, hotspot_username, cpf_last4, mikrotik_sync_status
        FROM leads
        WHERE id = :id AND estabelecimento_id = :estab_id
        LIMIT 1
    ");
    $stmtLead->execute([':id' => $leadId, ':estab_id' => $estabelecimentoId]);
    $lead = $stmtLead->fetch();

    if (!$lead) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Lead não encontrado."]);
        exit;
    }

    $wasSynced  = ($lead['mikrotik_sync_status'] === 'synced');
    $actorEmail = isset($_SESSION['admin_email']) && $_SESSION['admin_email'] !== ''
        ? (string) $_SESSION['admin_email']
        : null;

    $pdo->beginTransaction();

    $stmtDelete = $pdo->prepare("DELETE FROM leads WHERE id = :id AND estabelecimento_id = :estab_id");
    $stmtDelete->execute([':id' => $leadId, ':estab_id' => $estabelecimentoId]);

    write_audit_log($pdo, $estabelecimentoId, 'admin', null, 'lead_delete', [
        'lead_id'                => $leadId,
        'location_id'            => $lead['location_id'] !== null ? (int) $lead['location_id'] : null,
        'hotspot_username'       => $lead['hotspot_username'] !== null ? (string) $lead['hotspot_username'] : null,
        'cpf_masked'             => mask_cpf($lead['cpf_last4']),
        'mikrotik_sync_status'   => $lead['mikrotik_sync_status'],
        'mikrotik_user_remains'  => $wasSynced,
        'ator_email'             => $actorEmail,
    ]);

    $pdo->commit();

    echo json_encode([
        "status"                => "success",
        "deleted"               => 1,
        "mikrotik_user_remains" => $wasSynced,
        "message"               => $wasSynced
            ? "Lead excluído. O usuário já sincronizado pode continuar existindo no MikroTik até expirar ou ser removido manualmente."
            : "Lead excluído e removido da fila de sincronização.",
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_internal_error('lead_delete', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
