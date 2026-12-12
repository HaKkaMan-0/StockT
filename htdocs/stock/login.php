<?php
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_auth.php';

date_default_timezone_set(config('timezone'));
start_session();

if (current_user_id() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!check_csrf($_POST['csrf'] ?? null)) {
        $error = '頁面已過期，請重新送出';
    } else {
        $st = db()->prepare('SELECT id, username, password_hash FROM users WHERE username = ? COLLATE NOCASE');
        $st->execute([$username]);
        $user = $st->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            login_user((int)$user['id'], $user['username']);
            header('Location: index.php');
            exit;
        }
        $error = '帳號或密碼錯誤';
    }
}
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登入｜台股看盤與模擬下單</title>
<link rel="stylesheet" href="assets/css/style.css?v=20261212c">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body class="login-page">
<form class="login-card" method="post" action="login.php" autocomplete="on">
  <h1>台股看盤與模擬下單</h1>
  <p class="muted">全部為模擬交易，不會真的下單。</p>
  <?php if ($error !== ''): ?>
    <div class="alert"><?= h($error) ?></div>
  <?php endif; ?>
  <label>帳號
    <input name="username" value="<?= h($username) ?>" required autofocus autocomplete="username">
  </label>
  <label>密碼
    <input name="password" type="password" required autocomplete="current-password">
  </label>
  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
  <button type="submit" class="btn primary">登入</button>
  <p class="muted tiny center">有邀請碼？<a href="register.php">註冊帳號</a></p>
</form>
</body>
</html>
