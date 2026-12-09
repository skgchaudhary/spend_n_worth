<?php
/**
 * App settings. Safe to commit: the database credentials are not here but in
 * backend/.env (git-ignored), which bootstrap.php reads. See .env.example.
 */
return [
    // Log out after this many seconds without activity (default 2 hours).
    'session_idle_timeout' => 7200,
    // Log out after this many seconds even if active (default 12 hours).
    'session_absolute_timeout' => 43200,

    // Login throttling: failed attempts allowed in the window before logins are refused.
    'login_window_seconds'           => 900,
    'login_max_attempts_per_ip'      => 10,
    'login_max_attempts_per_account' => 5,

    // Amounts (Spendings and Net Worth) stay shown for this many seconds after the password is entered (default 5 minutes).
    'unlock_seconds' => 300,

    // true adds the full error details to API error answers. Keep false on a live site.
    'debug' => false,
];
