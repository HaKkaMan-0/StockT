<?php
// 入口網站：跑馬燈資料（證交所收盤價）、STOCK_DAY_ALL 匯入、模擬行情對上收盤、頁面：php tests/entry_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_market.php';
require __DIR__ . '/../htdocs/stock/api/_ticker.php';

$pdo = db();
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei'); // 週三盤中

echo "沒有證交所資料：用模擬行情並標明\n";
$t = ticker_items();
check('來源是 mock', $t['source'], 'mock');
check('模擬：收盤日是前一交易日（今天的模擬收盤還沒定）', $t['date'], '2026-12-08');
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

$dv = $pdo->prepare('INSERT INTO daily_value (date, symbol, trade_value, close, `change`) VALUES (?, ?, ?, ?, ?)');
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
// 平盤
$dv->execute(['2026-12-08', '1101', 100, 30.0, 0]);

$t = ticker_items();
$by = [];
foreach ($t['items'] as $it) {
    $by[$it[0]] = $it;
}
check('來源是證交所', $t['source'], 'twse');
check('收盤日是資料裡最新的一天', $t['date'], '2026-12-08');
check('台積電：收盤 1,080、漲 1.41%', array_slice($by['2330'], 2), ['1,080', '1.41%', 1]);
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

echo "當天 14:30 後抓到的收盤當天就顯示；未來的日期不用\n";
$dv->execute(['2026-12-09', '2330', 999, 1100, 20]);
$dv->execute(['2026-12-09', '2603', 500, 190.5, 0]);
$dv->execute(['2026-12-10', '2330', 999, 1, 0]); // 時間不可能比今天新（防呆）
$t = ticker_items();
check('收盤日是今天（12/09）', $t['date'], '2026-12-09');
check('台積電 1,100、漲 1.85%', array_slice(array_column($t['items'], null, 0)['2330'], 2), ['1,100', '1.85%', 1]);
$pdo->exec("DELETE FROM daily_value WHERE date >= '2026-12-09'");

echo "STOCK_DAY_ALL 匯入（12/11 的格式：Change 是價差字串，沒成交的 ClosingPrice 是空字串）\n";
$rows = [];
for ($i = 0; $i < 120; $i++) {
    $rows[] = ['Date' => '1151211', 'Code' => (string)(3000 + $i), 'Name' => "測試{$i}", 'TradeVolume' => '1000', 'TradeValue' => (string)(1000 + $i),
               'OpeningPrice' => '50.00', 'HighestPrice' => '51.00', 'LowestPrice' => '49.00', 'ClosingPrice' => '50.50', 'Change' => '-4.9500', 'Transaction' => '10'];
}
$rows[] = ['Date' => '1151211', 'Code' => '2330', 'Name' => '台積電', 'TradeVolume' => '30000000', 'TradeValue' => '99999999999',
           'OpeningPrice' => '1,100.00', 'HighestPrice' => '1,110.00', 'LowestPrice' => '1,095.00', 'ClosingPrice' => '1,105.00', 'Change' => '+25.0000', 'Transaction' => '1'];
$rows[] = ['Date' => '1151211', 'Code' => '9999', 'Name' => '沒成交', 'TradeVolume' => '0', 'TradeValue' => '0',
           'OpeningPrice' => '', 'HighestPrice' => '', 'LowestPrice' => '', 'ClosingPrice' => '', 'Change' => '0.0000', 'Transaction' => '0'];
$parsed = twse_parse_stock_day_all($rows, '2026-12-11');
check('沒成交（ClosingPrice 空字串）的跳過', count($parsed), 121);
check('Change -4.9500 → -4.95', $parsed[0]['change'], -4.95);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-12 10:00:00 Asia/Taipei'); // 週六
check('store_stock_day_all 回傳收盤日', store_stock_day_all($parsed), '2026-12-11');
check('名稱寫進 symbols', symbol_name('3005'), '測試5');
$t = ticker_items();
check('週末打開：跑馬燈是 12/11 收盤', $t['date'], '2026-12-11');
check('台積電 1,105、漲 2.31%（1105/1080）', array_slice(array_column($t['items'], null, 0)['2330'], 2), ['1,105', '2.31%', 1]);

echo "seed.php twse --twse-json（免安裝版打包用；連不到證交所時讀手動存的 JSON）\n";
$json = $GLOBALS['TEST_DIR'] . '/day_all.json';
file_put_contents($json, "\xEF\xBB\xBF" . json_encode($rows, JSON_UNESCAPED_UNICODE)); // 有 BOM 也要能讀
$seed = 'php ' . escapeshellarg(__DIR__ . '/../stock_data/seed.php') . ' twse --data=' . escapeshellarg($GLOBALS['TEST_DIR']) . ' --twse-json=';
$o = shell_exec($seed . escapeshellarg($json) . ' 2>&1');
check('匯入成功並印出收盤日', str_contains((string)$o, '證交所收盤：2026-12-11，121 檔'), true);
file_put_contents($json, json_encode(['stat' => 'error']));
exec($seed . escapeshellarg($json) . ' 2>&1', $lines, $code);
check('格式不對：失敗並說明', [$code, str_contains(implode('', $lines), '不是證交所')], [1, true]);
$lines = [];
exec($seed . escapeshellarg($json . '.none') . ' 2>&1', $lines, $code);
check('檔案不存在：失敗', [$code, str_contains(implode('', $lines), '讀不到')], [1, true]);

echo "模擬行情對上證交所收盤（免安裝版看盤頁）\n";
$mc = mock_closes('2330', '2026-12-12');
check('收盤日 12/11 的模擬收盤 = 1105', $mc['2026-12-11'], 1105.0);
check('前一天 12/10 用漲跌價差回推 = 1080', $mc['2026-12-10'], 1080.0);
check('名稱用 symbols 表', mock_info('3005')[0], '測試5');
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 10:30:00 Asia/Taipei'); // 下週一盤中
$q = mock_quote('2330');
check('週一的昨收 = 12/11 收盤 1105', (float)$q['prev_close'], 1105.0);
check('週一的價格在真實價位附近（±10%）', abs($q['price'] / 1105 - 1) <= 0.1, true);

echo "頁面\n";
$out = shell_exec('cd ' . escapeshellarg(__DIR__ . '/../htdocs/stock') . ' && STOCK_DATA_DIR=' . escapeshellarg($GLOBALS['TEST_DIR']) . ' php -r ' . escapeshellarg('$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["SCRIPT_FILENAME"]=getcwd()."/home.php"; include "home.php";') . ' 2>&1');
check('home.php 有跑馬燈與開發者', str_contains($out, 'id="tkData"') && str_contains($out, 'id="devData"'), true);
check('跑馬燈標「收盤價（日期）」', str_contains($out, '收盤價（2026-12-11）'), true);
check('訪客看到登入／註冊', str_contains($out, 'href="login.php">登入') && str_contains($out, '用邀請碼註冊'), true);
check('資料 JSON 跳脫 <（防 </script> 注入）', !preg_match('#<script type="application/json" id="tkData">[^<]*<[^/]#', $out), true);

echo "程式碼：雙引號字串裡變數後面直接接中文（PHP 會把中文當成變數名稱的一部分）\n";
$bad = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../htdocs'));
foreach (array_merge(iterator_to_array($files), [new SplFileInfo(__DIR__ . '/../stock_data/seed.php'), new SplFileInfo(__DIR__ . '/../stock_data/worker.php')]) as $file) {
    if ($file->getExtension() !== 'php') continue;
    foreach (token_get_all(file_get_contents($file->getPathname())) as $tok) {
        if (is_array($tok) && in_array($tok[0], [T_ENCAPSED_AND_WHITESPACE, T_VARIABLE], true) && $tok[0] === T_VARIABLE && preg_match('/[^\x00-\x7F]/', $tok[1])) {
            $bad[] = basename($file->getPathname()) . ':' . $tok[2] . ' ' . $tok[1];
        }
    }
}
check('沒有 "$變數中文" 的寫法（要寫成 {$變數}）', $bad, []);

finish();
