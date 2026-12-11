<?php
// 設定頁：富果金鑰、邀請碼（第 2 步）；追蹤板塊、重設資金（第 6 步）
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_auth.php';

date_default_timezone_set(config('timezone'));
$uid = current_user_id();
if ($uid === null) {
    header('Location: login.php');
    exit;
}

$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf($_POST['csrf'] ?? null)) {
        $error = '頁面已過期，請重新送出';
    } else {
        try {
            switch ($_POST['action'] ?? '') {
                case 'save_key':
                    $key = trim((string)($_POST['fugle_key'] ?? ''));
                    if (!preg_match('/^[A-Za-z0-9+\/=_\-.]{16,200}$/', $key)) {
                        throw new UserError('富果金鑰格式不對（請從富果開發者頁面整串複製）');
                    }
                    db()->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = ?')->execute([encrypt_secret($key), $uid]);
                    db()->prepare('DELETE FROM app_state WHERE key = ?')->execute(["keyerr:$uid"]);
                    $msg = '已儲存富果金鑰。worker 下一輪起改用真實行情。';
                    break;
                case 'delete_key':
                    db()->prepare('UPDATE users SET fugle_key_enc = NULL WHERE id = ?')->execute([$uid]);
                    $msg = '已刪除富果金鑰' . (config('allow_mock') ? '，改用模擬行情。' : '。');
                    break;
                case 'invite':
                    $inv = create_invite($uid);
                    $msg = "新的邀請碼：{$inv['code']}（到 {$inv['expires_at']} 前有效）";
                    break;
                default:
                    throw new UserError('未知的操作');
            }
        } catch (UserError $e) {
            $error = $e->getMessage();
        }
    }
}

$st = db()->prepare('SELECT username, fugle_key_enc FROM users WHERE id = ?');
$st->execute([$uid]);
$user = $st->fetch();
$plainKey = decrypt_secret($user['fugle_key_enc']);
$keyHint = $plainKey === null ? null : '••••' . substr($plainKey, -4);
$invites = list_invites($uid);
$st = db()->prepare('SELECT value, updated_at FROM app_state WHERE key = ?');
$st->execute(["keyerr:$uid"]);
$keyErr = $st->fetch();
$st = db()->prepare("SELECT updated_at FROM app_state WHERE key = 'worker_heartbeat'");
$st->execute();
$workerAlive = (int)$st->fetchColumn() >= time() - 15;
$csrf = csrf_token();
$now = now_local();
$registerUrl = 'register.php?code=';
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>設定｜台股看盤與模擬下單</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
  <div class="brand"><a href="index.php" class="plain">StockT</a> <span class="muted">設定</span></div>
  <form method="post" action="logout.php" class="user">
    <span><?= h($user['username']) ?></span>
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <a class="btn small" href="index.php">回看盤</a>
    <button type="submit" class="btn small">登出</button>
  </form>
</header>

<main class="settings-page">
  <?php if (!empty($_GET['welcome'])): ?>
    <div class="notice">註冊完成！先填富果金鑰就能看真實行情<?= config('allow_mock') ? '；不填也可以用模擬行情試用' : '' ?>。</div>
  <?php endif; ?>
  <?php if ($msg !== ''): ?><div class="notice ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert"><?= h($error) ?></div><?php endif; ?>

  <section class="panel">
    <h2>富果行情金鑰</h2>
    <p class="muted">
      每個人用自己的金鑰，行情只給自己看（富果規範：一人一帳號，不能把行情提供給別人）。
      金鑰加密後存在伺服器，不會送到瀏覽器。到
      <a href="https://developer.fugle.tw/" target="_blank" rel="noopener">富果開發者平台</a> 申請「行情 API」免費方案。
    </p>
    <?php if ($keyHint !== null && $keyErr): ?>
      <div class="alert"><?= h($keyErr['value']) ?>（<?= h(date('m-d H:i', (int)$keyErr['updated_at'])) ?>）。請確認金鑰後重新儲存。</div>
    <?php endif; ?>
    <?php if (!$workerAlive): ?>
      <div class="alert">行情程式 worker.php 沒有在跑，看盤頁不會更新。請在命令列執行 <code>C:\xampp\php\php.exe C:\xampp\stock_data\worker.php</code>。</div>
    <?php endif; ?>
    <p>目前：<?= $keyHint === null ? '<b>未設定</b>' . (config('allow_mock') ? '（使用模擬行情）' : '') : '已設定 <code>' . h($keyHint) . '</code>' ?></p>
    <form method="post" class="inline-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="save_key">
      <input name="fugle_key" type="password" placeholder="貼上富果 API 金鑰" autocomplete="off" required>
      <button class="btn primary" type="submit"><?= $keyHint === null ? '儲存' : '更換' ?></button>
    </form>
    <?php if ($keyHint !== null): ?>
      <form method="post" class="inline-form" onsubmit="return confirm('刪除富果金鑰？')">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="delete_key">
        <button class="btn danger small" type="submit">刪除金鑰</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>邀請朋友</h2>
    <p class="muted">邀請碼 <?= (int)config('invite_days') ?> 天內有效，只能用一次。朋友要用他自己的富果金鑰。</p>
    <form method="post" class="inline-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="invite">
      <button class="btn" type="submit">產生邀請碼</button>
    </form>
    <?php if ($invites): ?>
      <table class="grid-table plain">
        <thead><tr><th>邀請碼</th><th>狀態</th><th>期限</th></tr></thead>
        <tbody>
        <?php foreach ($invites as $i): ?>
          <tr>
            <td><code><?= h($i['code']) ?></code></td>
            <td><?php
              if ($i['used_at']) echo '已被 ' . h($i['used_by_name']) . ' 使用';
              elseif ($i['expires_at'] <= $now) echo '<span class="muted">已過期</span>';
              else echo '未使用';
            ?></td>
            <td><?= h($i['expires_at']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</main>
</body>
</html>
