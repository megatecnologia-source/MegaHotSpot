<?php
/**
 * superadmin/auth.php
 * Proteção de páginas do superadmin.
 *
 * Quando o superadmin está marcado para trocar a senha no primeiro login,
 * todas as páginas redirecionam para trocar_senha.php — exceto a própria
 * página de troca, que define $allowPasswordChangePage = true antes do include.
 */
require_once __DIR__ . '/../config/security.php';
secure_session_start();

if (!isset($_SESSION['superadmin_id'])) {
    header("Location: login.php");
    exit;
}

if (empty($allowPasswordChangePage) && !empty($_SESSION['superadmin_must_change_password'])) {
    header("Location: trocar_senha.php");
    exit;
}
