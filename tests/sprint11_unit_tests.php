<?php
/**
 * tests/sprint11_unit_tests.php
 * Testes offline da Sprint 11: CORS de gateway privado, redirecionamento pós-login,
 * normalização de username, CPF com zero inicial e conteúdo do script RouterOS/pacote.
 * Executar com: php tests/sprint11_unit_tests.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/crypto.php';

$passed = 0;
$failed = 0;

function s11_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

// 1. CORS: origem de gateway privado
s11_assert(is_private_gateway_origin('http://172.16.0.1') === true, 'aceita http://172.16.0.1');
s11_assert(is_private_gateway_origin('http://192.168.88.1') === true, 'aceita http://192.168.88.1');
s11_assert(is_private_gateway_origin('http://10.0.0.1') === true, 'aceita http://10.0.0.1');
s11_assert(is_private_gateway_origin('http://10.255.255.255:8080') === true, 'aceita 10/8 com porta');
s11_assert(is_private_gateway_origin('http://172.31.255.255') === true, 'aceita limite 172.31');
s11_assert(is_private_gateway_origin('http://192.168.0.1') === true, 'aceita limite 192.168.0.1');

s11_assert(is_private_gateway_origin('https://172.16.0.1') === false, 'rejeita https em IP privado');
s11_assert(is_private_gateway_origin('http://172.15.0.1') === false, 'rejeita 172.15 (fora de 172.16/12)');
s11_assert(is_private_gateway_origin('http://172.32.0.1') === false, 'rejeita 172.32 (fora de 172.16/12)');
s11_assert(is_private_gateway_origin('http://192.169.0.1') === false, 'rejeita 192.169');
s11_assert(is_private_gateway_origin('http://8.8.8.8') === false, 'rejeita IP público');
s11_assert(is_private_gateway_origin('http://172.16.0.1.evil.example') === false, 'rejeita sufixo malicioso');
s11_assert(is_private_gateway_origin('http://172.16.0.1/caminho') === false, 'rejeita origem com caminho');
s11_assert(is_private_gateway_origin('http://user@172.16.0.1') === false, 'rejeita origem com credenciais');
s11_assert(is_private_gateway_origin('http://172.16.0.1:70000') === false, 'rejeita porta inválida');
s11_assert(is_private_gateway_origin('') === false, 'rejeita vazio');

// 2. Redirecionamento pós-login
s11_assert(parse_redirect_url('https://instagram.com/loja') === 'https://instagram.com/loja', 'aceita URL https');
s11_assert(parse_redirect_url('http://cardapio.local/promo') === 'http://cardapio.local/promo', 'aceita URL http');
s11_assert(parse_redirect_url('') === null, 'vazio vira null (sem redirecionamento)');
s11_assert(parse_redirect_url('   ') === null, 'espaços viram null');
s11_assert(parse_redirect_url('javascript:alert(1)') === false, 'rejeita javascript:');
s11_assert(parse_redirect_url('data:text/html,<script>alert(1)</script>') === false, 'rejeita data:');
s11_assert(parse_redirect_url('ftp://exemplo.com/arquivo') === false, 'rejeita ftp:');
s11_assert(parse_redirect_url('//evil.example') === false, 'rejeita URL sem esquema');
s11_assert(parse_redirect_url('https://exemplo.com/a b') === false, 'rejeita espaço na URL');
s11_assert(parse_redirect_url('https://exemplo.com/' . str_repeat('a', 500)) === false, 'rejeita URL > 500');

// 3. Username = primeiro nome normalizado + 4 últimos do WhatsApp
s11_assert(normalize_username_first_name('Emanuel Silva') === 'emanuel', 'normaliza primeiro nome');
s11_assert(normalize_username_first_name('João Pedro') === 'joao', 'remove acento do primeiro nome');
s11_assert(normalize_username_first_name('  Érica  Souza') === 'erica', 'normaliza acento maiúsculo e espaços');
s11_assert(normalize_username_first_name('123 !!!') === 'cliente', 'fallback cliente quando não há letras');

// 4. CPF / máscara como string preservam zero inicial
s11_assert(is_valid_cpf('01234567890') === true, 'is_valid_cpf aceita CPF com zero inicial');
s11_assert(is_valid_cpf('01234567891') === false, 'is_valid_cpf rejeita DV inválido com zero inicial');
s11_assert(normalize_cpf('012.345.678-90') === '01234567890', 'normalize_cpf preserva zero inicial');
s11_assert(hash_cpf('012.345.678-90') === hash('sha256', '01234567890'), 'hash_cpf preserva zero inicial');
s11_assert(cpf_last4('01234567890') === '7890', 'cpf_last4 preserva os 4 últimos');
s11_assert(cpf_last4('01234567801') === '7801', 'cpf_last4 preserva zero à esquerda? (4 dígitos)');
s11_assert(mask_cpf('0123') === '***.***.***-0123', 'mask_cpf preserva zero inicial no last4');

// 5. Script RouterOS e documentação (formato validado em campo)
$script = file_get_contents(__DIR__ . '/../docs/mikrotik/mega-hotspot-sync.rsc');
$instr  = file_get_contents(__DIR__ . '/../docs/mikrotik/instrucoes-pacote.txt');
$sprint7 = file_get_contents(__DIR__ . '/../docs/sprints/SPRINT_7_nat_cgnat.md');
$deployDoc = file_get_contents(__DIR__ . '/../docs/deploy-mikrotik.md');
$loginHtml = file_get_contents(__DIR__ . '/../hotspot/login.html');
$aloginHtml = file_get_contents(__DIR__ . '/../hotspot/alogin.html');

s11_assert(is_string($script) && $script !== '', 'script RouterOS existe');
s11_assert(strpos($script, 'output=user') !== false && strpos($script, 'as-value') !== false, 'script usa output=user as-value');
s11_assert(strpos($script, 'keep-result') === false, 'script não usa keep-result');
s11_assert(strpos($script, 'output=file') === false && strpos($script, 'output=none') === false, 'script não grava arquivo nem usa output=none');
s11_assert(strpos($script, 'mega-pending.json') === false, 'script não usa arquivo temporário');
s11_assert(strpos($script, ':error "no pending"') === false, 'script não trata "sem pendentes" como erro');
s11_assert(strpos($script, ':log debug "MegaSync: Nenhum') !== false, 'script loga "sem pendentes" em debug');
s11_assert(strpos($script, 'Confirmados ') !== false, 'script loga contagem de confirmados');
s11_assert(strpos($script, 'policy=read,write,test') !== false || strpos($script, 'Policy: read,write,test') !== false, 'script documenta policies read,write,test');
s11_assert(strpos($script, 'Dont Require Permissions: no') !== false, 'script documenta Dont Require Permissions: no');
s11_assert(strpos($script, 'SUBSTITUIR_PELO_TOKEN_DA_UNIDADE') !== false, 'script tem placeholder de token');
s11_assert(!preg_match('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $script), 'script não contém token real');

s11_assert(strpos($instr, 'flash/hotspot') !== false, 'instruções citam flash/hotspot');
s11_assert(strpos($instr, 'dst-host=api.megatecnologias.com') !== false, 'instruções citam Walled Garden dst-host');
s11_assert(strpos($instr, 'policy=read,write,test') !== false, 'instruções citam policy read,write,test');
s11_assert(strpos($instr, 'topics~"script"') !== false, 'instruções filtram log por script');
s11_assert(strpos($instr, 'system,info') !== false, 'instruções alertam para não colar system,info');

s11_assert(strpos($sprint7, 'keep-result=yes') === false, 'doc Sprint 7 sem keep-result=yes');
s11_assert(strpos($sprint7, ':error "no pending"') === false, 'doc Sprint 7 sem erro "no pending"');

foreach ([
    'flash/hotspot',
    'hotspot setup',
    '/ip dns print',
    'dst-host=api.megatecnologias.com',
    'Tenda N300',
    'CGNAT',
    'api/v1/health',
    'topics~"script"',
    'system,info',
] as $needle) {
    s11_assert(strpos($deployDoc, $needle) !== false, 'checklist deploy-mikrotik contém ' . $needle);
}

// 6. Portal: username novo e redirecionamento só após login
s11_assert(strpos($loginHtml, 'urlRedirecionamentoValida') !== false, 'login.html valida URL http/https');
s11_assert(strpos($loginHtml, 'fazerLoginMikroTik(st.username') !== false, 'login.html usa username retornado pela API');
s11_assert(strpos($loginHtml, 'data.username') !== false, 'login.html usa username do sync');
s11_assert(strpos($loginHtml, 'username: loginUsername') !== false, 'login.html salva username local');
s11_assert(strpos($loginHtml, 'redirect_url') !== false, 'login.html lê redirect_url');
s11_assert(strpos($loginHtml, 'fazerLoginMikroTik(cpfLimpo') === false, 'login.html não loga mais com CPF');
s11_assert(strpos($aloginHtml, 'username: username') !== false, 'alogin.html envia username para visit.php');
s11_assert(strpos($aloginHtml, "cpf: username") === false, 'alogin.html não trata username como CPF');

echo "Sprint 11 unit tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
