<?php
/**
 * admin/index.php
 * Painel administrativo do estabelecimento — sem CDN externo, com métricas de visitas e unidades.
 */
require_once 'auth.php';
require_once __DIR__ . '/../config/db.php';

$pdo = DB::getInstance();
$idEstab = (int) $_SESSION['estabelecimento_id'];

$stmtEst = $pdo->prepare("SELECT nome, cor_primaria, cor_secundaria, cor_fundo1, cor_fundo2 FROM estabelecimentos WHERE id = ?");
$stmtEst->execute([$idEstab]);
$estab = $stmtEst->fetch(PDO::FETCH_ASSOC);

$nomeEstab     = $estab['nome'] ?? 'Estabelecimento';
$corPrimaria   = $estab['cor_primaria'] ?? '#6C63FF';
$corSecundaria = $estab['cor_secundaria'] ?? '#4CAF50';
$corFundo1     = $estab['cor_fundo1'] ?? '#0a0a0f';

// Métricas iniciais (também atualizadas dinamicamente via leads.php quando filtrar por unidade)
$stats = [];
$stmt = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE estabelecimento_id = ?");
$stmt->execute([$idEstab]);
$stats['total'] = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE estabelecimento_id = ? AND DATE(started_at) = CURDATE()");
$stmt->execute([$idEstab]);
$stats['visitas_hoje'] = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE estabelecimento_id = ? AND DATE(started_at) = CURDATE() AND source = 'first'");
$stmt->execute([$idEstab]);
$stats['novos_hoje'] = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE estabelecimento_id = ? AND DATE(started_at) = CURDATE() AND source IN ('return', 'recadastro')");
$stmt->execute([$idEstab]);
$stats['recorrentes_hoje'] = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE estabelecimento_id = ? AND mikrotik_sync_status = 'pending'");
$stmt->execute([$idEstab]);
$stats['pendentes'] = (int) $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Admin — <?= htmlspecialchars($nomeEstab) ?></title>
    <style>
        :root {
            --cor-primaria: <?= htmlspecialchars($corPrimaria) ?>;
            --cor-secundaria: <?= htmlspecialchars($corSecundaria) ?>;
            --bg-color: <?= htmlspecialchars($corFundo1) ?>;
            --fg-color: #e2e8f0;
            --border-color: #27272a;
            --muted-color: #71717a;
            --font-display: ui-monospace, 'Cascadia Code', 'Source Code Pro', Menlo, Monaco, 'Courier New', monospace;
            --font-body: ui-monospace, 'Cascadia Code', 'Source Code Pro', Menlo, Monaco, 'Courier New', monospace;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-body);
            background-color: var(--bg-color);
            background-image:
                linear-gradient(var(--border-color) 1px, transparent 1px),
                linear-gradient(90deg, var(--border-color) 1px, transparent 1px);
            background-size: 20px 20px;
            color: var(--fg-color);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .icon {
            width: 16px;
            height: 16px;
            display: inline-block;
            vertical-align: middle;
            flex-shrink: 0;
        }

        .admin-nav {
            border-bottom: 2px solid var(--fg-color);
            background-color: rgba(10, 10, 15, 0.95);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .brand {
            font-family: var(--font-display);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--cor-primaria);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            font-size: 0.85rem;
        }

        .logout-btn {
            color: var(--fg-color);
            text-decoration: none;
            border: 1px solid var(--fg-color);
            padding: 0.4rem 1rem;
            text-transform: uppercase;
            font-family: var(--font-display);
            font-size: 0.8rem;
            transition: all 0.2s;
        }

        .logout-btn:hover {
            background-color: var(--cor-primaria);
            border-color: var(--cor-primaria);
            color: #fff;
        }

        .container {
            max-width: 1280px;
            width: 100%;
            margin: 0 auto;
            padding: 2.5rem 2rem;
            flex: 1;
        }

        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2.5rem;
        }

        .stat-card {
            background-color: rgba(10, 10, 15, 0.95);
            border: 1px solid var(--border-color);
            padding: 1.25rem;
            box-shadow: 4px 4px 0px 0px var(--border-color);
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .stat-card.alert-border {
            border-left: 4px solid var(--cor-primaria);
        }

        .stat-title {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted-color);
        }

        .stat-value {
            font-family: var(--font-display);
            font-size: 1.9rem;
            font-weight: 700;
            color: var(--fg-color);
        }

        .stat-value.accent {
            color: var(--cor-primaria);
        }

        .table-section {
            background-color: rgba(10, 10, 15, 0.95);
            border: 2px solid var(--fg-color);
            padding: 1.75rem;
            box-shadow: 8px 8px 0px 0px var(--border-color);
        }

        .section-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 1rem;
        }

        .section-title {
            font-family: var(--font-display);
            font-size: 1.4rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .controls-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            align-items: center;
        }

        .search-box {
            position: relative;
            min-width: 260px;
        }

        .search-box input {
            width: 100%;
            padding: 0.5rem 0.6rem 0.5rem 2.1rem;
            background: #12121a;
            border: 1px solid var(--border-color);
            color: var(--fg-color);
            font-family: var(--font-body);
            font-size: 0.82rem;
            outline: none;
        }

        .search-box svg {
            position: absolute;
            left: 0.6rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted-color);
        }

        .filter-select {
            padding: 0.5rem 0.75rem;
            background: #12121a;
            border: 1px solid var(--border-color);
            color: var(--fg-color);
            font-family: var(--font-body);
            font-size: 0.82rem;
            outline: none;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.5rem 0.95rem;
            border: 1px solid var(--fg-color);
            background: transparent;
            color: var(--fg-color);
            font-family: var(--font-display);
            font-size: 0.8rem;
            text-transform: uppercase;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn:hover {
            background-color: var(--cor-primaria);
            border-color: var(--cor-primaria);
            color: #fff;
        }

        .btn-danger {
            border-color: #ef4444;
            color: #ef4444;
        }

        .btn-danger:hover {
            background-color: #ef4444;
            border-color: #ef4444;
            color: #fff;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.82rem;
        }

        th, td {
            padding: 0.85rem 0.75rem;
            border-bottom: 1px solid var(--border-color);
            vertical-align: top;
        }

        th {
            font-family: var(--font-display);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--muted-color);
            font-weight: 600;
            font-size: 0.75rem;
        }

        tr:hover td {
            background-color: rgba(255, 255, 255, 0.02);
        }

        .badge {
            display: inline-block;
            padding: 0.2rem 0.45rem;
            font-size: 0.68rem;
            font-family: var(--font-display);
            text-transform: uppercase;
            font-weight: 700;
        }

        .bg-success { border: 1px solid var(--cor-secundaria); color: var(--cor-secundaria); }
        .bg-warning { border: 1px solid #eab308; color: #eab308; }
        .bg-danger  { border: 1px solid #ef4444; color: #ef4444; }
        .bg-neutral { border: 1px solid var(--border-color); color: var(--muted-color); }

        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1.5rem;
            font-size: 0.8rem;
            color: var(--muted-color);
        }

        .pagination-btns {
            display: flex;
            gap: 0.5rem;
        }

        .page-link {
            padding: 0.35rem 0.8rem;
            border: 1px solid var(--border-color);
            background: transparent;
            color: var(--fg-color);
            cursor: pointer;
            font-family: var(--font-display);
        }

        .page-link:hover:not(:disabled) {
            border-color: var(--cor-primaria);
            color: var(--cor-primaria);
        }

        .page-link:disabled {
            color: var(--muted-color);
            cursor: not-allowed;
        }

        .fw-bold { font-weight: 700; }
        .text-muted { color: var(--muted-color); }
        .small { font-size: 0.76rem; }
    </style>
</head>
<body>

    <nav class="admin-nav">
        <a class="brand" href="#">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M5 12.55a11 11 0 0 1 14.08 0"></path>
                <path d="M1.42 9a16 16 0 0 1 21.16 0"></path>
                <path d="M8.53 16.11a6 6 0 0 1 6.95 0"></path>
                <circle cx="12" cy="20" r="1"></circle>
            </svg>
            MEGA HOTSPOT
        </a>
        <div class="user-info">
            <span><?= htmlspecialchars($nomeEstab) ?></span>
            <a href="logout.php" class="logout-btn">Sair</a>
        </div>
    </nav>

    <div class="container">
        <div class="metrics-grid">
            <div class="stat-card alert-border">
                <div class="stat-title">Visitas Hoje</div>
                <div class="stat-value accent" id="m-visitas-hoje"><?= $stats['visitas_hoje'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-title">Novos Hoje</div>
                <div class="stat-value" id="m-novos-hoje"><?= $stats['novos_hoje'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-title">Recorrentes Hoje</div>
                <div class="stat-value" id="m-recorrentes-hoje"><?= $stats['recorrentes_hoje'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-title">Total de Leads</div>
                <div class="stat-value" id="m-total-leads"><?= number_format($stats['total'], 0, ',', '.') ?></div>
            </div>
            <div class="stat-card <?= $stats['pendentes'] > 0 ? 'alert-border' : '' ?>" id="card-pendentes">
                <div class="stat-title">Pendentes de Sync</div>
                <div class="stat-value <?= $stats['pendentes'] > 0 ? 'accent' : '' ?>" id="m-pendentes"><?= $stats['pendentes'] ?></div>
                <div class="stat-title" style="font-size: 0.65rem; margin-top: auto;" id="m-pendentes-sub">
                    <?= $stats['pendentes'] > 0 ? 'aguardando MikroTik' : 'tudo sincronizado' ?>
                </div>
            </div>
        </div>

        <div class="table-section">
            <div class="section-header">
                <h2 class="section-title">Leads & Visitas</h2>
                <div class="controls-bar">
                    <select id="filtro-location" class="filter-select">
                        <option value="">Todas as unidades</option>
                    </select>
                    <div class="search-box">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" id="input-busca" placeholder="Nome, CPF, WhatsApp ou Instagram...">
                    </div>
                    <a href="../api/v1/export.php" id="btn-export" class="btn">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="7 10 12 15 17 10"></polyline>
                            <line x1="12" y1="15" x2="12" y2="3"></line>
                        </svg>
                        Exportar CSV
                    </a>
                </div>
            </div>

            <div class="table-responsive">
                <table id="tabela-leads">
                    <thead>
                        <tr>
                            <th>Nome / Perfil</th>
                            <th>CPF</th>
                            <th>WhatsApp</th>
                            <th>Instagram</th>
                            <th>Unidade</th>
                            <th>Visitas</th>
                            <th>Sync</th>
                            <th style="text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody id="lista-leads">
                        <tr><td colspan="8" style="text-align: center; padding: 3rem;" class="text-muted">Carregando...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="pagination-container">
                <div id="info-paginacao">Mostrando 0 de 0 leads</div>
                <div class="pagination-btns">
                    <button class="page-link" id="btn-prev">Anterior</button>
                    <button class="page-link" id="btn-next">Próximo</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?>';
    let paginaAtual = 1;
    let buscaTimer = null;
    let locationsCarregadas = false;

    async function carregarLeads() {
        const busca      = document.getElementById('input-busca').value.trim();
        const locationId = document.getElementById('filtro-location').value;
        const lista      = document.getElementById('lista-leads');
        const info       = document.getElementById('info-paginacao');
        const exportBtn  = document.getElementById('btn-export');

        exportBtn.href = locationId
            ? `../api/v1/export.php?location_id=${encodeURIComponent(locationId)}`
            : '../api/v1/export.php';

        try {
            const url = `../api/v1/leads.php?page=${paginaAtual}&per_page=15&busca=${encodeURIComponent(busca)}&location_id=${encodeURIComponent(locationId)}`;
            const res = await fetch(url);
            const data = await res.json();

            if (!locationsCarregadas && Array.isArray(data.locations)) {
                const select = document.getElementById('filtro-location');
                data.locations.forEach(loc => {
                    const opt = document.createElement('option');
                    opt.value = loc.id;
                    opt.textContent = `${loc.nome} (${loc.tipo})`;
                    select.appendChild(opt);
                });
                locationsCarregadas = true;
            }

            if (data.metricas) {
                document.getElementById('m-visitas-hoje').textContent = data.metricas.visitas_hoje;
                document.getElementById('m-novos-hoje').textContent = data.metricas.novos_hoje;
                document.getElementById('m-recorrentes-hoje').textContent = data.metricas.recorrentes_hoje;
                document.getElementById('m-total-leads').textContent = Number(data.total || 0).toLocaleString('pt-BR');
                document.getElementById('m-pendentes').textContent = data.metricas.pendentes;
                document.getElementById('m-pendentes-sub').textContent = data.metricas.pendentes > 0 ? 'aguardando MikroTik' : 'tudo sincronizado';
            }

            if (!data.leads || data.leads.length === 0) {
                lista.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 3rem;" class="text-muted">Nenhum registro encontrado.</td></tr>';
                info.textContent = 'Mostrando 0 de 0 leads';
                document.getElementById('btn-prev').disabled = true;
                document.getElementById('btn-next').disabled = true;
                return;
            }

            lista.innerHTML = data.leads.map(lead => {
                const igText = lead.instagram ? '@' + escapeHTML(lead.instagram) : '-';
                const perfilMeta = [
                    lead.genero ? escapeHTML(lead.genero) : null,
                    lead.data_nascimento ? formatarDataCurta(lead.data_nascimento) : null
                ].filter(Boolean).join(' • ');
                const visitasInfo = `
                    <div><strong>${lead.total_visitas}x</strong> <span class="text-muted small">(30d: ${lead.visitas_30d} / 60d: ${lead.visitas_60d})</span></div>
                    <div class="small text-muted">${lead.ultima_visita ? 'Última: ' + formatarData(lead.ultima_visita) : 'Cadastro: ' + formatarData(lead.data_cadastro)}</div>
                `;
                return `
                    <tr>
                        <td>
                            <div class="fw-bold">${escapeHTML(lead.nome)}</div>
                            ${perfilMeta ? `<div class="small text-muted">${perfilMeta}</div>` : ''}
                            ${lead.email ? `<div class="small text-muted">${escapeHTML(lead.email)}</div>` : ''}
                        </td>
                        <td class="text-muted small">${escapeHTML(lead.cpf)}</td>
                        <td>${escapeHTML(lead.whatsapp)}</td>
                        <td class="small">${igText}</td>
                        <td class="small"><span class="badge bg-neutral">${escapeHTML(lead.location_nome || 'Padrão')}</span></td>
                        <td>${visitasInfo}</td>
                        <td>${getSyncBadge(lead.mikrotik_sync_status)}</td>
                        <td style="text-align: right;">
                            <div style="display: inline-flex; gap: 0.4rem; flex-wrap: wrap; justify-content: flex-end;">
                                <a href="https://wa.me/${String(lead.whatsapp).replace(/\D/g, '')}" target="_blank" class="btn" style="font-size: 0.72rem; padding: 0.3rem 0.6rem;">
                                    WhatsApp
                                </a>
                                <button type="button" class="btn btn-danger btn-delete-lead" data-id="${Number(lead.id)}" data-status="${escapeHTML(lead.mikrotik_sync_status)}" style="font-size: 0.72rem; padding: 0.3rem 0.6rem;">
                                    Excluir
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');

            lista.querySelectorAll('.btn-delete-lead').forEach(btn => {
                btn.addEventListener('click', () => excluirLead(Number(btn.dataset.id), btn.dataset.status));
            });

            const inicio = ((data.pagina - 1) * data.por_pagina) + 1;
            const fim    = Math.min(data.pagina * data.por_pagina, data.total);
            info.textContent = `Mostrando ${inicio} a ${fim} de ${data.total} leads`;

            document.getElementById('btn-prev').disabled = (paginaAtual <= 1);
            document.getElementById('btn-next').disabled = (fim >= data.total);
        } catch (err) {
            lista.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 3rem;" class="text-muted">Erro ao carregar dados.</td></tr>';
        }
    }

    function formatarData(str) {
        if (!str) return '-';
        const d = new Date(str.replace(' ', 'T'));
        return d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    function formatarDataCurta(str) {
        if (!str) return '';
        const parts = str.split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : str;
    }

    function getSyncBadge(status) {
        if (status === 'synced') return '<span class="badge bg-success">Sync</span>';
        if (status === 'pending') return '<span class="badge bg-warning">Pendente</span>';
        return '<span class="badge bg-danger">Erro</span>';
    }

    function escapeHTML(str) {
        const p = document.createElement('p');
        p.textContent = str ?? '';
        return p.innerHTML;
    }

    async function excluirLead(id, syncStatus) {
        let msg = 'Excluir este lead? Esta ação não pode ser desfeita.';
        if (syncStatus === 'synced') {
            msg = 'Este lead já foi sincronizado. Excluir do painel não remove automaticamente o usuário do MikroTik (ele pode continuar ativo até expirar). Deseja continuar?';
        }
        if (!window.confirm(msg)) return;

        try {
            const res = await fetch('../api/v1/lead_delete.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN
                },
                body: JSON.stringify({ id })
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'success') {
                window.alert(data.message || 'Erro ao excluir lead.');
                return;
            }
            window.alert(data.message || 'Lead excluído.');
            await carregarLeads();
        } catch (err) {
            window.alert('Erro de conexão ao excluir lead.');
        }
    }

    document.getElementById('input-busca').addEventListener('input', () => {
        clearTimeout(buscaTimer);
        paginaAtual = 1;
        buscaTimer = setTimeout(carregarLeads, 350);
    });

    document.getElementById('filtro-location').addEventListener('change', () => {
        paginaAtual = 1;
        carregarLeads();
    });

    document.getElementById('btn-prev').addEventListener('click', () => {
        if (paginaAtual > 1) { paginaAtual--; carregarLeads(); }
    });

    document.getElementById('btn-next').addEventListener('click', () => {
        paginaAtual++; carregarLeads();
    });

    document.addEventListener('DOMContentLoaded', carregarLeads);
    </script>
</body>
</html>
