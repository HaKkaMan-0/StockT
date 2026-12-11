<?php
// 建立資料庫與帳號（命令列執行）
//   php seed.php                    建庫 + 建立測試帳號 demo / demo1234
//   php seed.php 帳號 密碼           另外新增一個帳號
// Windows XAMPP：C:\xampp\php\php.exe C:\xampp\stock_data\seed.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dir = __DIR__;
$configFile = is_file("$dir/config.php") ? "$dir/config.php" : "$dir/config.example.php";
$config = require $configFile;
if ($configFile !== "$dir/config.php") {
    fwrite(STDERR, "提醒：找不到 config.php，暫時使用 config.example.php。請複製一份成 config.php。\n");
}

$pdo = new PDO('sqlite:' . $config['db_path'], null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA journal_mode = WAL;');
$pdo->exec('PRAGMA foreign_keys = ON;');
$pdo->exec(file_get_contents("$dir/schema.sql"));

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
echo "資料庫：{$config['db_path']}\n資料表：" . implode(', ', $tables) . "\n";

$username = $argv[1] ?? 'demo';
$password = $argv[2] ?? 'demo1234';

$exists = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$exists->execute([$username]);
if ($exists->fetchColumn()) {
    echo "帳號 {$username} 已存在，略過。\n";
    exit(0);
}

$pdo->beginTransaction();
$pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')
    ->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
$uid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO settings (user_id) VALUES (?)')->execute([$uid]);
$cash = (int)$config['initial_cash'];
$pdo->prepare('INSERT INTO accounts (user_id, initial_cash, cash) VALUES (?, ?, ?)')->execute([$uid, $cash, $cash]);
$wl = $pdo->prepare('INSERT INTO watchlist (user_id, symbol, sort) VALUES (?, ?, ?)');
foreach (['2330', '2317', '2454', '0050'] as $i => $sym) {
    $wl->execute([$uid, $sym, $i]);
}
$pdo->commit();

echo "已建立帳號 {$username}（密碼 {$password}），初始資金 " . number_format($cash) . " 元。\n";
