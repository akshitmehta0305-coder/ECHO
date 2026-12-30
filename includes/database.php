<?php
// Central PDO connection. Change these values for your local XAMPP setup.
$dbHost = '127.0.0.1'; $dbName = 'echo_db'; $dbUser = 'root'; $dbPass = '';
try {
    $pdo = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    error_log('ECHO DB error: '.$e->getMessage());
    http_response_code(503);
    exit('ECHO is temporarily unable to connect to the database. Please check XAMPP/MySQL and try again.');
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function verify_csrf(?string $token): bool {
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
function auth_rate_limit_allow(PDO $pdo, string $scope, string $identity, int $limit, int $windowSeconds): bool {
    static $tableReady = false;
    if (!$tableReady) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS auth_rate_limits (
            bucket CHAR(64) NOT NULL PRIMARY KEY,
            window_started INT UNSIGNED NOT NULL,
            attempts INT UNSIGNED NOT NULL,
            INDEX idx_auth_rate_window (window_started)
        ) ENGINE=InnoDB');
        $tableReady = true;
    }

    $now = time();
    $purge = $pdo->prepare('DELETE FROM auth_rate_limits WHERE window_started < ?');
    $purge->execute([$now - 172800]);
    $bucket = hash('sha256', $scope . "\0" . mb_strtolower(trim($identity), 'UTF-8'));
    $s = $pdo->prepare('INSERT INTO auth_rate_limits (bucket, window_started, attempts)
        VALUES (?, ?, 1)
        ON DUPLICATE KEY UPDATE
            attempts = IF(window_started <= ?, 1, attempts + 1),
            window_started = IF(window_started <= ?, VALUES(window_started), window_started)');
    $cutoff = $now - $windowSeconds;
    $s->execute([$bucket, $now, $cutoff, $cutoff]);

    $s = $pdo->prepare('SELECT attempts FROM auth_rate_limits WHERE bucket = ?');
    $s->execute([$bucket]);
    return (int)$s->fetchColumn() <= $limit;
}
function ensure_active_sessions_table(PDO $pdo): void {
    static $tableReady = false;
    if ($tableReady) return;
    $pdo->exec('CREATE TABLE IF NOT EXISTS active_sessions (
        user_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, token_hash),
        INDEX idx_active_sessions_created (created_at),
        CONSTRAINT fk_active_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    $tableReady = true;
}
function activate_user_session(PDO $pdo, int $userId): void {
    ensure_active_sessions_table($pdo);
    $pdo->exec('DELETE FROM active_sessions WHERE created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)');
    $token = bin2hex(random_bytes(32));
    $s = $pdo->prepare('INSERT INTO active_sessions (user_id, token_hash) VALUES (?, ?)');
    $s->execute([$userId, hash('sha256', $token)]);
    $_SESSION['auth_session_token'] = $token;
}
function revoke_user_sessions(PDO $pdo, int $userId): void {
    ensure_active_sessions_table($pdo);
    $s = $pdo->prepare('DELETE FROM active_sessions WHERE user_id = ?');
    $s->execute([$userId]);
}
function revoke_current_session(PDO $pdo): void {
    $userId = current_user_id();
    $token = $_SESSION['auth_session_token'] ?? '';
    if ($userId > 0 && is_string($token) && $token !== '') {
        ensure_active_sessions_table($pdo);
        $s = $pdo->prepare('DELETE FROM active_sessions WHERE user_id = ? AND token_hash = ?');
        $s->execute([$userId, hash('sha256', $token)]);
    }
}
function require_login(): void {
    global $pdo;
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $token = $_SESSION['auth_session_token'] ?? '';
    if ($userId > 0 && is_string($token) && $token !== '') {
        ensure_active_sessions_table($pdo);
        $s = $pdo->prepare('SELECT 1 FROM active_sessions s INNER JOIN users u ON u.id = s.user_id WHERE s.user_id = ? AND s.token_hash = ? AND u.deleted_at IS NULL LIMIT 1');
        $s->execute([$userId, hash('sha256', $token)]);
        if ($s->fetchColumn()) return;
    }
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['auth_session_token']);
    header('Location: login.php');
    exit;
}
function current_user_id(): int { return (int)($_SESSION['user_id'] ?? 0); }
function log_activity(PDO $pdo, string $action, ?int $documentId = null): void {
    if (!current_user_id()) return;
    $s=$pdo->prepare('INSERT INTO activity_logs(user_id,action,document_id) VALUES(?,?,?)');
    $s->execute([current_user_id(), $action, $documentId]);
}
function format_bytes(int $bytes): string {
    if ($bytes < 1024) return $bytes.' B';
    if ($bytes < 1048576) return round($bytes/1024,1).' KB';
    if ($bytes < 1073741824) return round($bytes/1048576,1).' MB';
    return round($bytes/1073741824,1).' GB';
}
function safe_redirect(string $path): void { header('Location: '.$path); exit; }

function generate_otp(): string {
    return (string)random_int(100000, 999999);
}
function otp_matches(?string $stored, string $provided): bool {
    if (!is_string($stored) || $stored === '') return false;
    if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2')) return password_verify($provided, $stored);
    return hash_equals($stored, $provided);
}
