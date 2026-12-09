<?php
session_start();
if (isset($_SESSION['estabelecimento_id'])) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Mega Hotspot</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: ui-monospace, 'Cascadia Code', 'Source Code Pro', Menlo, Monaco, 'Courier New', monospace;
            background-color: #0a0a0f;
            background-image:
                linear-gradient(#27272a 1px, transparent 1px),
                linear-gradient(90deg, #27272a 1px, transparent 1px);
            background-size: 20px 20px;
            color: #e2e8f0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
            background: rgba(10, 10, 15, 0.96);
            border: 2px solid #e2e8f0;
            box-shadow: 8px 8px 0 0 #27272a;
            padding: 2.25rem;
        }
        .title {
            color: #6C63FF;
            font-size: 1.4rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.4rem;
        }
        .subtitle {
            color: #71717a;
            font-size: 0.82rem;
            margin-bottom: 1.75rem;
        }
        .field { margin-bottom: 1.25rem; }
        .field label {
            display: block;
            font-size: 0.75rem;
            text-transform: uppercase;
            color: #71717a;
            margin-bottom: 0.4rem;
        }
        .field input {
            width: 100%;
            padding: 0.75rem;
            background: #12121a;
            border: 1px solid #27272a;
            color: #e2e8f0;
            font-family: inherit;
            font-size: 0.9rem;
            outline: none;
        }
        .field input:focus { border-color: #6C63FF; }
        .btn {
            width: 100%;
            padding: 0.9rem;
            border: 2px solid #6C63FF;
            background: transparent;
            color: #e2e8f0;
            font-family: inherit;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            cursor: pointer;
        }
        .btn:hover:not(:disabled) { background: #6C63FF; color: #fff; }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .alert-error {
            border: 1px solid #ef4444;
            color: #ef4444;
            background: rgba(239, 68, 68, 0.1);
            padding: 0.75rem;
            font-size: 0.8rem;
            margin-bottom: 1.25rem;
        }
        .d-none { display: none; }
    </style>
</head>
<body>
    <div class="login-card">
        <h1 class="title">Mega Hotspot</h1>
        <p class="subtitle">Faça login para acompanhar seus leads e visitas</p>

        <div id="error-msg" class="alert-error d-none"></div>

        <form id="loginForm">
            <div class="field">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" required placeholder="seu@email.com">
            </div>
            <div class="field">
                <label for="password">Senha</label>
                <input type="password" id="password" name="password" required placeholder="••••••••">
            </div>
            <button type="submit" class="btn" id="btnSubmit">Entrar</button>
        </form>
    </div>

    <script>
    document.getElementById('loginForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnSubmit');
        const errDiv = document.getElementById('error-msg');

        btn.disabled = true;
        errDiv.classList.add('d-none');

        const formData = new FormData(e.target);
        try {
            const res = await fetch('../api/v1/login.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.status === 'success') {
                window.location.href = 'index.php';
            } else {
                errDiv.textContent = data.message || 'Falha ao autenticar.';
                errDiv.classList.remove('d-none');
                btn.disabled = false;
            }
        } catch (error) {
            errDiv.textContent = 'Erro de comunicação com o servidor.';
            errDiv.classList.remove('d-none');
            btn.disabled = false;
        }
    });
    </script>
</body>
</html>
