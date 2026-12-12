<?php
// 入口網站：跑馬燈資料（前一交易日收盤）與頁面：php tests/entry_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_market.php';
require __DIR__ . '/../htdocs/stock/api/_ticker.php';

$pdo = db();
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei'); // 週三盤中

echo "沒有證交所資料：用模擬行情並標明\n";
$t = ticker_items();
check('來源是 mock', $t['source'], 'mock');
check('收盤日是前一交易日', $t['date'], '2026-12-08');
check('有模擬股票', count($t['items']) >= 10, true);

echo "證交所資料（STOCK_DAY_ALL 解析含漲跌價差）\n";
$p = twse_parse_stock_day_all([
    ['Date' => '1151208', 'Code' => '2330', 'Name' => '台積電', 'ClosingPrice' => '1,080.00', 'TradeValue' => '900', 'TradeVolume' => '1000', 'Change' => '+15.0000'],
    ['Date' => '1151208', 'Code' => '2603', 'Name' => '長榮', 'ClosingPrice' => '190.50', 'TradeValue' => '500', 'TradeVolume' => '1000', 'Change' => '-1.5000'],
    ['Date' => '1151208', 'Code' => '0050', 'Name' => '元大台灣50', 'ClosingPrice' => '196.35', 'TradeValue' => '400', 'TradeVolume' => '1000', 'Change' => 'X0.0000'],
], '2026-12-08');
check('Change +15 → 15', $p[0]['change'], 15.0);
check('Change -1.5 → -1.5', $p[1]['change'], -1.5);
check('Change X0（除權息）→ 0', $p[2]['change'], 0.0);

$dv = $pdo->prepare('INSERT INTO daily_value (date, symbol, trade_value, close, change) VALUES (?, ?, ?, ?, ?)');
$sym = $pdo->prepare("INSERT INTO symbols (symbol, name, market, type, industry_code, updated_at) VALUES (?, ?, 'TSE', ?, ?, 'x')");
foreach ([['2330', '台積電', '24'], ['2454', '聯發科', '24'], ['2603', '長榮', '15'], ['2609', '陽明', '15'], ['0050', '元大台灣50', '00'], ['1101', '台泥', '01']] as $s) {
    $sym->execute([$s[0], $s[1], str_starts_with($s[0], '00') ? 'ETF' : 'EQUITY', $s[2]]);
}
foreach ($p as $r) {
    $dv->execute([$r['date'], $r['symbol'], $r['trade_value'], $r['close'], $r['change']]);
}
// 2454 沒有 Change：跟再前一天比
$dv->execute(['2026-12-05', '2454', 800, 1500, null]);
$dv->execute(['2026-12-08', '2454', 800, 1530, null]);
// 今天（盤中不該出現；之後 14:30 才會有今天的收盤）
$dv->execute(['2026-12-09', '2330', 999, 1200, 120]);
// 平盤
$dv->execute(['2026-12-08', '1101', 100, 30.0, 0]);

$t = ticker_items();
$by = [];
foreach ($t['items'] as $it) {
    $by[$it[0]] = $it;
}
check('來源是證交所', $t['source'], 'twse');
check('收盤日早於今天（不用今天的資料）', $t['date'], '2026-12-08');
check('台積電：前一交易日收盤 1,080、漲 1.41%', array_slice($by['2330'], 2), ['1,080', '1.41%', 1]);
check('長榮：跌 0.78%，價格 1 位小數', array_slice($by['2603'], 2), ['190.5', '0.78%', 0]);
check('聯發科：沒有漲跌價差時跟再前一天比 +2.00%', array_slice($by['2454'], 2), ['1,530', '2.00%', 1]);
check('0050：ETF 兩位小數、平盤', array_slice($by['0050'], 2), ['196.35', '0.00%', 2]);
check('台泥平盤', $by['1101'][4], 2);
check('名稱從 symbols 來', $by['2603'][1], '長榮');

echo "股票清單：有人追蹤的板塊排前面\n";
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'a', 'x', 'x')");
$pdo->exec("INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (1, '15', 0)");
$t = ticker_items();
check('第一檔是追蹤板塊成交值最大的（長榮）', $t['items'][0][0], '2603');
check('不夠 20 檔就用全市場成交值補，不重複', count($t['items']), count(array_unique(array_column($t['items'], 0))));

echo "頁面\n";
$out = shell_exec('cd ' . escapeshellarg(__DIR__ . '/../htdocs/stock') . ' && STOCK_DATA_DIR=' . escapeshellarg($GLOBALS['TEST_DIR']) . ' php -r ' . escapeshellarg('$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["SCRIPT_FILENAME"]=getcwd()."/home.php"; include "home.php";') . ' 2>&1');
check('home.php 有跑馬燈與開發者', str_contains($out, 'id="tkData"') && str_contains($out, 'id="devData"'), true);
check('跑馬燈標前一交易日收盤', str_contains($out, '前一交易日收盤（2026-12-08）') || str_contains($out, '前一交易日收盤'), true);
check('訪客看到登入／註冊', str_contains($out, 'href="login.php">登入') && str_contains($out, '用邀請碼註冊'), true);
check('資料 JSON 跳脫 <（防 </script> 注入）', !preg_match('#<script type="application/json" id="tkData">[^<]*<[^/]#', $out), true);

finish();
