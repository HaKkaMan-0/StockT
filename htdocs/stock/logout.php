<?php
// 登出只接受帶 CSRF token 的 POST，避免別的網站用連結把人登出。
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';

start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_csrf($_POST['csrf'] ?? null)) {
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}
header('Location: login.php');
