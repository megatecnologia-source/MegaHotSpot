<?php
/**
 * config/env.php
 * Carrega variáveis de ambiente a partir de um arquivo fora do public_html,
 * para hospedagem compartilhada (Hostinger) onde não há painel de env vars.
 *
 * Ordem de precedência:
 *   1. Variável já presente no ambiente (hPanel / SetEnv / shell) — nunca é sobrescrita.
 *   2. Arquivo apontado por MEGAHOTSPOT_ENV_FILE.
 *   3. Arquivo um nível acima da raiz do site (<home>/.megahotspot.env ou
 *      <pasta do domínio>/.megahotspot.env).
 *
 * Segurança: este arquivo não contém segredos, nunca imprime valores e falha em
 * silêncio (config/db.php e config/crypto.php continuam falhando fechado).
 */

if (!defined('MEGAHOTSPOT_ENV_LOADED')) {
    define('MEGAHOTSPOT_ENV_LOADED', true);

    /**
     * Candidatos de caminho do arquivo de ambiente, em ordem de prioridade.
     * Em produção (Hostinger): /home/u<id>/.megahotspot.env (fora do public_html).
     *
     * @return string[]
     */
    function megahotspot_env_candidates(): array
    {
        $candidates = [];

        $custom = trim((string) getenv('MEGAHOTSPOT_ENV_FILE'));
        if ($custom !== '') {
            $candidates[] = $custom;
        }

        // Um nível acima da raiz do site (public_html/)
        $candidates[] = dirname(__DIR__, 2) . '/.megahotspot.env';

        // Home do usuário da conta (layout Hostinger/domains)
        $home = trim((string) getenv('HOME'));
        if ($home !== '') {
            $candidates[] = rtrim($home, '/\\') . '/.megahotspot.env';
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Caminho do arquivo de ambiente: primeiro candidato existente ou o padrão.
     * Também define a pasta base de estado/lock/log/backups do deploy automático.
     */
    function megahotspot_env_path(): string
    {
        $candidates = megahotspot_env_candidates();
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return $candidates[0];
    }

    /**
     * Lê KEY=VALUE, ignora comentários/linhas vazias, respeita aspas simples/duplas
     * e só define variáveis que ainda não existem no ambiente.
     */
    function load_env_file(?string $path = null): void
    {
        if ($path === null) {
            foreach (megahotspot_env_candidates() as $candidate) {
                if (is_file($candidate) && is_readable($candidate)) {
                    load_env_file($candidate);
                    return;
                }
            }
            return;
        }

        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            $value = trim($value);
            $len   = strlen($value);
            if ($len >= 2) {
                $first = $value[0];
                $last  = $value[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            if (getenv($key) !== false) {
                continue; // ambiente real tem prioridade
            }

            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }

    // Executa automaticamente ao incluir este arquivo.
    load_env_file();
}
