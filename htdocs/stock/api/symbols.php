<?php
// GET api/symbols.php?q=：儀表板 d-shortcut 代號／名稱搜尋（tech-spec 1.9），最多 6 筆。只讀 symbols 表。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_dashboard.php';

$uid = api_init();
require_method('GET');
json_ok(symbol_search($_GET['q'] ?? ''));
