<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin — Mega Hotspot</title>
    <link rel="stylesheet" href="assets/superadmin.css">
</head>
<body>

<div class="login-wrap">
    <div class="login-card">
        <h1 class="login-title">Mega Hotspot</h1>
        <p class="login-subtitle">Acesse o painel de controle mestre <span class="badge badge-muted">Super Admin</span></p>

        <div id="alert" class="alert alert-danger d-none"></div>

        <form id="loginForm">
            <div class="field">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" required placeholder="admin@megatecnologias.com" autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Senha</label>
                <input type="password" id="password" name="password" required placeholder="••••••••" autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary" id="btnSubmit">
                <span id="btnText">Entrar</span>
            </button>
        </form>
    </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alertBox = document.getElementById('alert');
    const btnText = document.getElementById('btnText');
    const btnSubmit = document.getElementById('btnSubmit');

    alertBox.classList.add('d-none');
    btnText.textContent = 'Entrando...';
    btnSubmit.disabled = true;

    try {
        const formData = new FormData(e.target);
        const res = await fetch('../api/v1/superlogin.php', {
            method: 'POST',
            body: JSON.stringify(Object.fromEntries(formData)),
            headers: { 'Content-Type': 'application/json' }
        });

        const data = await res.json();

        if (data.status === 'success') {
            window.location.href = 'index.php';
        } else {
            alertBox.textContent = data.message || 'Erro ao entrar.';
            alertBox.classList.remove('d-none');
            btnText.textContent = 'Entrar';
            btnSubmit.disabled = false;
        }
    } catch (err) {
        alertBox.textContent = 'Erro de conexão com o servidor.';
        alertBox.classList.remove('d-none');
        btnText.textContent = 'Entrar';
        btnSubmit.disabled = false;
    }
});
</script>

</body>
</html>
