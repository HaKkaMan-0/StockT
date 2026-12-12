<?php
// 沒有常駐 worker 時，網頁請求順便更新行情與撮合（engine_inline_tick）：php tests/inline_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_auth.php';
require __DIR__ . '/../htdocs/stock/api/_engine.php';
require_once __DIR__ . '/../htdocs/stock/api/_trade.php';

$pdo = db();
$uid = tx(fn(PDO $p) => create_account($p, 'stu', 'student123', null));
$other = tx(fn(PDO $p) => create_account($p, 'other', 'student123', null));
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-09 10:30:00 Asia/Taipei'); // 週三盤中

echo "沒有 worker：第一次請求就更新這個人的行情\n";
request_data($uid, 'focus', '2330');
request_data($uid, 'candles', '2330', '5');
request_data($other, 'focus', '2317');
check('一開始 worker 不在', worker_alive(), false);
engine_inline_tick($uid);
check('看盤那檔有報價了', read_quote($uid, '2330') !== null, true);
check('分 K 也有了', latest_candle_ts($uid, '2330', '5') !== null, true);
check('心跳是網頁順便跑的', state_get('worker_heartbeat')['value'], 'inline');
check('worker_alive 變 true（看盤頁不會顯示 worker 沒在跑、可以下單）', worker_alive(), true);
check('別人的行情不會被更新', read_quote($other, '2317'), null);
check('記住上次抓了什麼', isset(json_decode(state_get("inline_state:$uid")['value'], true)['last']), true);

echo "2 秒內同一個人不重跑\n";
$pdo->exec("DELETE FROM quote_cache WHERE user_id = $uid");
engine_inline_tick($uid);
check('沒有重跑', read_quote($uid, '2330'), null);
$GLOBALS['MARKET_NOW'] += 3;
engine_inline_tick($uid);
check('過了 2 秒會再跑', read_quote($uid, '2330') !== null, true);

echo "撮合：掛單在網頁請求時成交\n";
$q = read_quote($uid, '2330');
// 送單時用「比較貴」的假報價，限價買單掛著不成交；之後網頁請求寫入真正的模擬報價（比限價低）才成交
$fake = $q;
$fake['price'] = round_tick($q['price'] * 1.04, '2330');
$fake['asks'] = [['price' => $fake['price'], 'size' => 100]];
$fake['bids'] = [['price' => round_tick($q['price'] * 1.035, '2330'), 'size' => 100]];
$limit = round_tick($q['price'] * 1.01, '2330');
$o = place_order($uid, '2330', 'B', 'LIMIT', $limit, 100, $fake); // 零股 100 股
check('送單時沒有成交（掛著）', $pdo->query("SELECT status FROM orders WHERE user_id = $uid")->fetchColumn(), 'PENDING');
$GLOBALS['MARKET_NOW'] += 5;
engine_inline_tick($uid);
check('網頁請求時撮合成交（限價高於模擬市價）', $pdo->query("SELECT status FROM orders WHERE user_id = $uid")->fetchColumn(), 'FILLED');

echo "常駐 worker 在跑時不插手\n";
state_set('worker_heartbeat', '12345');
$pdo->exec("DELETE FROM quote_cache WHERE user_id = $uid");
$GLOBALS['MARKET_NOW'] += 5;
engine_inline_tick($uid);
check('worker 在跑：網頁不更新', read_quote($uid, '2330'), null);
check('cli_worker_alive', cli_worker_alive(), true);

$GLOBALS['MARKET_NOW'] += 60;
check('worker 心跳過期後網頁會接手', cli_worker_alive(), false);

finish();
