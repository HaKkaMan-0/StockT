<?php
// 管理員、邀請碼停用、變更密碼：php tests/admin_test.php
declare(strict_types=1);
require __DIR__ . '/_setup.php';
require __DIR__ . '/../htdocs/stock/api/_auth.php';
require __DIR__ . '/../htdocs/stock/api/_admin.php';

$pdo = db();
$admin = tx(fn(PDO $p) => create_account($p, 'teacher', 'Teacher123', null));
$pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$admin]);

echo "管理員\n";
check('teacher 是管理員', is_admin($admin), true);

echo "產生邀請碼\n";
$r = admin_create_invites($admin, 10, 30);
check('一次 10 組、不重複', count(array_unique($r['codes'])), 10);
check('10 碼大寫英數', (bool)preg_match('/^[0-9A-F]{10}$/', $r['codes'][0]), true);
throws('一次超過 50 組不行', fn() => admin_create_invites($admin, 51, 30), '1 到 50');
throws('0 天不行', fn() => admin_create_invites($admin, 1, 0), '有效天數');
$byInstaller = admin_create_invites(null, 1, 7);
check('安裝程式產生的沒有產生者', array_column(admin_invites(), 'created_by_name', 'code')[$byInstaller['codes'][0]], null);

echo "停用\n";
admin_disable_invite(strtolower($r['codes'][0]));
$st = array_column(admin_invites(), 'status', 'code');
check('狀態變已停用', $st[$r['codes'][0]], 'disabled');
throws('停用的碼不能註冊', fn() => register_user($r['codes'][0], 'stu1', 'student123'), '已停用');
throws('不能重複停用', fn() => admin_disable_invite($r['codes'][0]), '已停用');
$stu = register_user($r['codes'][1], 'stu1', 'student123');
check('好的碼可以註冊，邀請人是管理員', (int)$pdo->query("SELECT invited_by FROM users WHERE id = $stu")->fetchColumn(), $admin);
check('學生不是管理員', is_admin($stu), false);
throws('用過的碼不能停用', fn() => admin_disable_invite($r['codes'][1]), '用掉');
check('狀態變已使用', array_column(admin_invites(), 'status', 'code')[$r['codes'][1]], 'used');

echo "使用者清單不含密碼、金鑰\n";
$pdo->prepare('UPDATE users SET fugle_key_enc = ? WHERE id = ?')->execute([encrypt_secret('SECRET-KEY'), $stu]);
$users = admin_users();
check('兩個人', count($users), 2);
check('沒有密碼、金鑰欄位', array_intersect(array_keys($users[0]), ['password_hash', 'fugle_key_enc']), []);
check('只標示有填金鑰', array_column($users, 'has_key', 'username'), ['teacher' => 0, 'stu1' => 1]);

echo "變更密碼\n";
throws('目前密碼錯不能改', fn() => change_password($stu, 'wrongpass', 'newpass123'), '目前的密碼不對');
throws('新密碼太短不行', fn() => change_password($stu, 'student123', 'short'), '8 到 72');
change_password($stu, 'student123', 'newpass123');
$hash = (string)$pdo->query("SELECT password_hash FROM users WHERE id = $stu")->fetchColumn();
check('新密碼可登入、舊的不行', [password_verify('newpass123', $hash), password_verify('student123', $hash)], [true, false]);
check('隨機密碼 12 字、不重複', [strlen(random_password()), random_password() !== random_password()], [12, true]);

echo "一般使用者產生邀請碼：停用的不算在上限裡\n";
for ($i = 0; $i < (int)config('invite_max_open'); $i++) {
    $last = create_invite($stu);
}
throws('滿了不能再產生', fn() => create_invite($stu), '最多');
admin_disable_invite($last['code']);
check('停用一組後可以再產生', isset(create_invite($stu)['code']), true);

finish();
