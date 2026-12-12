<?php
// worker 整合測試：啟動假富果伺服器（tests/fake_fugle.js），跑真的 worker.php 幾秒，再檢查快取。
//   cd tests && npm install   （第一次，裝 ws）
//   php tests/worker_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_market.php';
require __DIR__ . '/../htdocs/stock/api/_history.php';

if (!is_dir(__DIR__ . '/node_modules/ws')) {
    echo "略過：先在 tests/ 執行 npm install\n";
    exit(0);
}
$dir = $GLOBALS['TEST_DIR'];
$cfg = file_get_contents("$dir/config.php");
file_put_contents("$dir/config.php", str_replace("'force_market_open' => false", "'force_market_open' => true, 'fugle_base' => 'http://127.0.0.1:9002', 'fugle_ws' => 'ws://127.0.0.1:9001', 'fugle_rate_limit' => 5", $cfg));

$server = proc_open(['node', __DIR__ . '/fake_fugle.js'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$ready = fgets($pipes[1]);
check('假富果伺服器啟動', trim((string)$ready), 'fake fugle ready');

$pdo = db();
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'mock', 'x', 'x'), (2, 'fugle', 'x', 'x'), (3, 'badkey', 'x', 'x'), (4, 'sector', 'x', 'x')");
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 4')->execute([encrypt_secret('GOODKEY0123456789')]);
// 使用者 4 只追蹤一個板塊（12 檔，取成交值前 10），沒有其他畫面需求
$ins = $pdo->prepare("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, 'TSE', '24', 'EQUITY', 'x')");
$dv = $pdo->prepare("INSERT INTO daily_value (date, symbol, trade_value, close) VALUES ('2026-12-01', ?, ?, 1)");
for ($i = 0; $i < 12; $i++) {
    $sym = (string)(3000 + $i);
    $ins->execute([$sym, "半導體$i"]);
    $dv->execute([$sym, 1000 - $i]);
}
$pdo->exec("INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (4, '24', 0)");
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 2')->execute([encrypt_secret('GOODKEY0123456789')]);
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 3')->execute([encrypt_secret('WRONGKEY000000000')]);
foreach ([[1, 'focus', '2330', ''], [1, 'candles', '2330', '5'], [1, 'candles', '2330', 'D'],
          [2, 'focus', '2330', ''], [2, 'candles', '2330', '1'], [2, 'candles', '2317', '60'],
          [2, 'quote', '2882', ''], [2, 'quote', '2454', ''], [2, 'quote', '2603', ''], [2, 'quote', '0050', ''],
          [3, 'focus', '2330', '']] as [$u, $k, $s, $t]) {
    request_data($u, $k, $s, $t);
}

// 往前載入：有金鑰的走富果 historical、模擬帳號用模擬歷史
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (5, 'history', 'x', 'x')");
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = 5')->execute([encrypt_secret('GOODKEY0123456789')]);
request_history(5, '2603', '60', time());
request_history(1, '2330', 'D', strtotime('2025-01-01 Asia/Taipei'));
$out = shell_exec('STOCK_DATA_DIR=' . escapeshellarg($dir) . ' php ' . escapeshellarg(__DIR__ . '/../stock_data/worker.php') . ' --seconds=4 2>&1');
proc_terminate($server);
$GLOBALS['MARKET_NOW'] = time();

echo "模擬行情使用者\n";
$q = read_quote(1, '2330');
check('有報價、來源 mock', [$q !== null, $q['source'] ?? null], [true, 'mock']);
check('5 分 K', count(read_candles(1, '2330', '5')) > 0, true);
check('日 K（模擬，存自己）', count(read_candles(1, '2330', 'D')) > 200, true);
check('沒呼叫富果', rate_used(1), 0);

echo "富果使用者\n";
check('WebSocket 連線並訂閱', str_contains($out, '使用者 2：WebSocket 已連線'), true);
$q = read_quote(2, '2330');
check('前收用參考價（除權息日 985，不是昨收 990；審查 S7）', $q['prev_close'], 985.0);
check('報價日期是今天（富果 date 欄位）', $q['is_today'], true);
check('價格被推送更新（REST 是 1000）', $q['price'] > 1000, true);
check('五檔來自推送（size 11）', $q['bids'][0]['size'], 11);
check('1 分 K 20 根', count(read_candles(2, '2330', '1')), 20);
check('只開 60 分 K 也會抓歷史：3 天 × 5 根 + 今天', count(read_candles(2, '2317', '60')) >= 16, true);
check('4H 用同一批歷史合成', count(read_candles(2, '2317', '240')) >= 6, true);
check('每分鐘上限 5 次', rate_used(2), 5);
// 額度 5 次：看盤那檔報價、2330 的 1 分 K、2317 的 1 分 K 與歷史 60 分 K 先用掉 4 次，自選股只輪到 1 檔
check('上限內優先：看盤那檔與 K 線先抓（4 次），自選股只輪到 1 檔', count(array_filter(['2454', '2603', '0050', '2882'], fn($s) => read_quote(2, $s) !== null)), 1);

echo "金鑰錯誤的使用者\n";
check('記錄金鑰無效', str_contains(state_get('keyerr:3')['value'] ?? '', '金鑰無效'), true);
check('沒有報價', read_quote(3, '2330'), null);

echo "板塊輪詢（審查 S2）\n";
$sectorQuotes = fn() => (int)db()->query("SELECT COUNT(*) FROM quote_cache WHERE user_id = 4")->fetchColumn();
check('額度 5 次：第一輪抓 5 檔代表股', $sectorQuotes(), 5);
check('只抓成交值前 10（3010、3011 不在內）', (int)db()->query("SELECT COUNT(*) FROM quote_cache WHERE user_id = 4 AND symbol IN ('3010','3011')")->fetchColumn(), 0);
// 清掉呼叫紀錄再跑一輪：要從沒輪到的接著抓，不是重抓前 5 檔
db()->exec('DELETE FROM api_calls WHERE user_id = 4');
$server = proc_open(['node', __DIR__ . '/fake_fugle.js'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
fgets($pipes[1]);
shell_exec('STOCK_DATA_DIR=' . escapeshellarg($dir) . ' php ' . escapeshellarg(__DIR__ . '/../stock_data/worker.php') . ' --seconds=2 2>&1');
proc_terminate($server);
check('第二輪接著抓另外 5 檔（共 10 檔）', $sectorQuotes(), 10);

echo "往前載入歷史\n";
check('富果使用者：60 分歷史請求處理完並寫入', [pending_history(5), (int)db()->query("SELECT COUNT(*) FROM candles WHERE user_id = 5 AND symbol = '2603' AND timeframe = '60'")->fetchColumn() > 0], [[], true]);
check('模擬帳號：日 K 往前補到 2025 以前', (int)db()->query("SELECT COUNT(*) FROM candles WHERE user_id = 1 AND symbol = '2330' AND timeframe = 'D' AND ts < " . strtotime('2025-01-01 Asia/Taipei'))->fetchColumn() > 50, true);

echo "worker 心跳\n";
check('心跳寫入', state_get('worker_heartbeat') !== null, true);

finish();
