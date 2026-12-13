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
entry_head('註冊｜StockT');
?>
<body class="entry auth">
<?php entry_header('register', false); ?>
<?php entry_ticker(false); ?>
<main><div class="a2 wrap">
  <div class="a2-l">
    <h1 class="a2-word">註冊</h1>
    <p class="a2-sub">用朋友給的邀請碼開帳號，起始模擬資金 100 萬。</p>
    <form class="a2-form" method="post" action="register.php" autocomplete="on">
      <?php if ($error !== ''): ?>
        <div class="alert"><?= h($error) ?></div>
      <?php endif; ?>
      <label>邀請碼
        <input name="code" id="inviteCode" value="<?= h($code) ?>" required maxlength="20" autocomplete="off" autocapitalize="characters"<?= $code === '' ? ' autofocus' : '' ?>>
      </label>
      <label>帳號（英文、數字、底線，3–20 字）
        <input name="username" value="<?= h($username) ?>" required pattern="[A-Za-z0-9_]{3,20}" autocomplete="username"<?= $code !== '' ? ' autofocus' : '' ?>>
      </label>
      <label>密碼（至少 8 個字元）
        <input name="password" type="password" required minlength="8" autocomplete="new-password">
      </label>
      <label>再輸入一次密碼
        <input name="password2" type="password" required minlength="8" autocomplete="new-password">
      </label>
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button type="submit" class="btn primary">註冊並登入</button>
      <p class="alt">已經有帳號？<a href="login.php">登入</a></p>
    </form>
  </div>
  <?php entry_preview('0050', '元大台灣50', '196.35　▲ 1.20　+0.62%', 'appR', [[0, '196.45', '320'], [0, '196.40', '185'], [1, '196.35', '412'], [1, '196.30', '260']]); ?>
</div></main>
<?php entry_footer(false); ?>
