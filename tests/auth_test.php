<?php
// 帳號、邀請碼、金鑰加密：php tests/auth_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_auth.php';

echo "富果金鑰加密\n";
$enc = encrypt_secret('my-fugle-key-123');
check('解密回原文', decrypt_secret($enc), 'my-fugle-key-123');
check('每次加密結果不同（隨機 IV）', encrypt_secret('my-fugle-key-123') !== $enc, true);
check('密文不含原文', str_contains($enc, 'fugle'), false);
$raw = base64_decode($enc);
$raw[20] = chr(ord($raw[20]) ^ 1);
check('被竄改 → 解不開', decrypt_secret(base64_encode($raw)), null);
check('空值', decrypt_secret(null), null);

echo "邀請碼註冊\n";
$pdo = db();
$pdo->exec("INSERT INTO users (id, username, password_hash, created_at) VALUES (1, 'josh', 'x', '2026-12-01 00:00:00')");
$inv = create_invite(1);
check('邀請碼 10 碼', strlen($inv['code']), 10);
$uid = register_user(strtolower($inv['code']), 'friend_1', 'abcd1234');
check('建立帳號', $uid > 1, true);
check('記錄邀請人', (int)$pdo->query("SELECT invited_by FROM users WHERE id = $uid")->fetchColumn(), 1);
check('模擬帳戶 100 萬', (int)$pdo->query("SELECT cash FROM sim_accounts WHERE user_id = $uid")->fetchColumn(), 1000000);
check('預設自選股 4 檔', (int)$pdo->query("SELECT COUNT(*) FROM watchlist WHERE user_id = $uid")->fetchColumn(), 4);
check('密碼雜湊可驗證', password_verify('abcd1234', $pdo->query("SELECT password_hash FROM users WHERE id = $uid")->fetchColumn()), true);
check('預設追蹤板塊（和 seed 一致）', $pdo->query("SELECT GROUP_CONCAT(industry_code ORDER BY sort) FROM user_sectors WHERE user_id = $uid")->fetchColumn(), implode(',', DEFAULT_SECTORS));
$inv3 = create_invite(1);
throws('帳號不分大小寫（Friend_1 = friend_1）', fn() => register_user($inv3['code'], 'Friend_1', 'abcd1234'), '已經有人用');
throws('邀請碼不能用兩次', fn() => register_user($inv['code'], 'friend_2', 'abcd1234'), '已使用');
$inv2 = create_invite(1);
throws('帳號重複', fn() => register_user($inv2['code'], 'friend_1', 'abcd1234'), '已經有人用');
check('失敗時邀請碼不會被用掉', $pdo->query("SELECT used_by FROM invite_codes WHERE code = '{$inv2['code']}'")->fetchColumn(), null);
throws('密碼太短', fn() => register_user($inv2['code'], 'friend_3', 'short'), '8 到 72');
throws('帳號有特殊字元', fn() => register_user($inv2['code'], 'a b', 'abcd1234'), '英文字母');
$pdo->exec("UPDATE invite_codes SET expires_at = '2000-01-01 00:00:00' WHERE code = '{$inv2['code']}'");
throws('過期邀請碼', fn() => register_user($inv2['code'], 'friend_4', 'abcd1234'), '過期');
for ($i = 0; $i < 4; $i++) create_invite(1); // 已用、過期的不算；inv3 還沒用，算一組
throws('未使用的邀請碼最多 5 組', fn() => create_invite(1), '最多');

echo "邀請碼到期：最後一天整天都能用（到 23:59:59，台北時間）\n";
require_once __DIR__ . '/../htdocs/stock/api/_admin.php';
check('invite_expires_at：7 天後那一天 23:59:59', invite_expires_at('2026-12-13 17:12:05', 7), '2026-12-20 23:59:59');
check('invite_expires_at：跨年', invite_expires_at('2026-12-31 00:00:01', 1), '2027-01-01 23:59:59');
$GLOBALS['MARKET_NOW'] = strtotime('2026-12-13 17:12:05 Asia/Taipei');
$r = admin_create_invites(null, 2, 90);
check('管理員產生：到期時間 = 打包日 + 90 天的 23:59:59', $r['expires_at'], '2027-03-13 23:59:59');
$pdo->exec('DELETE FROM invite_codes WHERE created_by = 1 AND used_by IS NULL');
$own = create_invite(1);
check('使用者產生：invite_days 天後的 23:59:59', $own['expires_at'], (new DateTimeImmutable('2026-12-13'))->modify('+' . (int)config('invite_days') . ' days')->format('Y-m-d') . ' 23:59:59');
$GLOBALS['MARKET_NOW'] = strtotime('2027-03-13 23:59:00 Asia/Taipei');
check('最後一天 23:59 還能註冊', is_int(register_user($r['codes'][0], 'lastday', 'abcd1234')), true);
$GLOBALS['MARKET_NOW'] = strtotime('2027-03-14 00:00:00 Asia/Taipei');
throws('隔天 00:00 就過期', fn() => register_user($r['codes'][1], 'nextday', 'abcd1234'), '過期');
unset($GLOBALS['MARKET_NOW']);

finish();
