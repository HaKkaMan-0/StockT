<?php
// 設定頁：富果金鑰、邀請碼、追蹤板塊（最多 SECTOR_MAX = 7 個）、重設模擬資金、變更密碼
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_auth.php';
require __DIR__ . '/api/_trade.php';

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
                    db()->prepare('DELETE FROM app_state WHERE `key` = ?')->execute(["keyerr:$uid"]);
                    $msg = '已儲存富果金鑰。worker 下一輪起改用真實行情。';
                    break;
                case 'delete_key':
                    db()->prepare('UPDATE users SET fugle_key_enc = NULL WHERE id = ?')->execute([$uid]);
                    $msg = '已刪除富果金鑰' . (config('allow_mock') ? '，改用模擬行情。' : '。');
                    break;
                case 'sectors':
                    $codes = array_values(array_unique(array_filter(array_map('strval', (array)($_POST['sector'] ?? [])))));
                    if (count($codes) > SECTOR_MAX) {
                        throw new UserError('最多追蹤 ' . SECTOR_MAX . ' 個板塊');
                    }
                    $valid = db()->query('SELECT code FROM sectors')->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($codes as $c) {
                        if (!in_array($c, $valid, true)) {
                            throw new UserError('未知的產業代碼');
                        }
                    }
                    tx(function (PDO $pdo) use ($uid, $codes) {
                        $pdo->prepare('DELETE FROM user_sectors WHERE user_id = ?')->execute([$uid]);
                        $ins = $pdo->prepare('INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (?, ?, ?)');
                        foreach ($codes as $i => $c) {
                            $ins->execute([$uid, $c, $i]);
                        }
                    });
                    $msg = '已儲存追蹤板塊。';
                    break;
                case 'reset_account':
                    if (($_POST['confirm'] ?? '') !== '重設') {
                        throw new UserError('請在確認欄輸入「重設」');
                    }
                    reset_account($uid);
                    $msg = '模擬帳戶已重設：委託、成交、持倉清空，現金回到 ' . number_format((int)config('initial_cash')) . ' 元。';
                    break;
                case 'password':
                    if ((string)($_POST['new_password'] ?? '') !== (string)($_POST['new_password2'] ?? '')) {
                        throw new UserError('兩次輸入的新密碼不一樣');
                    }
                    change_password($uid, (string)($_POST['current_password'] ?? ''), (string)($_POST['new_password'] ?? ''));
                    $msg = '密碼已更新。';
                    break;
                case 'invite':
                    $inv = create_invite($uid);
                    $msg = "新的邀請碼：{$inv['code']}（有效到 " . substr($inv['expires_at'], 0, 10) . '）';
                    break;
                default:
                    throw new UserError('未知的操作');
            }
        } catch (UserError $e) {
            $error = $e->getMessage();
        }
    }
}

$st = db()->prepare('SELECT username, fugle_key_enc, is_admin FROM users WHERE id = ?');
$st->execute([$uid]);
$user = $st->fetch();
$plainKey = decrypt_secret($user['fugle_key_enc']);
$keyHint = $plainKey === null ? null : '••••' . substr($plainKey, -4);
$invites = list_invites($uid);
$st = db()->prepare('SELECT value, updated_at FROM app_state WHERE `key` = ?');
$st->execute(["keyerr:$uid"]);
$keyErr = $st->fetch();
require_once __DIR__ . '/api/_engine.php';
engine_inline_tick($uid); // 沒有常駐 worker 時順便更新
$workerAlive = worker_alive();
$sectors = db()->query('SELECT code, name FROM sectors ORDER BY code')->fetchAll();
$st = db()->prepare('SELECT industry_code FROM user_sectors WHERE user_id = ? ORDER BY sort');
$st->execute([$uid]);
$mySectors = $st->fetchAll(PDO::FETCH_COLUMN);
$acct = account_row($uid);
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
<link rel="stylesheet" href="assets/css/style.css?v=20261212c">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body>
<header class="topbar">
  <div class="brand"><a href="index.php" class="plain">StockT</a> <span class="muted">設定</span></div>
  <form method="post" action="logout.php" class="user">
    <span><?= h($user['username']) ?></span>
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <?php if ((int)$user['is_admin']): ?><a class="btn small" href="admin.php">管理</a><?php endif; ?>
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

  <section class="panel" id="appearance">
    <h2>外觀</h2>
    <div class="muted tiny">選了馬上套用，存在這台裝置的瀏覽器。紅漲綠跌在每套都一樣。</div>
    <label>明暗</label>
    <div class="seg" role="radiogroup" aria-label="明暗">
      <button type="button" data-theme-pick="dark">深色</button><button type="button" data-theme-pick="light">淺色</button>
    </div>
    <label>配色方案</label>
    <div class="scheme-pick" id="scheme-pick" role="radiogroup" aria-label="配色方案"></div>
  </section>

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
    <h2>追蹤板塊</h2>
    <p class="muted">最多 <?= SECTOR_MAX ?> 個產業。每個板塊盤中輪流更新前一交易日成交值最高的 10 檔代表股；追蹤超過 5 個板塊時，每板塊減為 8／7 檔，總數維持 50 檔內，更新速度不變。儀表板與熱力圖會用這裡的板塊。</p>
    <form method="post" class="sector-form" id="sectors">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="sectors">
      <?php for ($i = 0; $i < SECTOR_MAX; $i++): ?>
        <label>第 <?= $i + 1 ?> 個
          <select name="sector[]">
            <option value="">不追蹤</option>
            <?php foreach ($sectors as $s): ?>
              <option value="<?= h($s['code']) ?>" <?= ($mySectors[$i] ?? null) === $s['code'] ? 'selected' : '' ?>><?= h($s['code'] . ' ' . $s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endfor; ?>
      <button class="btn primary" type="submit">儲存板塊</button>
    </form>
  </section>

  <section class="panel">
    <h2>模擬資金</h2>
    <p>初始資金 <b><?= number_format((int)$acct['initial_cash']) ?></b> 元，目前現金 <b><?= number_format((int)$acct['cash']) ?></b> 元<?= $acct['reset_at'] ? '，上次重設 ' . h($acct['reset_at']) : '' ?>。</p>
    <form method="post" class="inline-form" onsubmit="return confirm('確定重設？所有委託、成交、持倉都會清空。')">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="reset_account">
      <input name="confirm" placeholder="輸入「重設」確認" autocomplete="off" required>
      <button class="btn danger" type="submit">重設模擬帳戶</button>
    </form>
  </section>

  <section class="panel">
    <h2>變更密碼</h2>
    <form method="post" class="pw-form" autocomplete="on">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="password">
      <input type="text" name="username" value="<?= h($user['username']) ?>" autocomplete="username" hidden>
      <label>目前的密碼 <input name="current_password" type="password" required autocomplete="current-password"></label>
      <label>新密碼（至少 8 個字元） <input name="new_password" type="password" required minlength="8" autocomplete="new-password"></label>
      <label>再輸入一次新密碼 <input name="new_password2" type="password" required minlength="8" autocomplete="new-password"></label>
      <button class="btn primary" type="submit">更新密碼</button>
    </form>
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
      <table class="t">
        <thead><tr><th>邀請碼</th><th>狀態</th><th>期限</th></tr></thead>
        <tbody>
        <?php foreach ($invites as $i): ?>
          <tr>
            <td><code><?= h($i['code']) ?></code></td>
            <td><?php
              if ($i['used_at']) echo '已被 ' . h($i['used_by_name']) . ' 使用';
              elseif ($i['disabled_at']) echo '<span class="muted">已停用</span>';
              elseif ($i['expires_at'] <= $now) echo '<span class="muted">已過期</span>';
              else echo '未使用';
            ?></td>
            <td><?= h(substr($i['expires_at'], 0, 10)) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</main>
<script src="assets/js/chart-theme.js?v=20261212c"></script>
<script>
// 外觀：明暗與五套配色（美術總監配色方案 v2）。存在這台裝置的 localStorage：stockt.theme、stockt.scheme
(function () {
  const root = document.documentElement, box = document.getElementById('scheme-pick');
  const S = window.StockTChart.SCHEMES, theme = () => (root.getAttribute('data-theme') === 'light' ? 'light' : 'dark');
  const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  function render() {
    const cur = window.StockTChart.currentScheme();
    box.innerHTML = Object.entries(S).map(([id, s]) => {
      const [bg, band, up, dn, ink] = s.swatch[theme()];
      return `<label><input type="radio" name="scheme" value="${id}"${id === cur ? ' checked' : ''}>`
        + `<span class="scheme-card"><span class="sc-band" style="background:${band};color:${ink}">StockT</span>`
        + `<span class="sc-body" style="background:${bg}"><i style="background:${band}"></i><i style="background:${up}"></i><i style="background:${dn}"></i></span>`
        + `<span class="sc-name">${esc(s.name)}</span><span class="sc-desc">${esc(s.desc)}</span></span></label>`;
    }).join('');
    document.querySelectorAll('[data-theme-pick]').forEach((b) => b.classList.toggle('active', b.dataset.themePick === theme()));
  }
  box.addEventListener('change', (e) => {
    if (e.target.name !== 'scheme') return;
    root.setAttribute('data-scheme', e.target.value);
    localStorage.setItem('stockt.scheme', e.target.value);
  });
  document.querySelectorAll('[data-theme-pick]').forEach((b) => b.addEventListener('click', () => {
    root.setAttribute('data-theme', b.dataset.themePick);
    localStorage.setItem('stockt.theme', b.dataset.themePick);
    render();
  }));
  render();
})();
</script>
</body>
</html>
