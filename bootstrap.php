<?php
/**
 * bootstrap.php — loaded first by every entry point.
 *
 * Starts a hardened session before any output, and provides the database
 * connection, login guards, CSRF protection and HTML escaping that the
 * rest of the app relies on.
 */

declare(strict_types=1);

define('APP_BOOTSTRAPPED', true);

/* ------------------------------------------------------------------ */
/* Configuration                                                       */
/* ------------------------------------------------------------------ */

/**
 * A secret setting such as DB_PASS. A real environment variable wins; otherwise the value
 * comes from the git-ignored .env file next to this one. Returns null when neither has it.
 *
 * .env format: one KEY=value per line, # starts a comment line, and everything after the
 * first "=" is the value (so passwords may contain = or #). Quotes around a value are removed.
 */
function app_env(string $key): ?string
{
    static $file = null;
    if ($file === null) {
        $file = [];
        $path = __DIR__ . '/.env';
        $lines = is_readable($path) ? file($path, FILE_IGNORE_NEW_LINES) : false;
        if ($lines !== false) {
            if (isset($lines[0])) {
                $lines[0] = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0]); // BOM from Windows editors
            }
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$name, $value] = explode('=', $line, 2);
                $name = trim($name);
                if (strncmp($name, 'export ', 7) === 0) {
                    $name = trim(substr($name, 7));
                }
                $value = trim($value);
                $len = strlen($value);
                if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
                    $value = substr($value, 1, -1);
                }
                $file[$name] = $value;
            }
        }
    }

    $real = getenv($key);
    if ($real !== false && $real !== '') {
        return $real;
    }
    return $file[$key] ?? null;
}

/** Settings from config.php, plus the database credentials from .env (see .env.example). */
function app_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $file = __DIR__ . '/config.php';
    if (!is_file($file)) {
        app_fail(500, 'config.php is missing.');
    }
    $config = require $file;

    $config['db'] = [
        'host' => app_env('DB_HOST'),
        'port' => app_env('DB_PORT') ?? '3306',
        'name' => app_env('DB_NAME'),
        'user' => app_env('DB_USER'),
        'pass' => app_env('DB_PASS'),
    ];
    return $config;
}

function app_debug(): bool
{
    return !empty(app_config()['debug']);
}

/* ------------------------------------------------------------------ */
/* Output helpers                                                      */
/* ------------------------------------------------------------------ */

/** Escape a value for HTML text or a quoted attribute. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money($value): string
{
    return number_format((float) $value, 2, '.', ',');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/** Stop with a status code and a short, safe message. */
function app_fail(int $status, string $message): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<p>' . e($message) . '</p><p><a href="index.php">Back</a></p>';
    exit;
}

/* ------------------------------------------------------------------ */
/* Errors: log the details, never show SQL or stack traces to visitors */
/* ------------------------------------------------------------------ */

ini_set('display_errors', app_debug() ? '1' : '0');
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $ex): void {
    error_log('[personal_expense] ' . $ex);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo app_debug()
        ? '<pre>' . e((string) $ex) . '</pre>'
        : '<p>Something went wrong. Please try again.</p><p><a href="index.php">Back</a></p>';
});

/* ------------------------------------------------------------------ */
/* Security headers                                                    */
/* ------------------------------------------------------------------ */

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
// Pages show financial data: keep them out of shared and back/forward caches.
header('Cache-Control: no-store');

/* ------------------------------------------------------------------ */
/* Session                                                             */
/* ------------------------------------------------------------------ */

function app_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function app_start_session(): void
{
    $cfg  = app_config();
    $idle = (int) ($cfg['session_idle_timeout'] ?? 7200);

    // Scope the cookie to this app's folder so other apps on the domain never see it.
    $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';

    ini_set('session.use_strict_mode', '1');   // reject session IDs the server did not issue
    ini_set('session.use_only_cookies', '1');  // never accept the ID from the URL
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) max($idle, 1440));

    session_name('PEXSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $path,
        'secure'   => app_is_https(),
        'httponly' => true,   // JavaScript cannot read the cookie
        'samesite' => 'Lax',  // other sites cannot send it on POST requests
    ]);
    session_start();

    if (!isset($_SESSION['email'])) {
        return;
    }

    $now      = time();
    $absolute = (int) ($cfg['session_absolute_timeout'] ?? 43200);
    $idleFor  = $now - (int) ($_SESSION['last_activity'] ?? 0);
    $loggedIn = $now - (int) ($_SESSION['login_time'] ?? 0);

    if ($idleFor > $idle || $loggedIn > $absolute) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash_set('Your session expired. Please log in again.');
        return;
    }
    $_SESSION['last_activity'] = $now;
}

function flash_set(string $message): void
{
    $_SESSION['flash'] = $message;
}

function flash_take(): ?string
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_string($message) ? $message : null;
}

/* ------------------------------------------------------------------ */
/* Authentication                                                      */
/* ------------------------------------------------------------------ */

function current_user(): ?string
{
    $email = $_SESSION['email'] ?? null;
    return is_string($email) && $email !== '' ? $email : null;
}

/** For pages and form posts: send visitors who are not logged in to the login page. */
function require_login(): string
{
    $user = current_user();
    if ($user === null) {
        redirect('index.php');
    }
    return $user;
}

/** For background (AJAX) requests: answer 401 so the page can send the visitor to log in. */
function require_login_api(): string
{
    $user = current_user();
    if ($user === null) {
        app_fail(401, 'Not logged in.');
    }
    return $user;
}

/** Log the visitor in: new session ID (stops session fixation) and fresh session data. */
function login_user(string $email): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'email'         => $email,
        'login_time'    => time(),
        'last_activity' => time(),
    ];
}

function logout_user(): void
{
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
    session_destroy();
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        app_fail(405, 'Method not allowed.');
    }
}

/* ------------------------------------------------------------------ */
/* CSRF                                                                */
/* ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Reject a state-changing request unless it carries this session's token. */
function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $own  = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($own) || $own === '' || !hash_equals($own, $sent)) {
        app_fail(403, 'This form has expired. Go back, refresh the page and try again.');
    }
}

/* ------------------------------------------------------------------ */
/* Database                                                            */
/* ------------------------------------------------------------------ */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = app_config()['db'];
    foreach (['host' => 'DB_HOST', 'name' => 'DB_NAME', 'user' => 'DB_USER', 'pass' => 'DB_PASS'] as $key => $var) {
        $value = $c[$key];
        // DB_PASS may be blank (some local MySQL setups have no password); the others may not.
        if ($value === null || ($value === '' && $key !== 'pass') || strpos($value, 'REPLACE_') === 0) {
            app_fail(500, "$var is not set. Copy .env.example to .env and fill in your database details.");
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $c['host'],
        (int) ($c['port'] ?? 3306),
        $c['name']
    );

    try {
        $pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        // The message names the host and user but never the password; keep it in the log only.
        error_log('[personal_expense] Database connection failed: ' . $ex->getMessage());
        app_fail(503, 'Cannot reach the database right now. Please try again later.');
    }
    return $pdo;
}

/* ------------------------------------------------------------------ */
/* Input validation                                                    */
/* ------------------------------------------------------------------ */

/** A string of 1..$max characters, or null. */
function input_text($value, int $max): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = trim($value);
    return preg_match('/^.{1,' . $max . '}$/su', $value) === 1 ? $value : null;
}

/**
 * An amount for a DECIMAL(10,2) column, or null. Accepts "12.50" and, like the
 * amount box on the spend form, sums such as "10+20.5".
 */
function input_amount($value, bool $allowNegative = false): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = str_replace([' ', ','], '', $value);
    if ($allowNegative && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
        $amount = (float) $value;
    } elseif (preg_match('/^\d+(\.\d+)?(\+\d+(\.\d+)?)*$/', $value) === 1) {
        $amount = array_sum(array_map('floatval', explode('+', $value)));
    } else {
        return null;
    }
    if (abs($amount) > 99999999.99) {
        return null;
    }
    return number_format($amount, 2, '.', '');
}

function input_int($value, int $min, int $max): ?int
{
    if (is_int($value)) {
        $value = (string) $value;
    }
    if (!is_string($value) || preg_match('/^-?\d{1,10}$/', $value) !== 1) {
        return null;
    }
    $int = (int) $value;
    return ($int >= $min && $int <= $max) ? $int : null;
}

/** A Y-m-d date, or null. */
function input_date($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

/** A date and time from a datetime-local input, as Y-m-d H:i:s, or null. */
function input_datetime($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
        $d = DateTime::createFromFormat('!' . $format, $value);
        if ($d && $d->format($format) === $value) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/* ------------------------------------------------------------------ */

app_start_session();
