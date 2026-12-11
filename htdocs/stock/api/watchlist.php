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
            $st = $pdo->prepare('SELECT COUNT(*) FROM watchlist WHERE user_id = ?');
            $st->execute([$uid]);
            if ((int)$st->fetchColumn() >= WATCHLIST_MAX) {
                throw new UserError('自選股最多 ' . WATCHLIST_MAX . ' 檔');
            }
            $pdo->prepare('INSERT OR IGNORE INTO watchlist (user_id, symbol, sort, added_at)
                           VALUES (?, ?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM watchlist WHERE user_id = ?), ?)')
                ->execute([$uid, $symbol, $uid, now_local()]);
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
