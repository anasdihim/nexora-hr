<?php
declare(strict_types=1);

namespace Portal;

use PDO;

function boot(): void
{
    $root = dirname(__DIR__);
    $config = is_file($root . '/config.local.ini') ? parse_ini_file($root . '/config.local.ini', false, INI_SCANNER_RAW) : [];
    foreach (['ODOO_URL', 'ODOO_DB', 'NEXORA_TIMEZONE', 'NEXORA_STORAGE'] as $key) {
        if (getenv($key) === false && isset($config[$key])) {
            putenv($key . '=' . $config[$key]);
        }
    }
    date_default_timezone_set(getenv('NEXORA_TIMEZONE') ?: 'Africa/Casablanca');
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.save_path', privateStorage() . '/sessions');
    session_name('NEXORA_SESSION');
    session_set_cookie_params([
        'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/') . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    if (isset($_SESSION['auth']) && time() - (int) $_SESSION['auth']['last'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data:");
}

function privateStorage(): string
{
    $directory = getenv('NEXORA_STORAGE') ?: dirname(__DIR__) . '/var';
    foreach ([$directory, $directory . '/sessions'] as $path) {
        if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
            throw new \RuntimeException('Le dossier privé de Nexora HR est inaccessible.');
        }
    }
    return $directory;
}

function noticesSeen(Hr $hr, array $notices, bool $mark = false): array
{
    $db = new PDO('sqlite:' . privateStorage() . '/preferences.sqlite');
    $db->exec('PRAGMA busy_timeout = 4000');
    $db->exec('CREATE TABLE IF NOT EXISTS notice_seen (
        account TEXT NOT NULL, event TEXT NOT NULL, PRIMARY KEY (account, event)
    )');
    $account = hash('sha256', (getenv('ODOO_URL') ?: 'http://127.0.0.1:8069') . '|' . getenv('ODOO_DB') . '|' . $hr->uid . '|' . $hr->company);
    if ($mark) {
        $db->beginTransaction();
        $insert = $db->prepare('INSERT OR IGNORE INTO notice_seen (account, event) VALUES (?, ?)');
        foreach ($notices as $notice) {
            $insert->execute([$account, $notice['key']]);
        }
        $db->commit();
    }
    $lookup = $db->prepare('SELECT event FROM notice_seen WHERE account = ?');
    $lookup->execute([$account]);
    $seen = array_fill_keys($lookup->fetchAll(PDO::FETCH_COLUMN), true);
    foreach ($notices as &$notice) {
        $notice['unread'] = !isset($seen[$notice['key']]);
    }
    return $notices;
}
