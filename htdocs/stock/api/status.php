<?php
// GET api/status.php：儀表板 d-status（時段、休市、行情程式、最新報價、額度、實測一輪、代表股涵蓋；tech-spec 1.8）
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_dashboard.php';

$uid = api_init();
require_method('GET');
json_ok(status_payload($uid));
