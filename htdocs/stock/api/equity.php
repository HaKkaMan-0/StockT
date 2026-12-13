<?php
// GET api/equity.php?range=1w|1m|3m|all：儀表板 d-equity 資產走勢（tech-spec 1.2；快照表 equity_snapshots）
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_dashboard.php';

$uid = api_init();
require_method('GET');
$range = $_GET['range'] ?? '1m';
json_ok(equity_payload($uid, is_string($range) ? $range : ''));
