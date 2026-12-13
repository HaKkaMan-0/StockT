<?php
// h-search 產業搜尋 api/sectors.php（tech-spec 2.9.2）與 d-shortcut 代號搜尋 api/symbols.php（1.9）：php tests/sectors_test.php
declare(strict_types=1);
require __DIR__ . '/_dash_fixture.php';

$uid = dash_user('searcher', ['24', '28', '15', '17', '27', '26', '25']);
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-14 10:30:00 Asia/Taipei');
market_holidays_reload();
$codes = fn($r) => array_column($r['items'], 'code');

echo "正規化與比對\n";
[$r] = dash_call(fn() => sector_search($uid, ''));
check('空字串：全部 35 個、more 0、match null', [count($r['items']), $r['more'], $r['items'][0]['match']], [35, 0, null]);
check('空字串：追蹤中在前', array_slice($codes($r), 0, 7), ['15', '17', '24', '25', '26', '27', '28']);
[$r] = dash_call(fn() => sector_search($uid, '２４'));
check('全形「２４」＝24（code_exact）', [$codes($r), $r['items'][0]['match'], $r['q']], [['24'], 'code_exact', '24']);
[$r] = dash_call(fn() => sector_search($uid, '24 半導體業'));
check('「24 半導體業」（套用後的輸入框）＝24', $codes($r), ['24']);
[$r] = dash_call(fn() => sector_search($uid, '  電 '));
check('「電」9 筆，名稱開頭在前、同級追蹤中在前、再依代碼', $codes($r), ['25', '28', '05', '06', '29', '34', '26', '23', '31']);
check('「電」match', array_column($r['items'], 'match'), ['name_prefix', 'name_prefix', 'name_prefix', 'name_prefix', 'name_prefix', 'name_prefix', 'name_contains', 'name_contains', 'name_contains']);
[$r] = dash_call(fn() => sector_search($uid, '業'));
check('「業」列 12 筆、more 9', [count($r['items']), $r['more']], [12, 9]);
[$r] = dash_call(fn() => sector_search($uid, '2'));
check('「2」→ 20～29 共 10 筆（追蹤中 24～28 在前）', $codes($r), ['24', '25', '26', '27', '28', '20', '21', '22', '23', '29']);
[$r] = dash_call(fn() => sector_search($uid, '半導'));
check('「半導」→ 24、tracked、eod_count 12', [$codes($r), $r['items'][0]['tracked'], $r['items'][0]['eod_count']], [['24'], true, 12]);
[$r] = dash_call(fn() => sector_search($uid, '農業'));
check('33 農業科技：eod_count 0（沒有上市資料）', [$codes($r), $r['items'][0]['eod_count']], [['33'], 0]);
[$r] = dash_call(fn() => sector_search($uid, 'zzz'));
check('沒有符合：items 空（200）', [$r['items'], $r['more']], [[], 0]);
check('回應欄位', [$r['session'], $r['sector_count'], $r['sector_max'], $r['eod_date']], ['open', 7, 7, D2]);
[, $e] = dash_call(fn() => sector_search($uid, str_repeat('半', 21)));
check('21 字 → 400「搜尋字太長（最多 20 字）」', $e, '搜尋字太長（最多 20 字）');
[, $e] = dash_call(fn() => sector_search($uid, str_repeat('a', 201)));
check('原始超過 200 bytes 先擋', $e, '搜尋字太長（最多 20 字）');
[, $e] = dash_call(fn() => sector_search($uid, ['1']));
check('q[] → 400「搜尋字格式不正確」', $e, '搜尋字格式不正確');
[$r] = dash_call(fn() => sector_search($uid, "電' OR 1=1 --"));
check('SQL 字元不進 SQL：只是找不到', $r['items'], []);

echo "eod_count 快取（app_state sector_counts）\n";
check('寫了快取', json_decode(state_get('sector_counts')['value'], true)['eod_date'], D2);
db()->prepare("UPDATE app_state SET value = json_set(value, '$.counts.\"24\"', 999) WHERE `key` = 'sector_counts'")->execute();
[$r] = dash_call(fn() => sector_search($uid, '24'));
check('日期與 symbols 沒變 → 用快取', $r['items'][0]['eod_count'], 999);
db()->exec("UPDATE symbols SET updated_at = '2026-12-14 09:00:00' WHERE symbol = '2401'");
[$r] = dash_call(fn() => sector_search($uid, '24'));
check('symbols 更新過 → 重算', $r['items'][0]['eod_count'], 12);

echo "補產業別後 eod_count 快取重算\n";
[$r] = dash_call(fn() => sector_search($uid, '農業'));
check('33 一開始 0 檔', $r['items'][0]['eod_count'], 0);
check('store_industries 只改有變的', store_industries(['0501' => '33', '0502' => '33', '2401' => '24']), 2);
[$r] = dash_call(fn() => sector_search($uid, '農業'));
check('改了產業別 → 快取失效、33 變 2 檔', $r['items'][0]['eod_count'], 2);

echo "代號搜尋 symbols.php\n";
db()->exec("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES ('2330', '台積電', 'TSE', '24', 'EQUITY', 'x'), ('9910', '豐泰_%', 'TSE', '20', 'EQUITY', 'x')");
[$s] = dash_call(fn() => symbol_search('台積'));
check('名稱開頭', [$s['items'][0]['symbol'], $s['items'][0]['match']], ['2330', 'name_prefix']);
[$s] = dash_call(fn() => symbol_search('24'));
check('代號開頭最多 6 筆', [count($s['items']), $s['items'][0]['match']], [6, 'code_prefix']);
[$s] = dash_call(fn() => symbol_search('2401'));
check('代號完全相同排第一', [$s['items'][0]['symbol'], $s['items'][0]['match']], ['2401', 'code_exact']);
[$s] = dash_call(fn() => symbol_search('_%'));
check('LIKE 跳脫 % 與 _：只找到名稱真的含「_%」的', array_column($s['items'], 'symbol'), ['9910']);
$ins = db()->prepare("INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, 'TSE', '00', 'EQUITY', 'x')");
for ($i = 0; $i < 400; $i++) $ins->execute([sprintf('1%03d3', $i), '測試股']); // 400 檔代號含「3」，但不是 3 開頭、名稱沒有數字
$ins->execute(['3008', '大立光']);
[$s] = dash_call(fn() => symbol_search('3'));
check('符合超過 300 筆時代號開頭仍排在前面（3008）', [$s['items'][0]['symbol'], $s['items'][0]['match']], ['3008', 'code_prefix']);
check('代號只是「包含」、名稱也不含的（1xxx3 測試股）不列出', array_values(array_filter($s['items'], fn($x) => $x['name'] === '測試股')), []);
check('列出的每一筆都真的符合（代號開頭或名稱含 3）', array_values(array_filter($s['items'], fn($x) => !str_starts_with($x['symbol'], '3') && !str_contains($x['name'], '3'))), []);
[, $e] = dash_call(fn() => symbol_search(''));
check('空字串 400', $e, '請輸入 1～20 個字');

echo "HTTP：要登入、只收 GET\n";
$port = 18000 + getmypid() % 1000;
$proc = proc_open(['php', '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../htdocs'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['STOCK_DATA_DIR' => $GLOBALS['TEST_DIR']] + getenv());
usleep(400000);
$cookie = $GLOBALS['TEST_DIR'] . '/cookie.txt';
$http = function (string $method, string $path, array $post = []) use ($port, $cookie) {
    $ch = curl_init("http://127.0.0.1:$port/stock/$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_CUSTOMREQUEST => $method]);
    if ($post) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
};
[$code] = $http('GET', 'api/sectors.php?q=');
check('沒登入 401', $code, 401);
[, $page] = $http('GET', 'login.php');
preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
$http('POST', 'login.php', ['username' => 'searcher', 'password' => 'password123', 'csrf' => $m[1] ?? '']);
[$code, $body] = $http('GET', 'api/sectors.php?q=' . urlencode('半導'));
check('登入後 200、找到 24', [$code, json_decode($body, true)['data']['items'][0]['code'] ?? null], [200, '24']);
[$code] = $http('POST', 'api/sectors.php');
check('POST → 405（或 CSRF 403）', in_array($code, [403, 405], true), true);
[$code, $body] = $http('GET', 'api/sectors.php?q[]=1');
check('q[]=1 → 400 搜尋字格式不正確', [$code, json_decode($body, true)['error'] ?? null], [400, '搜尋字格式不正確']);
[$code, $body] = $http('GET', 'api/sectors.php?q=' . urlencode(str_repeat('半', 21)));
check('21 字 → 400 原文', [$code, json_decode($body, true)['error'] ?? null], [400, '搜尋字太長（最多 20 字）']);
[$code, $body] = $http('GET', 'api/heatmap.php?mode=eod&date=2026-12-01');
check('heatmap 沒有這一天 → 404', [$code, json_decode($body, true)['error'] ?? null], [404, '沒有這一天的盤後資料']);
[$code] = $http('GET', 'api/symbols.php?q=24');
check('symbols.php 200', $code, 200);
[$code] = $http('GET', 'api/_dashboard.php');
check('_dashboard.php 直接開 404', $code, 404);
[, $page] = $http('GET', 'settings.php');
preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
check('設定頁有 7 個追蹤選單與 #sectors 錨點', [substr_count($page, 'name="sector[]"'), str_contains($page, 'id="sectors"')], [7, true]);
$codes8 = ['01', '02', '03', '04', '05', '06', '08', '09'];
$ch = curl_init("http://127.0.0.1:$port/stock/settings.php");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookie, CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => 'csrf=' . urlencode($m[1] ?? '') . '&action=sectors&' . implode('&', array_map(fn($c) => 'sector%5B%5D=' . $c, $codes8))]);
$page = (string)curl_exec($ch);
curl_close($ch);
check('設定 8 個板塊被擋', str_contains($page, '最多追蹤 7 個板塊'), true);
check('原本的追蹤板塊不變', (int)db()->query("SELECT COUNT(*) FROM user_sectors WHERE user_id = $uid")->fetchColumn(), 7);
proc_terminate($proc);

finish();
