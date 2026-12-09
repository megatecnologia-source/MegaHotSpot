<?php
/**
 * superadmin/editar.php
 * Edição de estabelecimentos, gestão de unidades (locations), teste MikroTik e pacote ZIP.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/db.php';

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: index.php"); exit; }

try {
    $pdo = DB::getInstance();
    $stmt = $pdo->prepare("SELECT * FROM estabelecimentos WHERE id = ?");
    $stmt->execute([$id]);
    $est = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$est) { header("Location: index.php"); exit; }

    $stmtLocs = $pdo->prepare("
        SELECT l.*, (SELECT COUNT(*) FROM leads ld WHERE ld.location_id = l.id) AS total_leads
        FROM locations l
        WHERE l.estabelecimento_id = ?
        ORDER BY l.id ASC
    ");
    $stmtLocs->execute([$id]);
    $locations = $stmtLocs->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    die("Erro ao carregar dados.");
}

$hasMkPass = !empty($est['mikrotik_api_pass_encrypted']) || !empty($est['mikrotik_api_pass']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Cliente — Mega Hotspot</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --cor-primaria: #e05c00; }
        .navbar { background-color: var(--cor-primaria); }
        .section-title { border-bottom: 2px solid #eee; padding-bottom: 0.5rem; margin-bottom: 1.5rem; font-weight: 700; color: #444; }
        .preview-box { border: 1px solid #ddd; border-radius: 10px; padding: 20px; text-align: center; }
        .hs-btn-preview { padding: 10px 20px; border-radius: 8px; border: none; font-weight: 700; color: #fff; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="index.php">MEGA HOTSPOT <small class="fw-light" style="font-size: 0.6em;">SUPER ADMIN</small></a>
        <div class="d-flex">
            <a href="../api/v1/gerar_pacote.php?id=<?= $id ?>" class="btn btn-success btn-sm me-2">Download Pacote ZIP (Fallback)</a>
            <a href="index.php" class="btn btn-outline-light btn-sm">Voltar</a>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card shadow-sm border-0 rounded-3 mb-4">
                <div class="card-body p-4 p-md-5">
                    <div class="d-flex justify-content-between align-items-start mb-4">
                        <h2>Editar: <?= htmlspecialchars($est['nome']) ?></h2>
                        <div class="text-end">
                            <small class="text-muted d-block">Token Fallback do Estabelecimento:</small>
                            <code class="fw-bold"><?= htmlspecialchars($est['cliente_token']) ?></code>
                        </div>
                    </div>

                    <form id="formEditar">
                        <input type="hidden" name="id" value="<?= $id ?>">

                        <!-- Seção 1: Acesso -->
                        <div class="section-title">1. Dados de Acesso ao Painel</div>
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Nome do Estabelecimento</label>
                                <input type="text" name="nome" class="form-control" required value="<?= htmlspecialchars($est['nome']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">E-mail de Login</label>
                                <input type="email" name="email_login" class="form-control" required value="<?= htmlspecialchars($est['email_login']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Nova Senha <small>(deixe em branco para não alterar)</small></label>
                                <input type="password" name="password" class="form-control" minlength="8">
                            </div>
                        </div>

                        <!-- Seção 2: MikroTik Fallback -->
                        <div class="section-title d-flex justify-content-between align-items-center">
                            <span>2. Integração MikroTik Fallback (Estabelecimento)</span>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnTestRouter">Testar Conexão</button>
                        </div>
                        <div id="routerAlert" class="alert d-none mt-2"></div>
                        <div class="row g-3 mb-4 mt-1">
                            <div class="col-md-4">
                                <label class="form-label">IP/Host do MikroTik</label>
                                <input type="text" name="mikrotik_ip" class="form-control" value="<?= htmlspecialchars($est['mikrotik_ip']) ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Porta</label>
                                <input type="number" name="mikrotik_port" class="form-control" value="<?= (int) $est['mikrotik_port'] ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Usuário API</label>
                                <input type="text" name="mikrotik_api_user" class="form-control" value="<?= htmlspecialchars($est['mikrotik_api_user']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Senha API <?= $hasMkPass ? '<span class="badge bg-success">configurada</span>' : '' ?></label>
                                <input type="password" name="mikrotik_api_pass" class="form-control" placeholder="<?= $hasMkPass ? '•••••••• (manter atual)' : 'Definir senha API' ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Profile Hotspot</label>
                                <input type="text" name="mikrotik_profile" class="form-control" value="<?= htmlspecialchars($est['mikrotik_profile']) ?>">
                            </div>
                        </div>

                        <!-- Seção 3: Branding -->
                        <div class="section-title">3. Identidade Visual (Branding)</div>
                        <div class="row mb-4">
                            <div class="col-md-8">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Logo (URL ou Upload)</label>
                                        <div class="d-flex gap-3 mb-2">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="logo_type" id="logo_type_url" value="url" checked>
                                                <label class="form-check-label" for="logo_type_url">Usar URL</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="logo_type" id="logo_type_file" value="file">
                                                <label class="form-check-label" for="logo_type_file">Fazer Upload</label>
                                            </div>
                                        </div>
                                        <input type="text" name="logo_url" id="input_logo_url" class="form-control" placeholder="https://..." value="<?= htmlspecialchars($est['logo_url'] ?? '') ?>">
                                        <input type="file" name="logo_file" id="input_logo_file" class="form-control d-none" accept="image/png, image/jpeg, image/webp, image/svg+xml">
                                        <?php if (!empty($est['logo_url']) && strpos($est['logo_url'], '/uploads/logos/') !== false): ?>
                                            <small class="text-muted d-block mt-1">Logo atual: <a href="..<?= htmlspecialchars($est['logo_url']) ?>" target="_blank">Ver Imagem</a></small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Cor Primária (Botões)</label>
                                        <input type="color" name="cor_primaria" id="cor_primaria" class="form-control form-control-color w-100" value="<?= htmlspecialchars($est['cor_primaria']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Cor Secundária</label>
                                        <input type="color" name="cor_secundaria" class="form-control form-control-color w-100" value="<?= htmlspecialchars($est['cor_secundaria']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Fundo (Início)</label>
                                        <input type="color" name="cor_fundo1" id="cor_fundo1" class="form-control form-control-color w-100" value="<?= htmlspecialchars($est['cor_fundo1']) ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Fundo (Fim)</label>
                                        <input type="color" name="cor_fundo2" id="cor_fundo2" class="form-control form-control-color w-100" value="<?= htmlspecialchars($est['cor_fundo2']) ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Mensagem de Boas-vindas</label>
                                        <input type="text" name="boas_vindas" class="form-control" value="<?= htmlspecialchars($est['boas_vindas'] ?? '') ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-block text-center">Preview</label>
                                <div class="preview-box" id="preview_bg">
                                    <div class="text-white small mb-3">Exemplo de Botão</div>
                                    <button type="button" class="hs-btn-preview" id="preview_btn">Conectar Agora</button>
                                </div>
                            </div>
                        </div>

                        <!-- Seção 4: LGPD -->
                        <div class="section-title">4. Compliance LGPD</div>
                        <div class="row g-3 mb-4">
                            <div class="col-md-8">
                                <label class="form-label">Nome Jurídico da Empresa</label>
                                <input type="text" name="lgpd_nome_empresa" class="form-control" required value="<?= htmlspecialchars($est['lgpd_nome_empresa'] ?? '') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">CNPJ</label>
                                <input type="text" name="lgpd_cnpj" class="form-control" value="<?= htmlspecialchars($est['lgpd_cnpj'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">E-mail do Responsável (DPO)</label>
                                <input type="email" name="lgpd_email_dpo" class="form-control" value="<?= htmlspecialchars($est['lgpd_email_dpo'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">URL da Política de Privacidade</label>
                                <input type="url" name="lgpd_url_politica" class="form-control" value="<?= htmlspecialchars($est['lgpd_url_politica'] ?? '') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Texto de Consentimento</label>
                                <textarea name="lgpd_texto_consentimento" class="form-control" rows="4"><?= htmlspecialchars($est['lgpd_texto_consentimento'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div id="alert" class="alert d-none"></div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-lg" id="btnSubmit">Salvar Alterações do Estabelecimento</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Seção 5: Unidades / Locations -->
            <div class="card shadow-sm border-0 rounded-3">
                <div class="card-body p-4 p-md-5">
                    <div class="section-title d-flex justify-content-between align-items-center">
                        <span>5. Unidades (Locations) & Pacotes MikroTik</span>
                    </div>

                    <div id="locAlert" class="alert d-none"></div>

                    <?php foreach ($locations as $loc): ?>
                    <?php $locHasPass = !empty($loc['mikrotik_api_pass_encrypted']); ?>
                    <div class="border rounded p-3 mb-3 bg-white">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <strong><?= htmlspecialchars($loc['nome']) ?></strong>
                                <span class="badge bg-secondary ms-1"><?= htmlspecialchars($loc['tipo']) ?></span>
                                <span class="badge <?= $loc['ativo'] ? 'bg-success' : 'bg-danger' ?> ms-1">
                                    <?= $loc['ativo'] ? 'Ativa' : 'Inativa' ?>
                                </span>
                                <span class="badge bg-info text-dark ms-1"><?= (int) $loc['total_leads'] ?> leads</span>
                                <div class="small text-muted mt-1">
                                    Token da Unidade: <code><?= htmlspecialchars($loc['cliente_token']) ?></code>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="testarLocation(<?= (int) $loc['id'] ?>)">Testar MikroTik</button>
                                <a href="../api/v1/gerar_pacote.php?location_id=<?= (int) $loc['id'] ?>" class="btn btn-sm btn-success">Pacote ZIP</a>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleLocation(<?= (int) $loc['id'] ?>)">
                                    <?= $loc['ativo'] ? 'Desativar' : 'Ativar' ?>
                                </button>
                            </div>
                        </div>

                        <form class="form-loc-update row g-2" data-loc-id="<?= (int) $loc['id'] ?>">
                            <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Nome</label>
                                <input type="text" name="nome" class="form-control form-control-sm" required value="<?= htmlspecialchars($loc['nome']) ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Tipo</label>
                                <select name="tipo" class="form-select form-select-sm">
                                    <?php foreach (['restaurante', 'loja', 'academia', 'clinica'] as $tp): ?>
                                    <option value="<?= $tp ?>" <?= $loc['tipo'] === $tp ? 'selected' : '' ?>><?= ucfirst($tp) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Endereço</label>
                                <input type="text" name="endereco" class="form-control form-control-sm" value="<?= htmlspecialchars($loc['endereco'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">IP/Host MikroTik</label>
                                <input type="text" name="mikrotik_ip" class="form-control form-control-sm" value="<?= htmlspecialchars($loc['mikrotik_ip']) ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Porta</label>
                                <input type="number" name="mikrotik_port" class="form-control form-control-sm" value="<?= (int) $loc['mikrotik_port'] ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Usuário API</label>
                                <input type="text" name="mikrotik_api_user" class="form-control form-control-sm" value="<?= htmlspecialchars($loc['mikrotik_api_user']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Senha API <?= $locHasPass ? '(configurada)' : '' ?></label>
                                <input type="password" name="mikrotik_api_pass" class="form-control form-control-sm" placeholder="<?= $locHasPass ? '•••••••• (manter)' : 'Definir' ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">Profile</label>
                                <input type="text" name="mikrotik_profile" class="form-control form-control-sm" value="<?= htmlspecialchars($loc['mikrotik_profile']) ?>">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-sm btn-primary w-100">Salvar Unidade</button>
                            </div>
                        </form>
                    </div>
                    <?php endforeach; ?>

                    <h6 class="mt-4 mb-3 fw-bold">+ Adicionar Nova Unidade</h6>
                    <form id="formNovaLocation" class="row g-2 border rounded p-3 bg-light">
                        <input type="hidden" name="estabelecimento_id" value="<?= $id ?>">
                        <div class="col-md-3">
                            <input type="text" name="nome" class="form-control form-control-sm" required placeholder="Nome (ex: Filial Centro)">
                        </div>
                        <div class="col-md-2">
                            <select name="tipo" class="form-select form-select-sm">
                                <option value="restaurante">Restaurante</option>
                                <option value="loja">Loja</option>
                                <option value="academia">Academia</option>
                                <option value="clinica">Clínica</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <input type="text" name="endereco" class="form-control form-control-sm" placeholder="Endereço">
                        </div>
                        <div class="col-md-3">
                            <input type="text" name="mikrotik_ip" class="form-control form-control-sm" placeholder="IP/Host MikroTik">
                        </div>
                        <div class="col-md-2">
                            <input type="number" name="mikrotik_port" class="form-control form-control-sm" value="443">
                        </div>
                        <div class="col-md-3">
                            <input type="text" name="mikrotik_api_user" class="form-control form-control-sm" placeholder="Usuário API">
                        </div>
                        <div class="col-md-3">
                            <input type="password" name="mikrotik_api_pass" class="form-control form-control-sm" placeholder="Senha API">
                        </div>
                        <div class="col-md-2">
                            <input type="text" name="mikrotik_profile" class="form-control form-control-sm" value="hotspot-guest">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-success w-100">Criar Unidade</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?>';

function updatePreview() {
    const cor1 = document.getElementById('cor_primaria').value;
    const bg1 = document.getElementById('cor_fundo1').value;
    const bg2 = document.getElementById('cor_fundo2').value;
    document.getElementById('preview_btn').style.backgroundColor = cor1;
    document.getElementById('preview_bg').style.background = `linear-gradient(135deg, ${bg1} 0%, ${bg2} 100%)`;
}
document.querySelectorAll('input[type=color]').forEach(input => input.addEventListener('input', updatePreview));
document.querySelectorAll('input[name="logo_type"]').forEach(radio => {
    radio.addEventListener('change', (e) => {
        document.getElementById('input_logo_url').classList.toggle('d-none', e.target.value !== 'url');
        document.getElementById('input_logo_file').classList.toggle('d-none', e.target.value === 'url');
    });
});
updatePreview();

function showLocAlert(msg, type = 'success') {
    const el = document.getElementById('locAlert');
    el.textContent = msg;
    el.className = 'alert alert-' + type;
    el.classList.remove('d-none');
}

document.getElementById('formEditar').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alertBox = document.getElementById('alert');
    const btnSubmit = document.getElementById('btnSubmit');
    alertBox.classList.add('d-none');
    btnSubmit.disabled = true;

    try {
        const res = await fetch('../api/v1/estabelecimento_update.php', {
            method: 'POST',
            body: new FormData(e.target),
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN }
        });
        const data = await res.json();
        if (data.status === 'success') {
            alertBox.textContent = 'Salvo com sucesso!';
            alertBox.className = 'alert alert-success';
            alertBox.classList.remove('d-none');
            setTimeout(() => alertBox.classList.add('d-none'), 3000);
        } else {
            alertBox.textContent = data.message || 'Erro ao salvar.';
            alertBox.className = 'alert alert-danger';
            alertBox.classList.remove('d-none');
        }
    } catch (err) {
        alertBox.textContent = 'Erro de conexão.';
        alertBox.className = 'alert alert-danger';
        alertBox.classList.remove('d-none');
    } finally {
        btnSubmit.disabled = false;
    }
});

document.getElementById('btnTestRouter').addEventListener('click', async () => {
    const alertBox = document.getElementById('routerAlert');
    const btn = document.getElementById('btnTestRouter');
    alertBox.className = 'alert alert-info';
    alertBox.textContent = 'Testando...';
    alertBox.classList.remove('d-none');
    btn.disabled = true;

    try {
        const res = await fetch('../api/v1/router_test.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ id: <?= $id ?> })
        });
        const data = await res.json();
        alertBox.className = data.status === 'success' ? 'alert alert-success' : 'alert alert-danger';
        alertBox.textContent = data.message;
    } catch (err) {
        alertBox.className = 'alert alert-danger';
        alertBox.textContent = 'Erro ao conectar com a API central.';
    } finally {
        btn.disabled = false;
    }
});

document.querySelectorAll('.form-loc-update').forEach(form => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const res = await fetch('../api/v1/location_update.php', {
                method: 'POST',
                body: new FormData(e.target),
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN }
            });
            const data = await res.json();
            if (data.status === 'success') {
                showLocAlert('Unidade atualizada com sucesso!', 'success');
            } else {
                showLocAlert(data.message || 'Erro ao atualizar unidade.', 'danger');
            }
        } catch (err) {
            showLocAlert('Erro de conexão.', 'danger');
        }
    });
});

document.getElementById('formNovaLocation').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await fetch('../api/v1/location_create.php', {
            method: 'POST',
            body: new FormData(e.target),
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN }
        });
        const data = await res.json();
        if (data.status === 'success') {
            location.reload();
        } else {
            showLocAlert(data.message || 'Erro ao criar unidade.', 'danger');
        }
    } catch (err) {
        showLocAlert('Erro de conexão.', 'danger');
    }
});

async function toggleLocation(locId) {
    try {
        const res = await fetch('../api/v1/location_toggle.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ id: locId })
        });
        const data = await res.json();
        if (data.status === 'success') {
            location.reload();
        } else {
            showLocAlert(data.message || 'Erro ao alterar status da unidade.', 'danger');
        }
    } catch (err) {
        showLocAlert('Erro de conexão.', 'danger');
    }
}

async function testarLocation(locId) {
    showLocAlert('Testando conexão com a unidade...', 'info');
    try {
        const res = await fetch('../api/v1/router_test.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ location_id: locId })
        });
        const data = await res.json();
        showLocAlert(data.message, data.status === 'success' ? 'success' : 'danger');
    } catch (err) {
        showLocAlert('Erro ao conectar com a API central.', 'danger');
    }
}
</script>

</body>
</html>
