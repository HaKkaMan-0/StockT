<?php
// GET  api/memos.php?date=2026-12-11&symbol=2330   讀交易筆記（參數皆可省略）
// POST api/memos.php {action:create, date, symbol, mood, plan, body}
// POST api/memos.php {action:update, id, ...同上}
// POST api/memos.php {action:delete, id}
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

$uid = api_init();
$method = require_method('GET', 'POST');
$pdo = db();

if ($method === 'GET') {
    $where = ['user_id = ?'];
    $args = [$uid];
    if (!empty($_GET['date'])) {
        $where[] = 'date = ?';
        $args[] = valid_date($_GET['date']);
    }
    if (!empty($_GET['symbol'])) {
        $where[] = 'symbol = ?';
        $args[] = valid_symbol($_GET['symbol']);
    }
    $st = $pdo->prepare('SELECT * FROM memos WHERE ' . implode(' AND ', $where) . ' ORDER BY date DESC, id DESC LIMIT 200');
    $st->execute($args);
    json_ok($st->fetchAll());
}

function valid_date($d): string
{
    $d = (string)$d;
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    if (!$dt || $dt->format('Y-m-d') !== $d) {
        throw new UserError('日期格式必須是 YYYY-MM-DD');
    }
    return $d;
}

function memo_fields(array $in): array
{
    $text = function (string $key, int $max) use ($in) {
        $v = trim((string)($in[$key] ?? ''));
        if (mb_strlen($v) > $max) {
            throw new UserError("{$key} 最多 {$max} 字");
        }
        return $v === '' ? null : $v;
    };
    $symbol = trim((string)($in['symbol'] ?? ''));
    $f = [
        'date' => valid_date($in['date'] ?? ''),
        'symbol' => $symbol === '' ? null : valid_symbol($symbol),
        'mood' => $text('mood', 30),
        'plan' => $text('plan', 2000),
        'body' => $text('body', 10000),
    ];
    if ($f['plan'] === null && $f['body'] === null) {
        throw new UserError('交易計畫或內容至少要填一項');
    }
    return $f;
}

function memo_id(array $in): int
{
    $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new UserError('id 不正確');
    }
    return $id;
}

$in = input();
$action = $in['action'] ?? '';

if ($action === 'create') {
    $f = memo_fields($in);
    $pdo->prepare('INSERT INTO memos (user_id, date, symbol, mood, plan, body, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $f['date'], $f['symbol'], $f['mood'], $f['plan'], $f['body'], now_local()]);
    $id = (int)$pdo->lastInsertId();
} elseif ($action === 'update') {
    $id = memo_id($in);
    $f = memo_fields($in);
    $st = $pdo->prepare('UPDATE memos SET date = ?, symbol = ?, mood = ?, plan = ?, body = ? WHERE id = ? AND user_id = ?');
    $st->execute([$f['date'], $f['symbol'], $f['mood'], $f['plan'], $f['body'], $id, $uid]);
    if ($st->rowCount() === 0) {
        throw new UserError('找不到這篇筆記');
    }
} elseif ($action === 'delete') {
    $id = memo_id($in);
    $st = $pdo->prepare('DELETE FROM memos WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    if ($st->rowCount() === 0) {
        throw new UserError('找不到這篇筆記');
    }
    json_ok(['deleted' => $id]);
} else {
    throw new UserError('未知的 action');
}

$st = $pdo->prepare('SELECT * FROM memos WHERE id = ?');
$st->execute([$id]);
json_ok($st->fetch());
