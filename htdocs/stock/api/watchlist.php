<?php
// GET  api/watchlist.php                           列出自選股（附上快取中的最新價，不另外呼叫行情）
// POST api/watchlist.php {action:add, symbol}      新增
// POST api/watchlist.php {action:remove, symbol}   刪除
// POST api/watchlist.php {action:reorder, symbols:[...]} 依陣列順序重排
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_market.php';

const WATCHLIST_MAX = 50;

$uid = api_init();
$method = require_method('GET', 'POST');
$pdo = db();

function list_watchlist(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT symbol, sort FROM watchlist WHERE user_id = ? ORDER BY sort, id');
    $st->execute([$uid]);
    $rows = [];
    foreach ($st->fetchAll() as $r) {
        $c = cache_get_any($r['symbol'])['payload'] ?? null;
        $rows[] = [
            'symbol' => $r['symbol'],
            'name' => $c['name'] ?? null,
            'last' => $c['last'] ?? null,
            'change' => $c['change'] ?? null,
            'change_pct' => $c['change_pct'] ?? null,
        ];
    }
    return $rows;
}

if ($method === 'POST') {
    $in = input();
    $action = $in['action'] ?? '';
    if ($action === 'add') {
        $symbol = valid_symbol($in['symbol'] ?? '');
        $st = $pdo->prepare('SELECT COUNT(*) FROM watchlist WHERE user_id = ?');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= WATCHLIST_MAX) {
            throw new UserError('自選股最多 ' . WATCHLIST_MAX . ' 檔');
        }
        get_quote($symbol); // 順便確認代號存在，並把名稱放進快取
        $pdo->prepare('INSERT OR IGNORE INTO watchlist (user_id, symbol, sort)
                       VALUES (?, ?, (SELECT COALESCE(MAX(sort), -1) + 1 FROM watchlist WHERE user_id = ?))')
            ->execute([$uid, $symbol, $uid]);
    } elseif ($action === 'remove') {
        $symbol = valid_symbol($in['symbol'] ?? '');
        $pdo->prepare('DELETE FROM watchlist WHERE user_id = ? AND symbol = ?')->execute([$uid, $symbol]);
    } elseif ($action === 'reorder') {
        $symbols = $in['symbols'] ?? null;
        if (!is_array($symbols)) {
            throw new UserError('symbols 必須是陣列');
        }
        tx(function (PDO $pdo) use ($uid, $symbols) {
            $up = $pdo->prepare('UPDATE watchlist SET sort = ? WHERE user_id = ? AND symbol = ?');
            foreach (array_values($symbols) as $i => $s) {
                $up->execute([$i, $uid, valid_symbol($s)]);
            }
        });
    } else {
        throw new UserError('未知的 action');
    }
}

json_ok(list_watchlist($pdo, $uid));
