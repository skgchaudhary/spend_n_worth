<?php
    require __DIR__ . '/bootstrap.php';

    // Logging out is a POST with the CSRF token, so another site can't log you out.
    if (current_user() !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        csrf_verify();
        logout_user();
    }
    redirect('index.php');
