<?php
// 入口網站（home.php、login.php、register.php）共用的版面片段：<head>、頁首、跑馬燈、看盤示意圖、頁尾。
// 設計：美術總監入口網站交接（Josh 定案）。資料一律用 h() 輸出。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_market.php';
require_once __DIR__ . '/_ticker.php';

const ENTRY_V = '20261212e'; // 靜態檔版本，改版時更新

function entry_head(string $title): void
{
    $v = ENTRY_V;
    ?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<link rel="preload" href="assets/fonts/archivo-900.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/style.css?v=<?= $v ?>">
<link rel="stylesheet" href="assets/css/entry.css?v=<?= $v ?>">
<script>/* 主題與配色先套上，避免閃一下 */(function(d,s){var t=s.getItem('stockt.theme'),c=s.getItem('stockt.scheme');d.setAttribute('data-theme',t==='light'?'light':'dark');d.setAttribute('data-scheme',/^(gold|night|sea|paper|neon)$/.test(c)?c:'gold');})(document.documentElement,localStorage);</script>
</head>
<?php
}

/** 頁首：首頁才有段落錨點；右邊依登入狀態顯示「登入／註冊」或「進入看盤」 */
function entry_header(string $page, bool $member): void
{
    ?>
<header class="hd"><div class="hd-in">
  <a class="logo-w" href="home.php" aria-label="StockT 首頁">STOCKT</a>
  <?php if ($page === 'home'): ?>
  <nav class="hd-nav" aria-label="首頁段落"><a href="#features">功能</a><a href="#steps">怎麼開始</a><a href="#team">開發者</a></nav>
  <?php endif; ?>
  <div class="hd-act">
    <button type="button" class="icon-btn" id="themeBtn" title="切換深色／淺色">淺色</button>
    <?php if ($member): ?>
    <span class="member"><a class="pill" href="index.php">進入看盤</a></span>
    <?php else: ?>
    <span class="guest"><?php if ($page !== 'login'): ?><a class="hd-link" href="login.php">登入</a><?php endif; ?><?php if ($page !== 'register'): ?><a class="pill" href="register.php">註冊</a><?php endif; ?></span>
    <?php endif; ?>
  </div>
</div></header>
<?php
}

/** 跑馬燈：前一交易日收盤（資料放在 JSON，entry.js 用 textContent 填進去） */
function entry_ticker(bool $member): void
{
    $t = ticker_items();
    $label = $t['source'] === 'mock' ? '報價跑馬燈，模擬資料（還沒抓到證交所收盤）' : '報價跑馬燈，前一交易日收盤';
    if ($t['date'] && $t['source'] === 'twse') {
        $label .= '（' . $t['date'] . '）';
    }
    $data = ['member' => $member, 'mock' => $t['source'] === 'mock', 'date' => $t['date'], 'items' => $t['items']];
    ?>
<div class="tk" id="tk" role="region" aria-label="<?= h($label) ?>">
  <div class="tk-view"><div class="tk-track" id="tkTrack"></div></div>
  <button type="button" class="tk-btn" id="tkBtn" aria-pressed="false">暫停</button>
</div>
<script type="application/json" id="tkData"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
}

/** 登入、註冊右邊的看盤示意圖（固定的假數字） */
function entry_preview(string $symbol, string $name, string $quote, string $svgId, array $book): void
{
    ?>
<div class="a2-r" aria-hidden="true">
  <div class="app">
    <div class="app-bar"><b><?= h("$symbol $name") ?></b><span class="up"><?= h($quote) ?></span><span class="tf"><i>5分</i><i>60分</i><i class="on">日</i><i>週</i></span></div>
    <div class="app-body">
      <div class="app-tools"><i></i><i></i><i></i><i></i><i></i></div>
      <div class="app-charts"><div class="app-c"><svg id="<?= h($svgId) ?>" preserveAspectRatio="none"></svg><span class="lbl">日 K</span></div></div>
      <div class="app-side">
        <div class="ob"><div><span>買賣五檔</span><i></i></div><?php foreach ($book as [$cls, $px, $sz]): ?><div<?= $cls ? ' class="b"' : '' ?>><span><?= h($px) ?></span><i><?= h($sz) ?></i></div><?php endforeach; ?></div>
        <div class="op"><span class="q">數量　<b>1 張</b></span><span class="bs"><i class="buy">買進</i><i class="sell">賣出</i></span><span class="cash">可用資金 1,000,000</span></div>
      </div>
    </div>
  </div>
  <p class="a2-cap">登入後就是這個畫面。示意，數字不是真實行情。</p>
</div>
<?php
}

function entry_footer(bool $footer = true): void
{
    $v = ENTRY_V;
    if ($footer): ?>
<footer class="ft"><div class="wrap ft-in"><span class="ft-b">STOCKT</span><span>全部為模擬交易，不會真的下單，也不是投資建議。行情資料來自富果；跑馬燈是證交所前一交易日收盤。</span></div></footer>
<?php endif; ?>
<script src="assets/js/entry.js?v=<?= $v ?>"></script>
</body>
</html>
<?php
}
