<?php
/**
 * superadmin/trocar_senha.php
 * Troca de senha do superadmin. É obrigatória no primeiro login
 * (quando must_change_password = 1) e pode ser usada a qualquer momento.
 */
$allowPasswordChangePage = true;
require_once __DIR__ . '/auth.php';

$mustChange = !empty($_SESSION['superadmin_must_change_password']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trocar Senha — Mega Hotspot</title>
    <link rel="stylesheet" href="assets/superadmin.css">
</head>
<body>

<nav class="topbar">
    <a class="brand" href="index.php">Mega Hotspot <small>Super Admin</small></a>
    <div class="topbar-actions">
        <?php if (!$mustChange): ?>
            <a href="index.php" class="btn btn-sm">Voltar</a>
        <?php endif; ?>
        <a href="logout.php" class="btn btn-sm">Sair</a>
    </div>
</nav>

<div class="page page-narrow">
    <div class="card">
        <div class="card-header">
            <h1 class="page-title">Trocar Senha</h1>
        </div>

        <?php if ($mustChange): ?>
            <div class="alert alert-info">
                Este é o primeiro acesso com a senha inicial do deploy. Defina uma senha nova para continuar.
            </div>
        <?php endif; ?>

        <div id="alert" class="alert d-none"></div>

        <form id="formSenha">
            <div class="field mb-2">
                <label for="current_password">Senha Atual</label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
            </div>
            <div class="field mb-2">
                <label for="new_password">Nova Senha (mínimo 8 caracteres)</label>
                <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
            </div>
            <div class="field mb-2">
                <label for="new_password_confirm">Confirmar Nova Senha</label>
                <input type="password" id="new_password_confirm" name="new_password_confirm" required minlength="8" autocomplete="new-password">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-block" id="btnSubmit">Salvar Nova Senha</button>
            </div>
        </form>
    </div>
</div>

<script>
const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?>';

document.getElementById('formSenha').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alertBox = document.getElementById('alert');
    const btn = document.getElementById('btnSubmit');

    alertBox.classList.add('d-none');
    btn.disabled = true;
    btn.textContent = 'Salvando...';

    try {
        const res = await fetch('../api/v1/superadmin_password.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN
            },
            body: JSON.stringify(Object.fromEntries(new FormData(e.target)))
        });
        const data = await res.json();

        if (data.status === 'success') {
            alertBox.textContent = 'Senha alterada com sucesso. Redirecionando...';
            alertBox.className = 'alert alert-success';
            alertBox.classList.remove('d-none');
            setTimeout(() => { window.location.href = 'index.php'; }, 1200);
            return;
        }

        alertBox.textContent = data.message || 'Erro ao alterar a senha.';
        alertBox.className = 'alert alert-danger';
        alertBox.classList.remove('d-none');
    } catch (err) {
        alertBox.textContent = 'Erro de conexão com o servidor.';
        alertBox.className = 'alert alert-danger';
        alertBox.classList.remove('d-none');
    }

    btn.disabled = false;
    btn.textContent = 'Salvar Nova Senha';
});
</script>

</body>
</html>
