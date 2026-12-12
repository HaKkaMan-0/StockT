<?php
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';

date_default_timezone_set(config('timezone'));
if (current_user_id() === null) {
    header('Location: home.php');
    exit;
}
$csrf = csrf_token();
$username = $_SESSION['username'] ?? '';
$st = db()->prepare('SELECT is_admin FROM users WHERE id = ?');
$st->execute([current_user_id()]);
$isAdmin = (int)$st->fetchColumn() === 1;
$v = '20261212c'; // 靜態檔版本，改版時更新避免瀏覽器快取舊檔
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<title>台股看盤與模擬下單</title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= $v ?>">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body>
<header class="topbar">
  <div class="brand">StockT <span class="muted">台股看盤 · 模擬下單</span></div>
  <div id="status" class="status top-status"></div>
  <div class="top-actions">
    <button type="button" class="btn small theme-toggle" id="theme-toggle" title="切換深色／淺色">淺色</button>
    <button type="button" class="btn small" id="layout-edit">編輯版面</button>
<?php if ($isAdmin): ?>    <a class="btn small" href="admin.php">管理</a>
<?php endif; ?>    <a class="btn small" href="settings.php">設定</a>
    <form method="post" action="logout.php" class="user">
      <span><?= h($username) ?></span>
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button type="submit" class="btn small">登出</button>
    </form>
  </div>
</header>

<div id="status-banner" role="alert"></div>

<div id="layout-bar" class="layout-bar" hidden>
  <b>編輯版面</b>
  <span class="muted tiny">拖曳標題移動、右下角調整大小、× 移除</span>
  <div id="layout-library" class="layout-library"></div>
  <div class="layout-actions">
    <button type="button" class="btn small" id="layout-reset">重設為預設</button>
    <button type="button" class="btn small" id="layout-cancel">取消</button>
    <button type="button" class="btn small primary" id="layout-save">儲存</button>
  </div>
</div>

<main id="grid" class="grid"></main>

<p class="attribution tiny muted">
  圖表：<a href="https://klinecharts.com/" target="_blank" rel="noopener">KLineChart</a>（Apache 2.0）·
  行情：富果 MarketData（個人使用）／證交所盤後資料 · 全部為模擬交易
</p>

<script src="assets/vendor/klinecharts/klinecharts.min.js?v=10.1.1"></script>
<script src="assets/js/indicators.js?v=<?= $v ?>"></script>
<script src="assets/js/util.js?v=<?= $v ?>"></script>
<script src="assets/js/api.js?v=<?= $v ?>"></script>
<script src="assets/js/store.js?v=<?= $v ?>"></script>
<script src="assets/js/poller.js?v=<?= $v ?>"></script>
<script src="assets/js/chart-theme.js?v=<?= $v ?>"></script>
<script src="assets/js/kchart.js?v=<?= $v ?>"></script>
<script src="assets/js/trading.js?v=<?= $v ?>"></script>
<script src="assets/js/layout.js?v=<?= $v ?>"></script>
<?php foreach (['quote', 'orderbook', 'timeframe', 'chart', 'indicator', 'watchlist', 'order', 'account', 'positions', 'orders'] as $m): ?>
<script src="assets/js/modules/<?= $m ?>.js?v=<?= $v ?>"></script>
<?php endforeach; ?>
<script src="assets/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
