<?php
declare(strict_types=1);

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$legacy = [
    '/dashboard.php' => ['page' => 'dashboard'],
    '/login.php' => ['page' => 'login'],
    '/login.html' => ['page' => 'login'],
    '/time_off.php' => ['page' => 'leaves'],
    '/expenses.php' => ['page' => 'expenses'],
    '/expenses.html' => ['page' => 'expenses'],
    '/my expenses.html' => ['page' => 'expenses'],
    '/expenses_history.php' => ['page' => 'expenses'],
    '/new_expense.php' => ['page' => 'expenses', 'new' => 1],
    '/ajouter_unedepense.php' => ['page' => 'expenses', 'new' => 1],
    '/expense_details.php' => ['page' => 'expense', 'id' => filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null],
    '/admin.php' => ['page' => 'hr'],
    '/rh.php' => ['page' => 'hr'],
    '/admin_notifications.php' => ['page' => 'hr', 'status' => 'pending'],
];
if (isset($legacy[strtolower($path)]) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Location: /index.php?' . http_build_query($legacy[strtolower($path)]), true, 302);
    return true;
}
if ($path === '/' || $path === '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require __DIR__ . '/public/index.php';
    return true;
}
if (preg_match('~^/assets/[a-zA-Z0-9._-]+$~D', $path) && is_file(__DIR__ . '/public' . $path)) {
    return false;
}
http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Page introuvable.';
return true;
