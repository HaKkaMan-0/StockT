<?php
// GET  api/watchlist.php                              自選股（代號、名稱、排序）
// POST api/watchlist.php {action:add, symbol} / {action:remove, symbol} / {action:reorder, symbols:[...]}
// 報價另外用 quote.php?symbols= 讀，只有畫面上有自選股模組時才會抓。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

const WATCHLIST_MAX = 50;

$uid = api_init();
$method = require_method('GET', 'POST');
$pdo = db();

if ($method === 'POST') {
    $in = input();
    switch ($in['action'] ?? '') {
        case 'add':
            $symbol = valid_symbol($in['symbol'] ?? '');
            // MySQL 不允許 INSERT 的 VALUES 子查詢讀同一張表（1093）：上限檢查、取排序、新增放在同一個交易
            tx(function (PDO $pdo) use ($uid, $symbol) {
                $st = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(MAX(sort), -1) + 1 AS next, SUM(symbol = ?) AS has FROM watchlist WHERE user_id = ?');
                $st->execute([$symbol, $uid]);
                $r = $st->fetch();
                if ((int)$r['has'] > 0) {
                    return;   // 已經在清單裡：不報錯，排序不變
                }
                if ((int)$r['n'] >= WATCHLIST_MAX) {
                    throw new UserError('自選股最多 ' . WATCHLIST_MAX . ' 檔');
                }
                $pdo->prepare('INSERT INTO watchlist (user_id, symbol, sort, added_at) VALUES (?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE symbol = symbol')
                    ->execute([$uid, $symbol, (int)$r['next'], now_local()]);
            });
            break;
        case 'remove':
            $pdo->prepare('DELETE FROM watchlist WHERE user_id = ? AND symbol = ?')->execute([$uid, valid_symbol($in['symbol'] ?? '')]);
            break;
        case 'reorder':
            if (!is_array($in['symbols'] ?? null)) {
                throw new UserError('symbols 必須是陣列');
            }
            tx(function (PDO $pdo) use ($uid, $in) {
                $up = $pdo->prepare('UPDATE watchlist SET sort = ? WHERE user_id = ? AND symbol = ?');
                foreach (array_values($in['symbols']) as $i => $s) {
                    $up->execute([$i, $uid, valid_symbol($s)]);
                }
            });
            break;
        default:
            throw new UserError('未知的 action');
    }
}

$st = $pdo->prepare('SELECT w.symbol, COALESCE(s.name, w.symbol) AS name FROM watchlist w LEFT JOIN symbols s ON s.symbol = w.symbol
                     WHERE w.user_id = ? ORDER BY w.sort, w.added_at');
$st->execute([$uid]);
json_ok($st->fetchAll());
