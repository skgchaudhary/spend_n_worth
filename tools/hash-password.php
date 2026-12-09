<?php
/**
 * tools/hash-password.php: prints the hash of a password, for the users table. Run it on your
 * own computer (never uploaded):
 *
 *     php tools/hash-password.php
 *
 * Type the password twice; it doesn't show as you type. Then put the printed hash in the SQL
 * that adds the account or resets its password (docs/SETUP.md, "Managing accounts"). The app
 * accepts only hashes: a password stored as plain text can't log in.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Reads one line from the keyboard (or from a pipe), hiding it on a terminal that allows it. */
function read_password(string $prompt): string
{
    fwrite(STDERR, $prompt);
    $hide = DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN);
    if ($hide) {
        shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($hide) {
        shell_exec('stty echo');
        fwrite(STDERR, PHP_EOL);
    }
    return $line === false ? '' : rtrim($line, "\r\n");
}

if (DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN) && function_exists('pcntl_async_signals')) {
    // Turn the typing echo back on if Ctrl+C stops the script while it is hidden.
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, function () {
        shell_exec('stty echo');
        fwrite(STDERR, PHP_EOL);
        exit(130);
    });
}
if (DIRECTORY_SEPARATOR !== '/' && stream_isatty(STDIN)) {
    fwrite(STDERR, "Note: on Windows the password shows as you type.\n");
}

$password = read_password('Password: ');
if ($password === '') {
    fwrite(STDERR, "No password given. Nothing was printed.\n");
    exit(1);
}
if (strlen($password) > 1024) {
    fwrite(STDERR, "That is longer than the 1024 characters the login page accepts. Nothing was printed.\n");
    exit(1);
}
if (read_password('Same password again: ') !== $password) {
    fwrite(STDERR, "The two passwords differ. Nothing was printed.\n");
    exit(1);
}

echo password_hash($password, PASSWORD_DEFAULT), PHP_EOL;
