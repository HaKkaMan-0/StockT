<?php
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';

date_default_timezone_set(config('timezone'));
if (current_user_id() === null) {
    header('Location: login.php');
    exit;
}
$csrf = csrf_token();
$username = $_SESSION['username'] ?? '';
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<title>台股看盤與模擬下單</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
  <div class="brand">StockT <span class="muted">台股看盤 · 模擬下單</span></div>
  <div class="status">
    <span id="market-status" class="badge">—</span>
    <span id="source-badge" class="badge muted" hidden></span>
  </div>
  <div class="account-strip" id="account-strip">
    <div><span class="muted">總資產</span> <b id="acc-equity">—</b></div>
    <div><span class="muted">可用現金</span> <b id="acc-available">—</b></div>
    <div><span class="muted">凍結</span> <b id="acc-reserved">—</b></div>
    <div><span class="muted">未實現</span> <b id="acc-unrealized">—</b></div>
    <div><span class="muted">已實現</span> <b id="acc-realized">—</b></div>
  </div>
  <form method="post" action="logout.php" class="user">
    <span><?= h($username) ?></span>
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <button type="submit" class="btn small">登出</button>
  </form>
</header>

<main class="layout">
  <!-- 自選股 -->
  <aside class="panel watchlist">
    <div class="panel-head">自選股</div>
    <form id="wl-add" class="wl-add">
      <input id="wl-symbol" placeholder="代號，例如 2330" maxlength="7" required>
      <button class="btn small" type="submit">加入</button>
    </form>
    <ul id="wl-list" class="wl-list"></ul>
    <p class="muted tiny">拖曳可排序</p>
  </aside>

  <!-- 圖表 -->
  <section class="panel chart-panel">
    <div class="quote-head">
      <div>
        <span id="q-symbol" class="q-symbol">—</span>
        <span id="q-name" class="q-name"></span>
      </div>
      <div class="q-price">
        <span id="q-last">—</span>
        <span id="q-change"></span>
      </div>
      <div class="q-ohlc muted">
        開 <span id="q-open">—</span> 高 <span id="q-high">—</span>
        低 <span id="q-low">—</span> 量 <span id="q-volume">—</span> 張
        <span id="q-time" class="tiny"></span>
      </div>
    </div>
    <div class="toolbar">
      <div class="seg" id="tf-buttons">
        <button data-tf="1" title="當天 1 分 K">1分</button>
        <button data-tf="5" title="當天 5 分 K">5分</button>
        <button data-tf="15" title="當天 15 分 K">15分</button>
        <button data-tf="60" title="當天 60 分 K">60分</button>
        <button data-tf="240" title="近 30 天，每天 09:00–13:00、13:00–13:30 兩根">4H</button>
        <button data-tf="D" class="active">日</button>
        <button data-tf="W" title="由日 K 合成">週</button>
      </div>
      <div class="toggles" id="overlay-toggles">
        <label><input type="checkbox" data-ind="ma" checked> MA</label>
        <label><input type="checkbox" data-ind="ema"> EMA</label>
        <label><input type="checkbox" data-ind="bb"> 布林</label>
        <span class="sep"></span>
        <label><input type="checkbox" data-ind="macd" checked> MACD</label>
        <label><input type="checkbox" data-ind="rsi" checked> RSI</label>
        <label><input type="checkbox" data-ind="kd" checked> KD</label>
        <label><input type="checkbox" data-ind="er"> ER</label>
      </div>
    </div>
    <div id="legend" class="legend"></div>
    <div id="chart-main" class="chart-main"></div>
    <div id="chart-subs" class="chart-subs"></div>
    <p class="attribution tiny muted">
      圖表：<a href="https://www.tradingview.com/" target="_blank" rel="noopener">TradingView Lightweight Charts™</a>（Apache 2.0）
    </p>
  </section>

  <!-- 五檔與下單 -->
  <aside class="panel trade-panel">
    <div class="panel-head">五檔</div>
    <table class="book" id="book">
      <thead><tr><th>買量</th><th>買價</th><th>賣價</th><th>賣量</th></tr></thead>
      <tbody></tbody>
    </table>

    <div class="panel-head">模擬下單 <span class="muted tiny" id="order-symbol"></span></div>
    <form id="order-form" class="order-form">
      <div class="seg side">
        <button type="button" data-side="buy" class="active buy">買進</button>
        <button type="button" data-side="sell" class="sell">賣出</button>
      </div>
      <div class="seg">
        <button type="button" data-type="limit" class="active">限價</button>
        <button type="button" data-type="market">市價</button>
      </div>
      <label>價格
        <div class="stepper">
          <button type="button" data-step="-1">−</button>
          <input id="o-price" inputmode="decimal" autocomplete="off">
          <button type="button" data-step="1">＋</button>
        </div>
      </label>
      <label>張數
        <div class="stepper">
          <button type="button" data-lots="-1">−</button>
          <input id="o-lots" type="number" min="1" max="499" step="1" value="1">
          <button type="button" data-lots="1">＋</button>
        </div>
      </label>
      <label>備註 <input id="o-note" maxlength="500" placeholder="進場理由（選填）"></label>
      <div class="estimate muted" id="o-estimate"></div>
      <button type="submit" class="btn primary buy" id="o-submit">買進</button>
      <div id="o-msg" class="msg" role="status"></div>
    </form>
  </aside>

  <!-- 下方分頁 -->
  <section class="panel bottom">
    <nav class="tabs" id="tabs">
      <button data-tab="orders" class="active">委託</button>
      <button data-tab="positions">持倉</button>
      <button data-tab="fills">成交</button>
      <button data-tab="memos">交易筆記</button>
      <button data-tab="settings">設定</button>
    </nav>

    <div class="tab" id="tab-orders">
      <div class="seg small" id="order-filter">
        <button data-status="open" class="active">未成交</button>
        <button data-status="all">全部</button>
      </div>
      <table class="grid" id="orders-table">
        <thead><tr><th>時間</th><th>代號</th><th>買賣</th><th>類型</th><th>委託價</th><th>張數</th><th>狀態</th><th>成交價</th><th>備註</th><th></th></tr></thead>
        <tbody></tbody>
      </table>
    </div>

    <div class="tab" id="tab-positions" hidden>
      <table class="grid" id="positions-table">
        <thead><tr><th>代號</th><th>名稱</th><th>張數</th><th>股數</th><th>均價(含費)</th><th>現價</th><th>市值</th><th>未實現</th><th>報酬率</th><th>已實現</th></tr></thead>
        <tbody></tbody>
      </table>
      <p class="muted tiny">未實現損益已扣除現在賣出的預估手續費與證交稅；均價含買進手續費。</p>
    </div>

    <div class="tab" id="tab-fills" hidden>
      <table class="grid" id="fills-table">
        <thead><tr><th>成交時間</th><th>代號</th><th>買賣</th><th>成交價</th><th>張數</th><th>金額</th><th>手續費</th><th>證交稅</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>

    <div class="tab" id="tab-memos" hidden>
      <form id="memo-form" class="memo-form">
        <input type="hidden" id="m-id">
        <div class="row">
          <label>日期 <input type="date" id="m-date" value="<?= h($today) ?>" required></label>
          <label>代號 <input id="m-symbol" maxlength="7" placeholder="選填"></label>
          <label>心情
            <select id="m-mood">
              <option value="">—</option>
              <option>冷靜</option><option>有信心</option><option>猶豫</option>
              <option>焦慮</option><option>貪心</option><option>懊悔</option>
            </select>
          </label>
        </div>
        <label>交易計畫 <textarea id="m-plan" rows="2" maxlength="2000" placeholder="進場條件、停損、停利"></textarea></label>
        <label>內容與檢討 <textarea id="m-body" rows="3" maxlength="10000"></textarea></label>
        <div class="row">
          <button type="submit" class="btn primary" id="m-submit">新增筆記</button>
          <button type="button" class="btn" id="m-cancel" hidden>取消編輯</button>
          <span id="m-msg" class="msg"></span>
        </div>
      </form>
      <div id="memo-list" class="memo-list"></div>
    </div>

    <div class="tab" id="tab-settings" hidden>
      <form id="settings-form" class="settings-form">
        <label>手續費率 <input id="s-rate" disabled></label>
        <label>手續費折扣（6 折填 0.6） <input id="s-discount" type="number" step="0.01" min="0.01" max="1" required></label>
        <label>最低手續費（元） <input id="s-min" type="number" step="1" min="0" max="1000" required></label>
        <button type="submit" class="btn primary">儲存</button>
        <span id="s-msg" class="msg"></span>
      </form>
      <hr>
      <button type="button" class="btn danger" id="reset-account">重設模擬帳戶</button>
      <span class="muted tiny">清除所有委託、成交與持倉，現金回到初始資金。交易筆記不會刪除。</span>
    </div>
  </section>
</main>

<script src="assets/vendor/lightweight-charts/lightweight-charts.standalone.production.js"></script>
<script src="assets/js/indicators.js"></script>
<script src="assets/js/chart.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
