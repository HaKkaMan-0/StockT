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
throws('邀請碼不能用兩次', fn() => register_user($inv['code'], 'friend_2', 'abcd1234'), '已使用');
$inv2 = create_invite(1);
throws('帳號重複', fn() => register_user($inv2['code'], 'friend_1', 'abcd1234'), '已經有人用');
check('失敗時邀請碼不會被用掉', $pdo->query("SELECT used_by FROM invite_codes WHERE code = '{$inv2['code']}'")->fetchColumn(), null);
throws('密碼太短', fn() => register_user($inv2['code'], 'friend_3', 'short'), '8 到 72');
throws('帳號有特殊字元', fn() => register_user($inv2['code'], 'a b', 'abcd1234'), '英文字母');
$pdo->exec("UPDATE invite_codes SET expires_at = '2000-01-01 00:00:00' WHERE code = '{$inv2['code']}'");
throws('過期邀請碼', fn() => register_user($inv2['code'], 'friend_4', 'abcd1234'), '過期');
for ($i = 0; $i < 5; $i++) create_invite(1); // 前兩組一組已用、一組過期，不算
throws('未使用的邀請碼最多 5 組', fn() => create_invite(1), '最多');

finish();
