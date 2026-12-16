<?php
/**
 * api/v1/gerar_pacote.php
 * Gera arquivo ZIP personalizado do portal captivo por location (ou fallback por estabelecimento).
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/db.php';

secure_session_start();

if (!isset($_SESSION['superadmin_id'])) {
    http_response_code(401);
    exit("Não autorizado.");
}

$locationId = (int) ($_GET['location_id'] ?? 0);
$estabId    = (int) ($_GET['id'] ?? 0);

if ($locationId <= 0 && $estabId <= 0) {
    exit("ID inválido.");
}

try {
    $pdo = DB::getInstance();

    $location = null;
    if ($locationId > 0) {
        $stmt = $pdo->prepare("
            SELECT l.id AS loc_id, l.nome AS loc_nome, l.cliente_token AS loc_token, e.*
            FROM locations l
            INNER JOIN estabelecimentos e ON e.id = l.estabelecimento_id
            WHERE l.id = ?
        ");
        $stmt->execute([$locationId]);
        $row = $stmt->fetch();
        if (!$row) {
            exit("Unidade não encontrada.");
        }
        $est      = $row;
        $location = [
            'id'    => $row['loc_id'],
            'nome'  => $row['loc_nome'],
            'token' => $row['loc_token'],
        ];
    } else {
        $stmt = $pdo->prepare("SELECT * FROM estabelecimentos WHERE id = ?");
        $stmt->execute([$estabId]);
        $est = $stmt->fetch();
        if (!$est) {
            exit("Estabelecimento não encontrado.");
        }

        // Pacote legado do estabelecimento: com uma única unidade ativa, usa o token
        // dela para que o portal crie o lead na unidade (nunca em "Padrão").
        $single = establishment_single_active_location($pdo, (int) $est['id']);
        if ($single !== null) {
            $location = [
                'id'    => (int) $single['id'],
                'nome'  => (string) $single['nome'],
                'token' => (string) $single['cliente_token'],
            ];
        }
    }

    $tokenUso     = $location ? $location['token'] : $est['cliente_token'];
    $locationNome = $location ? $location['nome'] : $est['nome'];

    $lgpdTexto = $est['lgpd_texto_consentimento']
        ?: 'Autorizo o uso dos meus dados conforme a LGPD — Lei 13.709/2018.';

    $logoUrl          = (string) ($est['logo_url'] ?? '');
    $isLocalLogo      = false;
    $localLogoPath    = '';
    $mikrotikLogoPath = '';

    if (strpos($logoUrl, '/uploads/logos/') === 0) {
        $isLocalLogo      = true;
        $baseDir          = dirname(__DIR__, 2);
        $localLogoPath    = $baseDir . $logoUrl;
        $ext              = pathinfo($localLogoPath, PATHINFO_EXTENSION) ?: 'png';
        $mikrotikLogoPath = 'img/logo_cliente.' . $ext;
        $logoUrl          = $mikrotikLogoPath;
    }

    $configObj = [
        'apiUrl'         => API_BASE_URL . '/api/v1/sync.php',
        'syncStatusUrl'  => API_BASE_URL . '/api/v1/sync_status.php',
        'visitUrl'       => API_BASE_URL . '/api/v1/visit.php',
        'macCheckUrl'    => API_BASE_URL . '/api/v1/mac_check.php',
        'token'          => $tokenUso,
        'nome'           => $est['nome'],
        'locationNome'   => $locationNome,
        'logoUrl'        => $logoUrl,
        'corPrimaria'    => $est['cor_primaria'],
        'corSecundaria'  => $est['cor_secundaria'],
        'corFundo1'      => $est['cor_fundo1'],
        'corFundo2'      => $est['cor_fundo2'],
        'boasVindas'     => $est['boas_vindas'] ?? '',
        'consentVersion' => CONSENT_VERSION,
        'lgpd'           => [
            'nomeEmpresa'        => $est['lgpd_nome_empresa'] ?? '',
            'cnpj'               => $est['lgpd_cnpj'] ?? '',
            'emailDpo'           => $est['lgpd_email_dpo'] ?? '',
            'urlPolitica'        => $est['lgpd_url_politica'] ?? '',
            'textoConsentimento' => $lgpdTexto,
            'textoRodape'        => 'Dados protegidos. Não compartilhamos com terceiros sem autorização.',
        ],
    ];

    $jsonFlags   = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
    $configBlock = 'const HOTSPOT_CONFIG = ' . json_encode($configObj, $jsonFlags) . ';';

    $templatePath = __DIR__ . '/../../hotspot/login.html';
    if (!file_exists($templatePath)) {
        exit("Template login.html não encontrado.");
    }

    $template = file_get_contents($templatePath);
    $loginPersonalizado = preg_replace(
        '/const HOTSPOT_CONFIG\s*=\s*\{.*?\};/s',
        str_replace('$', '\\$', $configBlock),
        $template
    );

    $aloginPath = __DIR__ . '/../../hotspot/alogin.html';
    $aloginPersonalizado = file_exists($aloginPath)
        ? preg_replace('/const HOTSPOT_CONFIG\s*=\s*\{.*?\};/s', str_replace('$', '\\$', $configBlock), file_get_contents($aloginPath))
        : null;

    $zip     = new ZipArchive();
    $tmpFile = tempnam(sys_get_temp_dir(), 'hotspot_');
    if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        exit("Não foi possível criar o arquivo temporário ZIP.");
    }

    $zip->addFromString('hotspot/login.html', $loginPersonalizado);
    if ($aloginPersonalizado !== null) {
        $zip->addFromString('hotspot/alogin.html', $aloginPersonalizado);
    }

    $hotspotDir = __DIR__ . '/../../hotspot/';
    $fixos = [
        'index.html',
        'css/style.css',
        'status.html',
        'logout.html',
        'error.html',
        'md5.js',
        'img/user.svg',
        'img/password.svg',
    ];

    foreach ($fixos as $f) {
        $fullPath = $hotspotDir . $f;
        if (file_exists($fullPath)) {
            $zip->addFile($fullPath, 'hotspot/' . $f);
        }
    }

    if ($isLocalLogo && $localLogoPath !== '' && file_exists($localLogoPath)) {
        $zip->addFile($localLogoPath, 'hotspot/' . $mikrotikLogoPath);
    }

    $scriptTemplatePath = __DIR__ . '/../../docs/mikrotik/mega-hotspot-sync.rsc';
    if (file_exists($scriptTemplatePath)) {
        $zip->addFile($scriptTemplatePath, 'mikrotik/mega-hotspot-sync.rsc');
    }

    $instructionsPath = __DIR__ . '/../../docs/mikrotik/instrucoes-pacote.txt';
    if (file_exists($instructionsPath)) {
        $zip->addFile($instructionsPath, 'LEIA-ME.txt');
    }

    $zip->close();

    $slugBase = $location ? ($est['nome'] . '-' . $location['nome']) : $est['nome'];
    $slug     = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($slugBase)), '-');

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="hotspot-' . $slug . '.zip"');
    header('Content-Length: ' . filesize($tmpFile));
    header('Pragma: no-cache');
    header('Expires: 0');
    readfile($tmpFile);

    unlink($tmpFile);
    exit;
} catch (Throwable $e) {
    log_internal_error('gerar_pacote', $e);
    http_response_code(500);
    exit("Erro ao gerar pacote.");
}
