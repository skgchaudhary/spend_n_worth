<?php
/**
 * bootstrap.php: shared by the API (index.php and Controller.php).
 *
 * Reads the settings, sends every answer as JSON, starts a hardened session, and provides
 * the database connection, login checks, CSRF protection and input validation.
 */

declare(strict_types=1);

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
        api_error(500, 'config.php is missing.');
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
/* JSON responses                                                      */
/* ------------------------------------------------------------------ */

/** Send $data as the JSON answer and stop. */
function json_out(int $status, array $data): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    // HEX flags: even if a browser ignored the content type, no tag or quote could break out.
    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Stop with a status code and a short, safe message for the visitor: {"error": "..."}. */
function api_error(int $status, string $message, array $extra = []): void
{
    json_out($status, ['error' => $message] + $extra);
}

/* ------------------------------------------------------------------ */
/* Errors: log the details, never show SQL or stack traces to visitors */
/* ------------------------------------------------------------------ */

ini_set('display_errors', '0');   // a PHP warning in the output would break the JSON
ini_set('log_errors', '1');

set_exception_handler(function (Throwable $ex): void {
    error_log('[spend_n_worth] ' . $ex);
    $extra = app_debug() ? ['detail' => (string) $ex] : [];
    api_error(500, 'Something went wrong. Please try again.', $extra);
});

/* ------------------------------------------------------------------ */
/* Security headers                                                    */
/* ------------------------------------------------------------------ */

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
// API answers are data, never a page: nothing in them may run or be framed.
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
// Answers hold financial data: keep them out of shared and browser caches.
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

/** The session cookie's path: the backend folder, e.g. /backend/, so no other page on the site gets it. */
function app_cookie_path(): string
{
    return rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
}

function app_start_session(): void
{
    $cfg  = app_config();
    $idle = (int) ($cfg['session_idle_timeout'] ?? 7200);

    ini_set('session.use_strict_mode', '1');   // reject session IDs the server did not issue
    ini_set('session.use_only_cookies', '1');  // never accept the ID from the URL
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) max($idle, 1440));

    session_name('PEXSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_cookie_path(),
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

/** A one-time message for the login page, such as "Your session expired". */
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

/** Answer 401 unless someone is logged in; the frontend then shows the login page. */
function require_login_api(): string
{
    $user = current_user();
    if ($user === null) {
        api_error(401, 'Not logged in.', ['message' => flash_take()]);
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
    $paths = array_unique([$params['path'], '/']); // '/' also clears a cookie from before the frontend/backend split
    foreach ($paths as $path) {
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $path,
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

/* ------------------------------------------------------------------ */
/* Requests and CSRF                                                   */
/* ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Reject a change unless it carries this session's token in the X-CSRF-Token header. */
function csrf_verify(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $own  = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($own) || $own === '' || !hash_equals($own, $sent)) {
        api_error(403, 'This page has expired. Refresh the page and try again.');
    }
}

/** The JSON body of a POST, as an array. Anything other than a JSON object is refused. */
function request_json(): array
{
    $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    if (strpos($type, 'application/json') !== 0) {
        api_error(415, 'Send the request body as JSON.');
    }
    $data = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
    if (!is_array($data)) {
        api_error(400, 'The request body is not valid JSON.');
    }
    return $data;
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
            api_error(500, "$var is not set. Copy backend/.env.example to backend/.env and fill in your database details.");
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
        error_log('[spend_n_worth] Database connection failed: ' . $ex->getMessage());
        api_error(503, 'Cannot reach the database right now. Please try again later.');
    }
    return $pdo;
}

/* ------------------------------------------------------------------ */
/* Input validation                                                    */
/* ------------------------------------------------------------------ */

/** JSON numbers arrive as int or float; treat them like the same text typed in a form. */
function input_string($value): ?string
{
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    return is_string($value) ? $value : null;
}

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
    $value = input_string($value);
    if ($value === null) {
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
    $value = is_float($value) ? null : input_string($value);
    if ($value === null || preg_match('/^-?\d{1,10}$/', $value) !== 1) {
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

/** Round money for the answer, so the frontend never shows float noise such as 0.30000000000000004. */
function money_value($value): float
{
    return round((float) $value, 2);
}
