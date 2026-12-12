<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
$applicationLock=fopen(dirname(__DIR__).'/var/application.lock','c');
if (!$applicationLock || !flock($applicationLock,LOCK_SH|LOCK_NB)) {
    if (PHP_SAPI!=='cli') {http_response_code(503);header('Retry-After: 30');}
    exit('WebPulse is updating. Please try again shortly.');
}
$defaults = require dirname(__DIR__) . '/config.example.php';
$local = dirname(__DIR__) . '/config.local.php';
$config = array_replace($defaults, is_file($local) ? require $local : []);
function cfg(string $key): mixed { global $config; return $config[$key] ?? null; }
require_once __DIR__.'/I18n.php';
function db(): PDO {
    static $db;
    if (!$db) {
        if (!is_file(cfg('database'))) throw new RuntimeException('Run the CLI installer first.');
        $db = new PDO('sqlite:' . cfg('database'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
        if (!in_array((int)$db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn(),[1,2],true)) throw new RuntimeException('Unsupported schema. Run the documented migration.');
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='monitor_access_grants'")->fetchColumn()) {
            $db->exec('BEGIN IMMEDIATE');
            try {
                $db->exec(file_get_contents(dirname(__DIR__).'/database/access.sql'));
                $db->exec('COMMIT');
            } catch (Throwable $e) {
                $db->exec('ROLLBACK');
                throw $e;
            }
        }
    }
    return $db;
}
function query(string $sql, array $params = []): PDOStatement { $q = db()->prepare($sql); $q->execute($params); return $q; }
function transaction(callable $fn): mixed {
    db()->exec('BEGIN IMMEDIATE');
    try { $result = $fn(); db()->exec('COMMIT'); return $result; }
    catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}
function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function secret(string $value): string {
    $key = base64_decode((string)cfg('encryption_key'), true);
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException('Configure encryption_key.');
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $key));
}
function unsecret(string $value): string {
    $key = base64_decode((string)cfg('encryption_key'), true); $raw = base64_decode($value, true);
    if ($key === false || strlen($key) !== 32 || $raw === false || strlen($raw) < 40) throw new RuntimeException('Invalid encrypted secret.');
    $plain = sodium_crypto_secretbox_open(substr($raw,24), substr($raw,0,24), $key);
    if ($plain === false) throw new RuntimeException('Secret authentication failed.');
    return $plain;
}
function setting(int $org, string $key, string $default = ''): string { $v = query('SELECT value FROM settings WHERE organization_id=? AND key=?',[$org,$key])->fetchColumn(); return $v === false ? $default : $v; }
function setSetting(int $org, string $key, string $value): void { query('INSERT INTO settings VALUES (?,?,?) ON CONFLICT(organization_id,key) DO UPDATE SET value=excluded.value',[$org,$key,$value]); }
function audit(int $org, int $user, string $action): void { query('INSERT INTO audit_log(organization_id,user_id,action,created_at) VALUES(?,?,?,?)',[$org,$user,$action,time()]); }
require_once __DIR__.'/Updater.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/MonitorAccess.php';
require_once __DIR__ . '/Network.php';
require_once __DIR__ . '/Notifier.php';
require_once __DIR__ . '/Monitor.php';
