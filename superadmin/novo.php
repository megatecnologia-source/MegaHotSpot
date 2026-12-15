<?php
/**
 * superadmin/novo.php
 * Cadastro de novos estabelecimentos com branding e LGPD.
 */
require_once __DIR__ . '/auth.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Novo Cliente — Mega Hotspot</title>
    <link rel="stylesheet" href="assets/superadmin.css">
</head>
<body>

<nav class="topbar">
    <a class="brand" href="index.php">Mega Hotspot <small>Super Admin</small></a>
    <div class="topbar-actions">
        <a href="index.php" class="btn btn-sm">Voltar</a>
    </div>
</nav>

<div class="page">
    <div class="card">
        <div class="card-header">
            <h1 class="page-title">Cadastrar Novo Estabelecimento</h1>
        </div>

        <form id="formNovo">

            <!-- Seção 1: Acesso -->
            <div class="section-title">1. Dados de Acesso ao Painel</div>
            <div class="grid grid-2">
                <div class="field">
                    <label for="nome_estab">Nome do Estabelecimento</label>
                    <input type="text" name="nome" id="nome_estab" required placeholder="Ex: Bar do João">
                </div>
                <div class="field">
                    <label for="email_login">E-mail de Login</label>
                    <input type="email" name="email_login" id="email_login" required placeholder="admin@estabelecimento.com" autocomplete="off">
                </div>
                <div class="field">
                    <label for="password">Senha Inicial</label>
                    <input type="password" name="password" id="password" required minlength="8" autocomplete="new-password">
                </div>
                <div class="field">
                    <label for="password_confirm">Confirmar Senha</label>
                    <input type="password" name="password_confirm" id="password_confirm" required autocomplete="new-password">
                </div>
            </div>

            <!-- Seção 2: Unidade Inicial & MikroTik -->
            <div class="section-title">2. Unidade Inicial (Location) &amp; MikroTik</div>
            <div class="grid grid-3">
                <div class="field">
                    <label for="location_nome">Nome da Unidade</label>
                    <input type="text" name="location_nome" id="location_nome" placeholder="Ex: Unidade Matriz">
                </div>
                <div class="field">
                    <label for="location_tipo">Tipo de Estabelecimento</label>
                    <select name="location_tipo" id="location_tipo">
                        <option value="restaurante">Restaurante / Bar</option>
                        <option value="loja">Loja / Comércio</option>
                        <option value="academia">Academia</option>
                        <option value="clinica">Clínica / Consultório</option>
                    </select>
                </div>
                <div class="field">
                    <label for="location_endereco">Endereço da Unidade</label>
                    <input type="text" name="location_endereco" id="location_endereco" placeholder="Rua, nº, bairro">
                </div>
                <div class="field">
                    <label for="mikrotik_ip">IP/Host do MikroTik</label>
                    <input type="text" name="mikrotik_ip" id="mikrotik_ip" placeholder="192.168.88.1">
                </div>
                <div class="field">
                    <label for="mikrotik_port">Porta</label>
                    <input type="number" name="mikrotik_port" id="mikrotik_port" value="443">
                </div>
                <div class="field">
                    <label for="mikrotik_profile">Profile Hotspot</label>
                    <input type="text" name="mikrotik_profile" id="mikrotik_profile" value="hotspot-guest">
                </div>
                <div class="field">
                    <label for="mikrotik_api_user">Usuário API</label>
                    <input type="text" name="mikrotik_api_user" id="mikrotik_api_user" autocomplete="off">
                </div>
                <div class="field">
                    <label for="mikrotik_api_pass">Senha API</label>
                    <input type="password" name="mikrotik_api_pass" id="mikrotik_api_pass" autocomplete="new-password">
                </div>
            </div>

            <!-- Seção 3: Branding -->
            <div class="section-title">3. Identidade Visual (Branding)</div>
            <div class="grid grid-2">
                <div>
                    <div class="field mb-2">
                        <span class="field-label">Logo (URL ou Upload)</span>
                        <div class="radio-row">
                            <label>
                                <input type="radio" name="logo_type" id="logo_type_url" value="url" checked>
                                Usar URL
                            </label>
                            <label>
                                <input type="radio" name="logo_type" id="logo_type_file" value="file">
                                Fazer Upload
                            </label>
                        </div>
                        <input type="url" name="logo_url" id="input_logo_url" placeholder="https://...">
                        <input type="file" name="logo_file" id="input_logo_file" class="d-none" accept="image/png, image/jpeg, image/webp, image/svg+xml">
                    </div>
                    <div class="grid grid-2">
                        <div class="field">
                            <label for="cor_primaria">Cor Primária (Botões)</label>
                            <input type="color" name="cor_primaria" id="cor_primaria" value="#6C63FF">
                        </div>
                        <div class="field">
                            <label for="cor_secundaria">Cor Secundária</label>
                            <input type="color" name="cor_secundaria" id="cor_secundaria" value="#4CAF50">
                        </div>
                        <div class="field">
                            <label for="cor_fundo1">Fundo (Início)</label>
                            <input type="color" name="cor_fundo1" id="cor_fundo1" value="#0f0f1a">
                        </div>
                        <div class="field">
                            <label for="cor_fundo2">Fundo (Fim)</label>
                            <input type="color" name="cor_fundo2" id="cor_fundo2" value="#1a1a3e">
                        </div>
                    </div>
                    <div class="field mt-2">
                        <label for="boas_vindas">Mensagem de Boas-vindas</label>
                        <input type="text" name="boas_vindas" id="boas_vindas" placeholder="Wi-Fi Grátis para você!">
                    </div>
                </div>
                <div>
                    <span class="field-label">Preview em tempo real</span>
                    <div class="preview-box mt-1" id="preview_bg">
                        <div class="small muted mb-3">Exemplo de Botão</div>
                        <button type="button" class="hs-btn-preview" id="preview_btn">Conectar Agora</button>
                    </div>
                </div>
            </div>

            <!-- Seção 4: LGPD -->
            <div class="section-title">4. Compliance LGPD</div>
            <div class="grid grid-3">
                <div class="field span-2">
                    <label for="lgpd_nome">Nome Jurídico da Empresa</label>
                    <input type="text" name="lgpd_nome_empresa" id="lgpd_nome" required>
                </div>
                <div class="field">
                    <label for="lgpd_cnpj">CNPJ</label>
                    <input type="text" name="lgpd_cnpj" id="lgpd_cnpj" placeholder="00.000.000/0001-00">
                </div>
                <div class="field">
                    <label for="lgpd_email_dpo">E-mail do Responsável (DPO)</label>
                    <input type="email" name="lgpd_email_dpo" id="lgpd_email_dpo" placeholder="privacidade@...">
                </div>
                <div class="field span-2">
                    <label for="lgpd_url_politica">URL da Política de Privacidade</label>
                    <input type="url" name="lgpd_url_politica" id="lgpd_url_politica">
                </div>
                <div class="field span-3">
                    <label for="lgpd_texto">Texto de Consentimento</label>
                    <textarea name="lgpd_texto_consentimento" id="lgpd_texto" rows="4"></textarea>
                </div>
            </div>

            <hr class="divider">

            <div id="alert" class="alert d-none"></div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg btn-block" id="btnSubmit">Criar Estabelecimento</button>
            </div>

        </form>
    </div>
</div>

<!-- Modal Sucesso -->
<div class="modal-overlay d-none" id="modalSucesso">
    <div class="modal-box">
        <div class="modal-head">Estabelecimento Criado</div>
        <div class="modal-body text-center">
            <p>O cliente foi cadastrado com sucesso. Guarde o token abaixo:</p>
            <div class="token-row">
                <input type="text" id="tokenField" class="input text-center fw-bold" readonly>
                <button class="btn btn-sm" type="button" onclick="copyToken()">Copiar</button>
            </div>
            <p class="small muted">Use este token para configurar o portal captivo do cliente.</p>
        </div>
        <div class="modal-foot">
            <a href="index.php" class="btn btn-primary btn-block">Voltar para a Listagem</a>
        </div>
    </div>
</div>

<script>
// Preview em tempo real
function updatePreview() {
    const cor1 = document.getElementById('cor_primaria').value;
    const bg1 = document.getElementById('cor_fundo1').value;
    const bg2 = document.getElementById('cor_fundo2').value;

    document.getElementById('preview_btn').style.backgroundColor = cor1;
    document.getElementById('preview_bg').style.background = `linear-gradient(135deg, ${bg1} 0%, ${bg2} 100%)`;
}

document.querySelectorAll('input[type=color]').forEach(input => {
    input.addEventListener('input', updatePreview);
});

// Auto-fill LGPD
document.getElementById('lgpd_nome').addEventListener('input', (e) => {
    const nome = e.target.value || '[NOME_EMPRESA]';
    const texto = `Autorizo o uso dos meus dados (nome, CPF, WhatsApp e e-mail) por ${nome} para fins de comunicação comercial e relacionamento, conforme a Lei Geral de Proteção de Dados (LGPD — Lei 13.709/2018).`;
    document.getElementById('lgpd_texto').value = texto;
});

// Toggle Logo Input
document.querySelectorAll('input[name="logo_type"]').forEach(radio => {
    radio.addEventListener('change', (e) => {
        if (e.target.value === 'url') {
            document.getElementById('input_logo_url').classList.remove('d-none');
            document.getElementById('input_logo_file').classList.add('d-none');
        } else {
            document.getElementById('input_logo_url').classList.add('d-none');
            document.getElementById('input_logo_file').classList.remove('d-none');
        }
    });
});

updatePreview();

// Submit
document.getElementById('formNovo').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alertBox = document.getElementById('alert');
    const btnSubmit = document.getElementById('btnSubmit');

    alertBox.classList.add('d-none');
    btnSubmit.disabled = true;

    try {
        const formData = new FormData(e.target);
        const res = await fetch('../api/v1/estabelecimento_create.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
            }
        });

        const data = await res.json();

        if (data.status === 'success') {
            document.getElementById('tokenField').value = data.token;
            document.getElementById('modalSucesso').classList.remove('d-none');
        } else {
            alertBox.textContent = data.message || 'Erro ao criar.';
            alertBox.className = 'alert alert-danger';
            alertBox.classList.remove('d-none');
            btnSubmit.disabled = false;
        }
    } catch (err) {
        alertBox.textContent = 'Erro de conexão.';
        alertBox.className = 'alert alert-danger';
        alertBox.classList.remove('d-none');
        btnSubmit.disabled = false;
    }
});

function copyToken() {
    const field = document.getElementById('tokenField');
    field.select();
    document.execCommand('copy');
    alert('Token copiado!');
}
</script>

</body>
</html>
