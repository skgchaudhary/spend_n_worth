<?php
/**
 * index.php: the backend's only public file. Every API request comes here as
 *
 *     GET  index.php?route=<route>&<parameters>
 *     POST index.php?route=<route>   with a JSON body and the X-CSRF-Token header
 *
 * and is handed to one Controller method. The answer is always JSON: the method's data,
 * or {"error": "..."} with an HTTP error status. See docs/API.md for every endpoint.
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Controller.php';

// "METHOD route" => [Controller method, needs a login]
const ROUTES = [
    'GET session'          => ['session', false],
    'POST login'           => ['login', false],
    'POST logout'          => ['logout', true],
    'GET spend-types'      => ['spendTypes', true],
    'GET spends'           => ['listSpends', true],
    'POST spends'          => ['createSpend', true],
    'POST spends/discard'  => ['discardSpend', true],
    'GET totals/daily'     => ['dailyTotals', true],
    'GET totals/weekday'   => ['weekdayTotals', true],
    'GET networth'         => ['listNetWorth', true],
    'POST networth'        => ['saveNetWorth', true],
    'POST networth/delete' => ['deleteNetWorth', true],
    'POST networth/unlock' => ['unlockNetWorth', true],
    'POST networth/lock'   => ['lockNetWorth', true],
];

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$route  = is_string($_GET['route'] ?? null) ? $_GET['route'] : '';

if (!isset(ROUTES["$method $route"])) {
    $allowed = [];
    foreach (array_keys(ROUTES) as $key) {
        [$m, $r] = explode(' ', $key, 2);
        if ($r === $route) {
            $allowed[] = $m;
        }
    }
    if ($allowed) {
        header('Allow: ' . implode(', ', $allowed));
        api_error(405, 'Method not allowed.');
    }
    api_error(404, 'Unknown endpoint.');
}
[$action, $needsLogin] = ROUTES["$method $route"];

app_start_session();

// Not logged in comes first (401), so the frontend sends the visitor to the login page.
$user = $needsLogin ? require_login_api() : current_user();

$input = $_GET;
if ($method === 'POST') {
    csrf_verify();
    $input = request_json();
}

json_out(200, (new Controller($user))->$action($input));
