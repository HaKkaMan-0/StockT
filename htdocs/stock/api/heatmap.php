<?php
// GET api/heatmap.php?mode=auto|live|eod&sectors=代碼,…|all&scope=reps|all&size=prev_value|equal&top=0～200&date=YYYY-MM-DD&summary=1
// 板塊熱力圖（docs/dashboard/tech-spec.md 2.6、2.9.3）。只讀本機資料庫，不呼叫富果、證交所，不登記報價需求。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_dashboard.php';

$uid = api_init();
require_method('GET');
json_ok(heatmap_payload($uid, $_GET));
