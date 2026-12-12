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
$code = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!check_csrf($_POST['csrf'] ?? null)) {
        $error = '頁面已過期，請重新送出';
    } elseif ($password !== (string)($_POST['password2'] ?? '')) {
        $error = '兩次輸入的密碼不一樣';
    } else {
        try {
            $uid = register_user($code, $username, $password);
            login_user($uid, $username);
            header('Location: settings.php?welcome=1');
            exit;
        } catch (UserError $e) {
            $error = $e->getMessage();
        }
    }
}
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>註冊｜台股看盤與模擬下單</title>
<link rel="stylesheet" href="assets/css/style.css?v=20261212c">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body class="login-page">
<form class="login-card" method="post" action="register.php" autocomplete="on">
  <h1>註冊帳號</h1>
  <p class="muted">需要朋友給的邀請碼。全部為模擬交易。</p>
  <?php if ($error !== ''): ?>
    <div class="alert"><?= h($error) ?></div>
  <?php endif; ?>
  <label>邀請碼
    <input name="code" value="<?= h($code) ?>" required maxlength="20" autocomplete="off">
  </label>
  <label>帳號（英文、數字、底線，3–20 字）
    <input name="username" value="<?= h($username) ?>" required pattern="[A-Za-z0-9_]{3,20}" autocomplete="username">
  </label>
  <label>密碼（至少 8 個字元）
    <input name="password" type="password" required minlength="8" autocomplete="new-password">
  </label>
  <label>再輸入一次密碼
    <input name="password2" type="password" required minlength="8" autocomplete="new-password">
  </label>
  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
  <button type="submit" class="btn primary">註冊並登入</button>
  <p class="muted tiny center">已經有帳號？<a href="login.php">登入</a></p>
</form>
</body>
</html>
