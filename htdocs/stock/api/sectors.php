<?php
// GET api/sectors.php?q=：熱力圖 h-search 產業搜尋（tech-spec 2.9.2）。比對在 PHP 裡做，使用者輸入不進 SQL。
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/_dashboard.php';

$uid = api_init();
require_method('GET');
json_ok(sector_search($uid, $_GET['q'] ?? null));
