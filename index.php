<?php
/**
 * index.php — raiz do domínio principal.
 * O site público é o painel; a API vive em /api/v1.
 */
require_once __DIR__ . '/config/app.php';

header('Location: ' . PAINEL_BASE_URL . '/admin/', true, 302);
exit;
