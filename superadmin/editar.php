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
    <link rel="stylesheet" href="assets/superadmin.css">
</head>
<body>

<nav class="topbar">
    <a class="brand" href="index.php">Mega Hotspot <small>Super Admin</small></a>
    <div class="topbar-actions">
        <?php
        $hasActiveLocation = false;
        foreach ($locations as $locCheck) {
            if (!empty($locCheck['ativo'])) {
                $hasActiveLocation = true;
                break;
            }
        }
        ?>
        <?php if (!$hasActiveLocation): ?>
            <a href="../api/v1/gerar_pacote.php?id=<?= $id ?>" class="btn btn-sm btn-success"
               title="Pacote legado sem unidade. Cadastre uma unidade e use o Pacote ZIP dela.">
                Pacote ZIP do Estabelecimento (legado)
            </a>
        <?php endif; ?>
        <a href="index.php" class="btn btn-sm">Voltar</a>
    </div>
</nav>

<div class="page">
    <div class="card">
        <div class="card-header">
            <h1 class="page-title">Editar: <?= htmlspecialchars($est['nome']) ?></h1>
            <div class="text-end">
                <span class="field-label d-block">Token legado do estabelecimento</span>
                <code class="fw-bold"><?= htmlspecialchars($est['cliente_token']) ?></code>
                <div class="small muted mt-1">
                    Compatibilidade apenas. No portal e no script do MikroTik use o
                    <strong>Token da Unidade</strong> (seção 5).
                </div>
            </div>
        </div>

        <form id="formEditar">
            <input type="hidden" name="id" value="<?= $id ?>">

            <!-- Seção 1: Acesso -->
            <div class="section-title">1. Dados de Acesso ao Painel</div>
            <div class="grid grid-3">
                <div class="field">
                    <label for="nome">Nome do Estabelecimento</label>
                    <input type="text" name="nome" id="nome" required value="<?= htmlspecialchars($est['nome']) ?>">
                </div>
                <div class="field">
                    <label for="email_login">E-mail de Login</label>
                    <input type="email" name="email_login" id="email_login" required value="<?= htmlspecialchars($est['email_login']) ?>">
                </div>
                <div class="field">
                    <label for="password">Nova Senha <span class="hint">(deixe em branco para não alterar)</span></label>
                    <input type="password" name="password" id="password" minlength="8" autocomplete="new-password">
                </div>
            </div>

            <!-- Seção 2: MikroTik Fallback -->
            <div class="section-title">
                <span>2. Integração MikroTik Fallback (Estabelecimento)</span>
                <button type="button" class="btn btn-sm" id="btnTestRouter">Testar Conexão</button>
            </div>
            <div id="routerAlert" class="alert d-none"></div>
            <div class="grid grid-3">
                <div class="field">
                    <label for="mikrotik_ip">IP/Host do MikroTik</label>
                    <input type="text" name="mikrotik_ip" id="mikrotik_ip" value="<?= htmlspecialchars($est['mikrotik_ip']) ?>">
                </div>
                <div class="field">
                    <label for="mikrotik_port">Porta</label>
                    <input type="number" name="mikrotik_port" id="mikrotik_port" value="<?= (int) $est['mikrotik_port'] ?>">
                </div>
                <div class="field">
                    <label for="mikrotik_profile">Profile Hotspot</label>
                    <input type="text" name="mikrotik_profile" id="mikrotik_profile" value="<?= htmlspecialchars($est['mikrotik_profile']) ?>">
                </div>
                <div class="field">
                    <label for="mikrotik_api_user">Usuário API</label>
                    <input type="text" name="mikrotik_api_user" id="mikrotik_api_user" value="<?= htmlspecialchars($est['mikrotik_api_user']) ?>">
                </div>
                <div class="field">
                    <label for="mikrotik_api_pass">
                        Senha API <?= $hasMkPass ? '<span class="badge badge-success">configurada</span>' : '' ?>
                    </label>
                    <input type="password" name="mikrotik_api_pass" id="mikrotik_api_pass" placeholder="<?= $hasMkPass ? '•••••••• (manter atual)' : 'Definir senha API' ?>" autocomplete="new-password">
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
                        <input type="text" name="logo_url" id="input_logo_url" placeholder="https://..." value="<?= htmlspecialchars($est['logo_url'] ?? '') ?>">
                        <input type="file" name="logo_file" id="input_logo_file" class="d-none" accept="image/png, image/jpeg, image/webp, image/svg+xml">
                        <?php if (!empty($est['logo_url']) && strpos($est['logo_url'], '/uploads/logos/') !== false): ?>
                            <span class="hint">Logo atual: <a href="..<?= htmlspecialchars($est['logo_url']) ?>" target="_blank" rel="noopener">Ver Imagem</a></span>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-2">
                        <div class="field">
                            <label for="cor_primaria">Cor Primária (Botões)</label>
                            <input type="color" name="cor_primaria" id="cor_primaria" value="<?= htmlspecialchars($est['cor_primaria']) ?>">
                        </div>
                        <div class="field">
                            <label for="cor_secundaria">Cor Secundária</label>
                            <input type="color" name="cor_secundaria" id="cor_secundaria" value="<?= htmlspecialchars($est['cor_secundaria']) ?>">
                        </div>
                        <div class="field">
                            <label for="cor_fundo1">Fundo (Início)</label>
                            <input type="color" name="cor_fundo1" id="cor_fundo1" value="<?= htmlspecialchars($est['cor_fundo1']) ?>">
                        </div>
                        <div class="field">
                            <label for="cor_fundo2">Fundo (Fim)</label>
                            <input type="color" name="cor_fundo2" id="cor_fundo2" value="<?= htmlspecialchars($est['cor_fundo2']) ?>">
                        </div>
                    </div>
                    <div class="field mt-2">
                        <label for="boas_vindas">Mensagem de Boas-vindas</label>
                        <input type="text" name="boas_vindas" id="boas_vindas" value="<?= htmlspecialchars($est['boas_vindas'] ?? '') ?>">
                    </div>
                </div>
                <div>
                    <span class="field-label">Preview</span>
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
                    <label for="lgpd_nome_empresa">Nome Jurídico da Empresa</label>
                    <input type="text" name="lgpd_nome_empresa" id="lgpd_nome_empresa" required value="<?= htmlspecialchars($est['lgpd_nome_empresa'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="lgpd_cnpj">CNPJ</label>
                    <input type="text" name="lgpd_cnpj" id="lgpd_cnpj" value="<?= htmlspecialchars($est['lgpd_cnpj'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="lgpd_email_dpo">E-mail do Responsável (DPO)</label>
                    <input type="email" name="lgpd_email_dpo" id="lgpd_email_dpo" value="<?= htmlspecialchars($est['lgpd_email_dpo'] ?? '') ?>">
                </div>
                <div class="field span-2">
                    <label for="lgpd_url_politica">URL da Política de Privacidade</label>
                    <input type="url" name="lgpd_url_politica" id="lgpd_url_politica" value="<?= htmlspecialchars($est['lgpd_url_politica'] ?? '') ?>">
                </div>
                <div class="field span-3">
                    <label for="lgpd_texto_consentimento">Texto de Consentimento</label>
                    <textarea name="lgpd_texto_consentimento" id="lgpd_texto_consentimento" rows="4"><?= htmlspecialchars($est['lgpd_texto_consentimento'] ?? '') ?></textarea>
                </div>
            </div>

            <div id="alert" class="alert d-none"></div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg btn-block" id="btnSubmit">Salvar Alterações do Estabelecimento</button>
            </div>
        </form>
    </div>

    <!-- Seção 5: Unidades / Locations -->
    <div class="card">
        <div class="section-title">5. Unidades (Locations) &amp; Pacotes MikroTik</div>

        <div id="locAlert" class="alert d-none"></div>

        <?php foreach ($locations as $loc): ?>
        <?php $locHasPass = !empty($loc['mikrotik_api_pass_encrypted']); ?>
        <div class="location-card">
            <div class="location-head">
                <div>
                    <strong><?= htmlspecialchars($loc['nome']) ?></strong>
                    <span class="badge badge-muted"><?= htmlspecialchars($loc['tipo']) ?></span>
                    <span class="badge <?= $loc['ativo'] ? 'badge-success' : 'badge-danger' ?>">
                        <?= $loc['ativo'] ? 'Ativa' : 'Inativa' ?>
                    </span>
                    <span class="badge badge-info"><?= (int) $loc['total_leads'] ?> leads</span>
                    <div class="small muted mt-1">
                        Token da Unidade: <code><?= htmlspecialchars($loc['cliente_token']) ?></code>
                    </div>
                </div>
                <div class="flex-row">
                    <button type="button" class="btn btn-sm" onclick="testarLocation(<?= (int) $loc['id'] ?>)">Testar MikroTik</button>
                    <a href="../api/v1/gerar_pacote.php?location_id=<?= (int) $loc['id'] ?>" class="btn btn-sm btn-success">Pacote ZIP</a>
                    <button type="button" class="btn btn-sm btn-muted" onclick="toggleLocation(<?= (int) $loc['id'] ?>)">
                        <?= $loc['ativo'] ? 'Desativar' : 'Ativar' ?>
                    </button>
                </div>
            </div>

            <form class="form-loc-update grid grid-4" data-loc-id="<?= (int) $loc['id'] ?>">
                <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                <div class="field">
                    <label>Nome</label>
                    <input type="text" name="nome" required value="<?= htmlspecialchars($loc['nome']) ?>">
                </div>
                <div class="field">
                    <label>Tipo</label>
                    <select name="tipo">
                        <?php foreach (['restaurante', 'loja', 'academia', 'clinica'] as $tp): ?>
                        <option value="<?= $tp ?>" <?= $loc['tipo'] === $tp ? 'selected' : '' ?>><?= ucfirst($tp) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field span-2">
                    <label>Endereço</label>
                    <input type="text" name="endereco" value="<?= htmlspecialchars($loc['endereco'] ?? '') ?>">
                </div>
                <div class="field span-2">
                    <label>URL de Redirecionamento Pós-login <span class="hint">(opcional; vazio = liberar direto)</span></label>
                    <input type="url" name="redirect_url" placeholder="https://..." value="<?= htmlspecialchars($loc['redirect_url'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>IP/Host MikroTik</label>
                    <input type="text" name="mikrotik_ip" value="<?= htmlspecialchars($loc['mikrotik_ip']) ?>">
                </div>
                <div class="field">
                    <label>Porta</label>
                    <input type="number" name="mikrotik_port" value="<?= (int) $loc['mikrotik_port'] ?>">
                </div>
                <div class="field">
                    <label>Profile</label>
                    <input type="text" name="mikrotik_profile" value="<?= htmlspecialchars($loc['mikrotik_profile']) ?>">
                </div>
                <div class="field">
                    <label>Usuário API</label>
                    <input type="text" name="mikrotik_api_user" value="<?= htmlspecialchars($loc['mikrotik_api_user']) ?>">
                </div>
                <div class="field">
                    <label>Senha API <?= $locHasPass ? '(configurada)' : '' ?></label>
                    <input type="password" name="mikrotik_api_pass" placeholder="<?= $locHasPass ? '•••••••• (manter)' : 'Definir' ?>" autocomplete="new-password">
                </div>
                <div class="field" style="justify-content: flex-end;">
                    <button type="submit" class="btn btn-sm btn-primary">Salvar Unidade</button>
                </div>
            </form>
        </div>
        <?php endforeach; ?>

        <h2 class="section-title mt-3">+ Adicionar Nova Unidade</h2>
        <form id="formNovaLocation" class="grid grid-4">
            <input type="hidden" name="estabelecimento_id" value="<?= $id ?>">
            <div class="field">
                <label>Nome</label>
                <input type="text" name="nome" required placeholder="Nome (ex: Filial Centro)">
            </div>
            <div class="field">
                <label>Tipo</label>
                <select name="tipo">
                    <option value="restaurante">Restaurante</option>
                    <option value="loja">Loja</option>
                    <option value="academia">Academia</option>
                    <option value="clinica">Clínica</option>
                </select>
            </div>
            <div class="field span-2">
                <label>Endereço</label>
                <input type="text" name="endereco" placeholder="Endereço">
            </div>
            <div class="field span-2">
                <label>URL de Redirecionamento Pós-login <span class="hint">(opcional)</span></label>
                <input type="url" name="redirect_url" placeholder="https://... (vazio = liberar direto)">
            </div>
            <div class="field">
                <label>IP/Host MikroTik</label>
                <input type="text" name="mikrotik_ip" placeholder="IP/Host MikroTik">
            </div>
            <div class="field">
                <label>Porta</label>
                <input type="number" name="mikrotik_port" value="443">
            </div>
            <div class="field">
                <label>Profile</label>
                <input type="text" name="mikrotik_profile" value="hotspot-guest">
            </div>
            <div class="field">
                <label>Usuário API</label>
                <input type="text" name="mikrotik_api_user" placeholder="Usuário API">
            </div>
            <div class="field">
                <label>Senha API</label>
                <input type="password" name="mikrotik_api_pass" placeholder="Senha API" autocomplete="new-password">
            </div>
            <div class="field" style="justify-content: flex-end;">
                <button type="submit" class="btn btn-sm btn-success">Criar Unidade</button>
            </div>
        </form>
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
