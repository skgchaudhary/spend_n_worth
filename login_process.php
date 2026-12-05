<?php
/**
 * login_process.php — checks the login form and starts the session.
 *
 * Passwords are stored as password_hash() hashes. A user row that still holds
 * a plain-text password (the old scheme) is accepted once and immediately
 * re-saved as a hash, so existing logins keep working.
 */

require __DIR__ . '/bootstrap.php';

require_post();
csrf_verify();

const LOGIN_FAILED = 'Invalid email or password.';

$email    = trim((string) ($_POST['email'] ?? ''));
$password = $_POST['pwd'] ?? '';

if (current_user() !== null) {
    redirect('index.php');
}
if (!is_string($password) || $password === '' || strlen($password) > 1024
    || strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    flash_set(LOGIN_FAILED);
    redirect('index.php');
}

$pdo = db();
$ip  = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

login_attempts_table($pdo);
if (login_throttled($pdo, $ip, $email)) {
    $minutes = (int) ceil(((int) (app_config()['login_window_seconds'] ?? 900)) / 60);
    flash_set("Too many failed attempts. Try again in $minutes minutes.");
    redirect('index.php');
}

$stmt = $pdo->prepare('SELECT email, pwd FROM users WHERE email = :email LIMIT 1');
$stmt->execute([':email' => $email]);
$row = $stmt->fetch();

$ok = false;
if ($row) {
    $stored = (string) $row['pwd'];
    if (password_get_info($stored)['algoName'] !== 'unknown') {
        $ok = password_verify($password, $stored);
        if ($ok && password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            save_password_hash($pdo, $row['email'], $password);
        }
    } else {
        // Old plain-text password: compare in constant time, then replace it with a hash.
        $ok = hash_equals($stored, $password);
        if ($ok) {
            save_password_hash($pdo, $row['email'], $password);
        }
    }
} else {
    // Spend the same time as a real check, so response time doesn't reveal which emails exist.
    password_hash($password, PASSWORD_DEFAULT);
}

if (!$ok) {
    login_record_failure($pdo, $ip, $email);
    flash_set(LOGIN_FAILED);
    redirect('index.php');
}

login_clear_failures($pdo, $ip, $email);
login_user((string) $row['email']);
redirect('index.php');


/* ------------------------------------------------------------------ */

function save_password_hash(PDO $pdo, string $email, string $password): void
{
    $stmt = $pdo->prepare('UPDATE users SET pwd = :pwd WHERE email = :email');
    $stmt->execute([':pwd' => password_hash($password, PASSWORD_DEFAULT), ':email' => $email]);
}

/** Failed logins are kept in the database so clearing cookies doesn't reset the count. */
function login_attempts_table(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER UNSIGNED NOT NULL AUTO_INCREMENT,
            ip VARCHAR(45) NOT NULL,
            email VARCHAR(100) NOT NULL,
            attempted_at DATETIME NOT NULL,
            PRIMARY KEY(id),
            INDEX idx_ip_time (ip, attempted_at),
            INDEX idx_email_time (email, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
}

function login_throttled(PDO $pdo, string $ip, string $email): bool
{
    $cfg    = app_config();
    $window = (int) ($cfg['login_window_seconds'] ?? 900);

    $stmt = $pdo->prepare('
        SELECT
            COUNT(*) AS from_ip,
            COALESCE(SUM(email = :email), 0) AS for_account
                FROM login_attempts
                    WHERE ip = :ip AND attempted_at > NOW() - INTERVAL :window SECOND
    ');
    $stmt->bindValue(':email', $email);
    $stmt->bindValue(':ip', $ip);
    $stmt->bindValue(':window', $window, PDO::PARAM_INT);
    $stmt->execute();
    $counts = $stmt->fetch();

    return (int) $counts['from_ip'] >= (int) ($cfg['login_max_attempts_per_ip'] ?? 10)
        || (int) $counts['for_account'] >= (int) ($cfg['login_max_attempts_per_account'] ?? 5);
}

function login_record_failure(PDO $pdo, string $ip, string $email): void
{
    $stmt = $pdo->prepare('INSERT INTO login_attempts(ip, email, attempted_at) VALUES(:ip, :email, NOW())');
    $stmt->execute([':ip' => $ip, ':email' => $email]);
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

function login_clear_failures(PDO $pdo, string $ip, string $email): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip = :ip AND email = :email');
    $stmt->execute([':ip' => $ip, ':email' => $email]);
}
