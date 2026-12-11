<?php
// 版面驗證：php tests/layout_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_layout.php';

db()->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'a', 'x', 'x')");
$def = default_layout();

echo "預設版面\n";
check('電腦版預設通過驗證', count(validate_layout('desktop', $def['desktop'])), 9);
check('手機版預設通過驗證', count(validate_layout('mobile', $def['mobile'])), 9);
check('沒存過回預設', load_layout(1, 'desktop')['is_default'], true);

echo "驗證\n";
$ok = [['id' => 'quote', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 3]];
throws('未知模組', fn() => validate_layout('desktop', [['id' => 'hack', 'x' => 0, 'y' => 0, 'w' => 3, 'h' => 3]]), '未知');
throws('模組重複', fn() => validate_layout('desktop', [$ok[0], ['id' => 'quote', 'x' => 6, 'y' => 0, 'w' => 6, 'h' => 3]]), '重複');
throws('超出欄數', fn() => validate_layout('desktop', [['id' => 'quote', 'x' => 8, 'y' => 0, 'w' => 6, 'h' => 3]]), '超出');
throws('手機只有 4 欄', fn() => validate_layout('mobile', [['id' => 'quote', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 3]]), '超出');
throws('小於最小尺寸', fn() => validate_layout('desktop', [['id' => 'chart', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 3]]), '太小');
throws('座標不是整數', fn() => validate_layout('desktop', [['id' => 'quote', 'x' => '0', 'y' => 0, 'w' => 6, 'h' => 3]]), '整數');
throws('負數', fn() => validate_layout('desktop', [['id' => 'quote', 'x' => -1, 'y' => 0, 'w' => 6, 'h' => 3]]), '非負');
throws('重疊', fn() => validate_layout('desktop', [$ok[0], ['id' => 'chart', 'x' => 3, 'y' => 2, 'w' => 6, 'h' => 6]]), '重疊');
throws('超過 16 個', fn() => validate_layout('desktop', array_fill(0, 17, $ok[0])), '最多');
check('多餘欄位會被丟掉', validate_layout('desktop', [$ok[0] + ['evil' => '<script>']])[0], $ok[0]);

echo "K 線多圖分割設定\n";
$chart = ['id' => 'chart', 'x' => 0, 'y' => 0, 'w' => 9, 'h' => 12, 'opts' => ['split' => 4, 'overlays' => ['TW_MA', 'EVIL'],
    'panes' => [['symbol' => null, 'tf' => 'D', 'sub' => 'PULSE_RSI'], ['symbol' => '0050', 'tf' => '240'], ['symbol' => '2317', 'tf' => 'X', 'sub' => 'bad'], ['symbol' => '2454', 'tf' => 'W']]]];
$clean = validate_layout('desktop', [$chart])[0]['opts'];
check('分割 4 格', $clean['split'], 4);
check('未知疊加被濾掉', $clean['overlays'], ['TW_MA']);
check('不合法的刻度改成日、副圖清掉', $clean['panes'][2], ['symbol' => '2317', 'tf' => 'D', 'sub' => null]);
throws('分割只能 1/2/4', fn() => validate_layout('desktop', [array_replace_recursive($chart, ['opts' => ['split' => 3]])]), '1、2、4');
throws('格子的股票代號要合法', fn() => validate_layout('desktop', [array_replace_recursive($chart, ['opts' => ['panes' => [1 => ['symbol' => '<x>']]]])]), '代號');

echo "存檔與重設\n";
save_layout(1, 'desktop', [$chart, array_merge($ok[0], ['y' => 12])]);
$l = load_layout(1, 'desktop');
check('讀回自訂版面', [$l['is_default'], count($l['items']), $l['items'][0]['opts']['split']], [false, 2, 4]);
check('電腦與手機分開', load_layout(1, 'mobile')['is_default'], true);
db()->exec("DELETE FROM user_layouts WHERE user_id = 1 AND device = 'desktop'");
check('刪掉 = 重設成預設', load_layout(1, 'desktop')['is_default'], true);

finish();
