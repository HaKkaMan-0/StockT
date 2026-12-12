<?php
// GET  api/drawings.php?symbol=2330                             這檔的圖形
// POST api/drawings.php {action:create, symbol, name, points}   新增（points：[{timestamp 毫秒, value}]）
// POST api/drawings.php {action:update, id, points}             移動後更新
// POST api/drawings.php {action:delete, id}                     刪除
// POST api/drawings.php {action:clear, symbol}                  清除這檔全部
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_drawings.php';

$uid = api_init();
$method = require_method('GET', 'POST');

if ($method === 'GET') {
    json_ok(list_drawings($uid, valid_symbol($_GET['symbol'] ?? '')));
}
$in = input();
$id = fn() => filter_var($in['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: throw new UserError('id 不正確');
switch ($in['action'] ?? '') {
    case 'create':
        json_ok(create_drawing($uid, valid_symbol($in['symbol'] ?? ''), (string)($in['name'] ?? ''), $in['points'] ?? null));
    case 'update':
        json_ok(update_drawing($uid, $id(), $in['points'] ?? null));
    case 'delete':
        delete_drawing($uid, $id());
        json_ok(['deleted' => true]);
    case 'clear':
        json_ok(['deleted' => clear_drawings($uid, valid_symbol($in['symbol'] ?? ''))]);
    default:
        throw new UserError('未知的 action');
}
