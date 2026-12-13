<?php
// 板塊熱力圖：盤中追蹤板塊代表股、盤後證交所收盤；h-search 篩選單一板塊（docs/dashboard，只做桌機）
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_page.php';

date_default_timezone_set(config('timezone'));
$uid = current_user_id();
if ($uid === null) {
    header('Location: home.php');
    exit;
}
$csrf = csrf_token();
$username = $_SESSION['username'] ?? '';
$isAdmin = page_is_admin($uid);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<title>板塊熱力圖｜StockT</title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= PAGE_V ?>">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<body class="pg-hm">
<?php page_header('heatmap', $username, $csrf, $isAdmin); ?>
<main id="grid" class="grid"></main>
<script src="assets/js/util.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/api.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/store.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/poller.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/trading.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/layout.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/page.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/dash-ui.js?v=<?= PAGE_V ?>"></script>
<script src="assets/js/treemap.js?v=<?= PAGE_V ?>"></script>
<?php foreach (explode(' ', 'h-search h-toolbar h-status h-map h-detail h-sectors h-legend') as $m): ?>
<script src="assets/js/modules/<?= $m ?>.js?v=<?= PAGE_V ?>"></script>
<?php endforeach; ?>
<script src="assets/js/heatmap.js?v=<?= PAGE_V ?>"></script>
</body>
</html>
