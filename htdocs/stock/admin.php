<?php
// 管理頁（只有管理員）：產生、停用邀請碼，看使用者。管理員由 stock_data/seed.php 設定。
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_auth.php';
require __DIR__ . '/api/_admin.php';
require __DIR__ . '/api/_market.php';

date_default_timezone_set(config('timezone'));
$uid = current_user_id();
if ($uid === null) {
    header('Location: login.php');
    exit;
}
if (!is_admin($uid)) {
    http_response_code(403);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>沒有權限</title><p>這一頁只有管理員能看。<a href="index.php">回看盤</a></p>';
    exit;
}

$msg = '';
$error = '';
$newCodes = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf($_POST['csrf'] ?? null)) {
        $error = '頁面已過期，請重新送出';
    } else {
        try {
            switch ($_POST['action'] ?? '') {
                case 'invites':
                    $r = admin_create_invites($uid, (int)($_POST['count'] ?? 0), (int)($_POST['days'] ?? 0));
                    $newCodes = $r['codes'];
                    $msg = '已產生 ' . count($newCodes) . ' 組邀請碼，有效到 ' . substr($r['expires_at'], 0, 10) . '。';
                    break;
                case 'closed_today':
                    require_once __DIR__ . '/api/_engine.php';
                    if (($_POST['undo'] ?? '') === '1') {
                        db()->prepare("DELETE FROM app_state WHERE `key` = 'closed_today'")->execute();
                        market_holidays_reload();
                        $msg = '已取消「今天休市」。';
                    } else {
                        mark_closed_today('admin');
                        $msg = '已設定今天休市：今天不收單、不撮合，行情不再輪詢。';
                    }
                    break;
                case 'disable':
                    admin_disable_invite((string)($_POST['code'] ?? ''));
                    $msg = '已停用邀請碼 ' . strtoupper(trim((string)$_POST['code'])) . '。';
                    break;
                default:
                    throw new UserError('未知的操作');
            }
        } catch (UserError $e) {
            $error = $e->getMessage();
        }
    }
}

$st = db()->prepare('SELECT username FROM users WHERE id = ?');
$st->execute([$uid]);
$me = (string)$st->fetchColumn();
$invites = admin_invites();
$users = admin_users();
$csrf = csrf_token();
$open = count(array_filter($invites, fn($i) => $i['status'] === 'open'));
$ct = state_get('closed_today');
$ctv = $ct ? json_decode($ct['value'], true) : null;
$closedToday = is_array($ctv) && ($ctv['date'] ?? '') === local_dt()->format('Y-m-d');
$closedReason = ['admin' => '管理員設定', 'no_trade_data' => '富果沒有今天的成交資料', 'no_twse_data' => '證交所沒有今天的收盤資料'][$ctv['reason'] ?? ''] ?? '';
$statusText = ['open' => '未使用', 'used' => '已使用', 'expired' => '已過期', 'disabled' => '已停用'];
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>管理｜StockT</title>
<link rel="stylesheet" href="assets/css/style.css?v=20261212e">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body>
<header class="topbar">
  <div class="brand"><a href="index.php" class="plain">StockT</a> <span class="muted">管理</span></div>
  <form method="post" action="logout.php" class="user">
    <span><?= h($me) ?></span>
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <a class="btn small" href="settings.php">設定</a>
    <a class="btn small" href="index.php">回看盤</a>
    <button type="submit" class="btn small">登出</button>
  </form>
</header>

<main class="settings-page admin-page">
  <?php if ($msg !== ''): ?><div class="notice ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert"><?= h($error) ?></div><?php endif; ?>

  <?php if ($newCodes): ?>
  <section class="panel">
    <h2>新的邀請碼</h2>
    <p class="muted">每組只能用一次。可以直接給註冊連結，邀請碼會自動帶入。</p>
    <textarea class="codes" rows="<?= min(12, count($newCodes)) ?>" readonly><?= h(implode("\n", $newCodes)) ?></textarea>
  </section>
  <?php endif; ?>

  <section class="panel">
    <h2>今天休市</h2>
    <?php if ($closedToday): ?>
      <p>今天已設定為休市（<?= h($closedReason) ?>）：不收單、不撮合，儀表板與熱力圖顯示「休市」。</p>
      <form method="post" class="inline-form">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="closed_today">
        <input type="hidden" name="undo" value="1">
        <button class="btn" type="submit">取消今天休市</button>
      </form>
    <?php else: ?>
      <p class="muted">臨時休市（例如颱風）而系統沒偵測到時使用。國定假日會自動從證交所開休市表匯入。</p>
      <form method="post" class="inline-form" onsubmit="return confirm('設定今天休市？今天不收單、不撮合。')">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="closed_today">
        <button class="btn danger" type="submit">今天休市</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>產生邀請碼</h2>
    <form method="post" class="inline-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="invites">
      <label>組數 <input name="count" type="number" min="1" max="<?= ADMIN_INVITE_MAX ?>" value="10" required></label>
      <label>有效天數 <input name="days" type="number" min="1" max="<?= ADMIN_INVITE_DAYS_MAX ?>" value="30" required></label>
      <button class="btn primary" type="submit">產生</button>
    </form>
  </section>

  <section class="panel">
    <h2>邀請碼（未使用 <?= $open ?> 組）</h2>
    <?php if (!$invites): ?>
      <p class="muted">還沒有邀請碼。</p>
    <?php else: ?>
    <div class="table-scroll">
      <table class="t">
        <thead><tr><th>邀請碼</th><th>狀態</th><th>期限</th><th>產生者</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($invites as $i): ?>
          <tr>
            <td><code><?= h($i['code']) ?></code></td>
            <td><?= h($statusText[$i['status']]) ?><?= $i['status'] === 'used' ? '（' . h($i['used_by_name']) . '）' : '' ?></td>
            <td><?= h(substr($i['expires_at'], 0, 10)) ?></td>
            <td><?= h($i['created_by_name'] ?? '安裝程式') ?></td>
            <td>
              <?php if ($i['status'] === 'open'): ?>
              <form method="post" onsubmit="return confirm('停用 <?= h($i['code']) ?>？停用後不能用來註冊。')">
                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="disable">
                <input type="hidden" name="code" value="<?= h($i['code']) ?>">
                <button class="btn small danger" type="submit">停用</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>使用者（<?= count($users) ?> 人）</h2>
    <div class="table-scroll">
      <table class="t">
        <thead><tr><th>帳號</th><th>註冊時間</th><th>邀請人</th><th>富果金鑰</th><th class="num">現金</th><th class="num">委託數</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><?= h($u['username']) ?><?= (int)$u['is_admin'] ? ' <span class="badge">管理員</span>' : '' ?></td>
            <td><?= h(substr($u['created_at'], 0, 16)) ?></td>
            <td><?= h($u['invited_by_name'] ?? '—') ?></td>
            <td><?= (int)$u['has_key'] ? '有' : '<span class="muted">沒有（模擬行情）</span>' ?></td>
            <td class="num"><?= $u['cash'] === null ? '—' : number_format((int)$u['cash']) ?></td>
            <td class="num"><?= (int)$u['orders'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="muted tiny">不會顯示任何人的密碼或富果金鑰。忘記密碼：在伺服器上執行 <code>php stock_data/seed.php passwd 帳號</code> 產生新密碼。</p>
  </section>
</main>
</body>
</html>
