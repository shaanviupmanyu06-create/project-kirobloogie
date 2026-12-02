<?php
declare(strict_types=1);

$appEnvironment = getenv('APP_ENV') ?: 'development';
$databaseHost = getenv('DB_HOST') ?: '127.0.0.1';
$databaseName = getenv('DB_NAME') ?: 'blog';
$databaseUser = getenv('DB_USER') ?: 'root';
$databasePassword = getenv('DB_PASSWORD');
$databasePassword = $databasePassword === false ? '' : $databasePassword;

if ($appEnvironment === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
}

if ($appEnvironment === 'production' && ($databaseUser === 'root' || $databasePassword === '')) {
    error_log('Production database credentials must use a dedicated account and password.');
    http_response_code(500);
    exit('The site is not configured for production.');
}

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
header('X-Permitted-Cross-Domain-Policies: none');
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self'");
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($databaseHost, $databaseUser, $databasePassword, $databaseName);
$db->set_charset('utf8mb4');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
session_cache_limiter('');
session_start();

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrf_token(), $submittedToken)) {
        http_response_code(400);
        exit('The form expired or was invalid. Please go back and try again.');
    }
}

function require_auth(): void
{
    global $db;

    if (!isset($_SESSION['user_id'], $_SESSION['username'])) {
        header('Location: login.php');
        exit;
    }

    $statement = $db->prepare('SELECT role, must_change_password FROM `user` WHERE id = ?');
    $statement->bind_param('i', $_SESSION['user_id']);
    $statement->execute();
    $account = $statement->get_result()->fetch_assoc();

    if (!$account) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $_SESSION['role'] = (string) ($account['role'] ?? 'member');
    $_SESSION['must_change_password'] = (bool) $account['must_change_password'];
    if ($_SESSION['must_change_password'] && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'change_password.php') {
        header('Location: change_password.php');
        exit;
    }
}

function current_role(): string
{
    return (string) ($_SESSION['role'] ?? 'member');
}

function has_role(array $roles): bool
{
    return in_array(current_role(), $roles, true);
}

function require_role(array $roles): void
{
    require_auth();

    if (!has_role($roles)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}
