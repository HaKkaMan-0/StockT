<?php
// GET    api/layout.php?device=desktop|mobile   自訂版面（沒有就回預設，is_default = true）
// POST   api/layout.php {device, items:[{id,x,y,w,h,(opts)}]}   存檔（伺服器驗證）
// DELETE api/layout.php?device=desktop          重設 = 刪掉自訂，回到預設
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_layout.php';

$uid = api_init();
$method = require_method('GET', 'POST', 'DELETE');
$device = $method === 'POST' ? (input()['device'] ?? '') : ($_GET['device'] ?? '');
if (!in_array($device, ['desktop', 'mobile'], true)) {
    throw new UserError('device 只能是 desktop 或 mobile');
}
if ($method === 'POST') {
    save_layout($uid, $device, input()['items'] ?? null);
} elseif ($method === 'DELETE') {
    db()->prepare('DELETE FROM user_layouts WHERE user_id = ? AND device = ?')->execute([$uid, $device]);
}
$l = load_layout($uid, $device);
json_ok([
    'device' => $device,
    'grid' => default_layout()['grid'][$device],
    'items' => $l['items'],
    'is_default' => $l['is_default'],
    'modules' => array_map(fn($m) => ['minW' => $m[0], 'minH' => $m[1]], LAYOUT_MODULES),
]);
