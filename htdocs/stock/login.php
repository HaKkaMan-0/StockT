<?php
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_auth.php';
require __DIR__ . '/api/_entry.php';

date_default_timezone_set(config('timezone'));
start_session();

if (current_user_id() !== null) {
    header('Location: dashboard.php');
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
            header('Location: dashboard.php');
            exit;
        }
        $error = '帳號或密碼錯誤';
    }
}
$csrf = csrf_token();
entry_head('登入｜StockT');
?>
<body class="entry auth">
<?php entry_header('login', false); ?>
<?php entry_ticker(false); ?>
<main><div class="a2 wrap">
  <div class="a2-l">
    <h1 class="a2-word">登入</h1>
    <p class="a2-sub">回到你的看盤畫面。全部為模擬交易，不會真的下單。</p>
    <form class="a2-form" method="post" action="login.php" autocomplete="on">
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
      <p class="alt">還沒有帳號？<a href="register.php">用邀請碼註冊</a></p>
    </form>
  </div>
  <?php entry_preview('2330', '台積電', '1,085.00　▲ 15.00　+1.40%', 'appL', [[0, '1,088', '95'], [0, '1,086', '148'], [1, '1,085', '206'], [1, '1,083', '77']]); ?>
</div></main>
<?php entry_footer(false); ?>
