<?php
// GET  api/settings.php                                   手續費設定
// POST api/settings.php {action:save, fee_discount, fee_min}
// POST api/settings.php {action:reset_account}            清空委託、成交、持倉，現金回到初始資金
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_trade.php';

$uid = api_init();
$method = require_method('GET', 'POST');
$pdo = db();

if ($method === 'POST') {
    $in = input();
    $action = $in['action'] ?? '';
    if ($action === 'save') {
        $discount = filter_var($in['fee_discount'] ?? null, FILTER_VALIDATE_FLOAT);
        $min = filter_var($in['fee_min'] ?? null, FILTER_VALIDATE_INT);
        if ($discount === false || $discount <= 0 || $discount > 1) {
            throw new UserError('手續費折扣要介於 0 到 1 之間（例如 6 折填 0.6）');
        }
        if ($min === false || $min < 0 || $min > 1000) {
            throw new UserError('最低手續費要介於 0 到 1000 元');
        }
        $pdo->prepare('INSERT INTO settings (user_id, fee_discount, fee_min) VALUES (?, ?, ?)
                       ON CONFLICT(user_id) DO UPDATE SET fee_discount = excluded.fee_discount, fee_min = excluded.fee_min')
            ->execute([$uid, $discount, $min]);
    } elseif ($action === 'reset_account') {
        tx(function (PDO $pdo) use ($uid) {
            $pdo->prepare('DELETE FROM fills WHERE user_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM orders WHERE user_id = ?')->execute([$uid]);
            $pdo->prepare('DELETE FROM positions WHERE user_id = ?')->execute([$uid]);
            $pdo->prepare('UPDATE accounts SET cash = initial_cash, reserved = 0 WHERE user_id = ?')->execute([$uid]);
        });
    } else {
        throw new UserError('未知的 action');
    }
}

json_ok(user_settings($pdo, $uid));
