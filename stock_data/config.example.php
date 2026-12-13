<?php
// 由 seed.php 自動複製成 config.php 並填好 app_key。config.php 已列在 .gitignore，不會進 Git。
return [
    // 加密每個人富果金鑰用的金鑰（base64 的 32 bytes）。弄丟了，大家要重新輸入富果金鑰。
    'app_key' => '',

    // 沒填富果金鑰的使用者是否改用模擬行情（開發、報告截圖用）
    'allow_mock' => true,

    // 日 K 來源：auto（有富果金鑰的人用證交所盤後資料，模擬行情用模擬日 K）/ twse / mock
    'daily_source' => 'auto',

    'db_path' => __DIR__ . '/app.sqlite',
    'timezone' => 'Asia/Taipei',
    'initial_cash' => 1000000,

    // 每人每分鐘最多呼叫富果 REST 幾次（免費方案上限 60，留一點餘裕）
    'fugle_rate_limit' => 55,

    // 邀請碼：有效天數、每人最多同時有幾組未使用的
    'invite_days' => 7,
    'invite_max_open' => 5,

    // Windows：PHP 找不到系統 CA 憑證時填憑證檔路徑，例如 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'。
    // 同時用在 curl（富果 REST、證交所）與 WebSocket（富果即時推送）。
    'ca_file' => '',

    // 國定休市日（不收單、不撮合）。每年依證交所公告更新。
    'holidays' => [
        // '2027-01-01',
    ],

    // true：任何時間都當作交易時段，隨時能模擬下單（展示、老師批改用；免安裝版預設 true）
    // false：只有台股交易時間（平日 9:00–13:30，見 holidays）能下單、撮合
    'force_market_open' => false,
];
