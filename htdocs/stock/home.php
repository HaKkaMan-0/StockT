<?php
// 入口首頁：訪客看介紹＋登入／註冊；已登入的人按鈕換成「進入儀表板」。
declare(strict_types=1);
require __DIR__ . '/api/_bootstrap.php';
require __DIR__ . '/api/_entry.php';

date_default_timezone_set(config('timezone'));
start_session();
$member = current_user_id() !== null;
session_write_close();

$features = [
    ['即時行情', '行情來自富果。K 線有 1、5、15、60 分、4 小時、日和週。'],
    ['模擬下單', '起始資金 100 萬，整股和零股都能下。撮合照台股的升降單位和漲跌停。'],
    ['自己排版面', '模組可以拖拉，也能把畫面切成幾張圖一起看。排好的版面存在你的帳號。'],
    ['指標和畫線', '常用技術指標，加上線段、水平線、矩形、斐波那契和日期價格範圍。'],
    ['五套配色', '墨金、夜幕藍、深海、紙本財經、霓虹夜市，各有深色和淺色。紅漲綠跌，也一律標 ▲▼。'],
    ['朋友之間用', '拿到邀請碼才能註冊，註冊後也能產生邀請碼給朋友。'],
];
$steps = [
    ['拿邀請碼', '跟已經註冊的朋友要。他們在設定頁的「邀請朋友」可以產生。'],
    ['註冊帳號', '填邀請碼、帳號和密碼，註冊完會直接登入。'],
    ['選板塊，開始下單', '在設定頁選要追蹤的板塊和配色，進看盤頁用 100 萬模擬資金下單。'],
];

// 開發者：照片、姓名、負責、簡介、做了什麼都在 config/developers.json（之後換成真的）
$devs = [];
$raw = json_decode((string)@file_get_contents(__DIR__ . '/config/developers.json'), true);
foreach (array_slice($raw['developers'] ?? [], 0, 3) as $d) {
    $photo = (string)($d['photo'] ?? '');
    $devs[] = [
        'name' => (string)($d['name'] ?? ''),
        'role' => (string)($d['role'] ?? ''),
        'bio' => (string)($d['bio'] ?? ''),
        'done' => array_values(array_map('strval', (array)($d['done'] ?? []))),
        'photo' => preg_match('#^assets/img/[A-Za-z0-9_.-]+\.(jpe?g|png|webp)$#', $photo) ? $photo : '',
    ];
}

entry_head('StockT｜更好的看盤介面');
?>
<body class="entry home">
<?php entry_header('home', $member); ?>
<main>
  <div class="first">
    <div class="h1img" aria-hidden="true"><svg id="heroChart" preserveAspectRatio="none"></svg></div>
    <h1 class="word"><svg viewBox="0 0 1000 178" role="img" aria-label="STOCKT"><text x="0" y="170" textLength="1000" lengthAdjust="spacingAndGlyphs">STOCKT</text></svg></h1>
    <div class="h2row">
      <p class="tagline">更好的看盤介面</p>
      <div class="cta">
        <?php if ($member): ?>
        <a class="btn pri big" href="dashboard.php">進入儀表板</a>
        <?php else: ?>
        <a class="btn pri big" href="register.php">用邀請碼註冊</a><a class="btn ghost big" href="login.php">登入</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php entry_ticker($member); ?>

  <section class="blk wrap" id="features">
    <div class="blk-h"><h2>能做什麼</h2></div>
    <ol class="fl">
      <?php foreach ($features as $i => [$t, $d]): ?>
      <li><span class="no"><?= sprintf('%02d', $i + 1) ?></span><div><h3><?= h($t) ?></h3><p><?= h($d) ?></p></div></li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="blk wrap" id="shot">
    <div class="blk-h"><h2>看盤畫面</h2><p>示意畫面，數字不是真實行情。</p></div>
    <figure class="app" aria-label="看盤頁示意：左邊兩張 K 線圖，右邊下單面板">
      <div class="app-bar"><b>2330 台積電</b><span class="up">1,085.00　▲ 15.00　+1.40%</span><span class="tf"><i>5分</i><i>60分</i><i class="on">日</i><i>週</i></span></div>
      <div class="app-body">
        <div class="app-tools" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
        <div class="app-charts"><div class="app-c"><svg id="appC1" preserveAspectRatio="none" aria-hidden="true"></svg><span class="lbl">日 K</span></div><div class="app-c"><svg id="appC2" preserveAspectRatio="none" aria-hidden="true"></svg><span class="lbl">60 分</span></div></div>
        <div class="app-side">
          <div class="ob"><div><span>1,088</span><i>95</i></div><div><span>1,086</span><i>148</i></div><div class="b"><span>1,085</span><i>206</i></div><div class="b"><span>1,083</span><i>77</i></div></div>
          <div class="op"><span class="q">數量　<b>1 張</b></span><span class="bs"><i class="buy">買進</i><i class="sell">賣出</i></span><span class="cash">可用資金 1,000,000</span></div>
        </div>
      </div>
      <span class="call c1" aria-hidden="true">1</span><span class="call c2" aria-hidden="true">2</span><span class="call c3" aria-hidden="true">3</span>
    </figure>
    <ol class="calls">
      <li><b>1 下單面板</b>五檔就在旁邊，買賣不用換頁。</li>
      <li><b>2 多圖分割</b>同一檔看不同週期，或並排看不同股票。</li>
      <li><b>3 畫線工具</b>線段、水平線、矩形、斐波那契，畫了會留著。</li>
    </ol>
  </section>

  <section class="blk wrap" id="steps">
    <div class="blk-h"><h2>怎麼開始</h2></div>
    <ol class="stp">
      <?php foreach ($steps as $i => [$t, $d]): ?>
      <li><span class="no"><?= $i + 1 ?></span><h3><?= h($t) ?></h3><p><?= h($d) ?></p></li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="blk wrap" id="team">
    <div class="blk-h"><h2>開發者</h2><p>點照片看介紹，再點一次收起。</p></div>
    <div class="devs" id="devs">
      <div class="dev-grid" id="devGrid"></div>
      <div class="dev-open" id="devOpen" hidden>
        <button type="button" class="dev-ph big" id="devPhoto" aria-label="收起介紹"></button>
        <div class="dev-mid" id="devMid"></div>
        <div class="dev-right" id="devRight"></div>
      </div>
    </div>
    <script type="application/json" id="devData"><?= json_encode($devs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  </section>
</main>
<?php entry_footer(); ?>
