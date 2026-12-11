<?php
// 複製成 config.php 再修改。config.php 已列在 .gitignore，不會進 Git。
return [
    // 富果 MarketData 金鑰。只在伺服器端使用，不要提交到 Git。
    'fugle_api_key' => '',

    // 行情來源：
    //   'auto'  有金鑰就用富果，沒有就用模擬行情（預設）
    //   'fugle' 一定用富果
    //   'mock'  一定用模擬行情（不需網路，方便開發與報告截圖）
    'market_source' => 'auto',

    // 日 K 來源：
    //   'auto'  模擬行情時用模擬日 K，否則用證交所盤後資料（預設）
    //   'twse'  證交所盤後（只有上市股票；網站資料僅供自己使用，不要轉給別人）
    //   'fugle' 富果歷史 K 線
    //   'mock'  模擬
    'daily_source' => 'auto',

    'db_path' => __DIR__ . '/app.sqlite',
    'timezone' => 'Asia/Taipei',
    'initial_cash' => 1000000,

    // 每分鐘最多呼叫富果幾次（免費方案上限 60，留一點餘裕）
    'fugle_rate_limit' => 55,

    // 只給測試與展示用：true 時不管時間都當作交易時段，可以在晚上測試撮合。
    'force_market_open' => false,
];
