<?php
// 安裝與帳號管理（命令列執行）。Windows XAMPP：C:\xampp\php\php.exe C:\xampp\stock_data\seed.php …
//   php seed.php                    安裝：建 MySQL 資料庫（config.php 的 db_name）與資料表；還沒有帳號時建立管理員
//                                   （問帳號、密碼；直接按 Enter 用 admin 與隨機密碼）並產生 10 組邀請碼，只顯示這一次
//                                   --invite-days=天數：這 10 組的有效天數（預設 30）
//   php seed.php invite [組數]      再產生邀請碼（預設 1 組，最多 50；--days=天數，預設 30）
//   php seed.php admin 帳號         把帳號設成管理員；帳號不存在就建立（隨機密碼，只顯示一次）
//   php seed.php passwd 帳號        忘記密碼：產生新的隨機密碼（只顯示一次）
//   php seed.php twse               抓證交所全市場收盤（STOCK_DAY_ALL）存進資料庫，給首頁跑馬燈用
//                                   --twse-json=檔案：連不到證交所時，用瀏覽器存下來的 JSON
//   php seed.php --demo             另外建立本機開發用的 demo / demo1234（不要在對外的伺服器上用）
//   php seed.php --reset            刪掉資料庫裡所有資料表重建（會清掉所有資料；要輸入 yes 確認，或加 --yes）
//   --yes                           不問問題，全部用預設值（管理員 admin、隨機密碼）
//   --admin=帳號                    --yes 時管理員用這個帳號
//   --data=資料夾                   config.php 放在這個資料夾（打包免安裝版用，見 tools/make-portable-zip.sh）
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// --data=資料夾：config.php 放在別的地方（打包免安裝版時放進網站資料夾的 data/）
$dir = __DIR__;
foreach ($argv as $a) {
    if (str_starts_with($a, '--data=')) {
        $dir = rtrim(substr($a, 7), '/\\');
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            fwrite(STDERR, "建不了資料夾 $dir\n");
            exit(1);
        }
        $dir = realpath($dir);
    }
}
$configFile = "$dir/config.php";

// 第一次執行：從 config.example.php 複製一份並填入隨機 app_key
if (!is_file($configFile)) {
    $tpl = file_get_contents(__DIR__ . '/config.example.php');
    $key = base64_encode(random_bytes(32));
    file_put_contents($configFile, str_replace("'app_key' => '',", "'app_key' => '$key',", $tpl));
    echo "已建立 config.php（含隨機 app_key）。\n";
}
$config = require $configFile;
if (empty($config['app_key'])) {
    fwrite(STDERR, "config.php 的 app_key 是空的。請填入：" . base64_encode(random_bytes(32)) . "\n");
    exit(1);
}
date_default_timezone_set($config['timezone'] ?? 'Asia/Taipei');
$now = date('Y-m-d H:i:s');

// 之後用網站共用的函式（連線、建帳號；預設自選股、板塊與註冊時一致）
putenv("STOCK_DATA_DIR=$dir");
require dirname(__DIR__) . '/htdocs/stock/api/_bootstrap.php';
require dirname(__DIR__) . '/htdocs/stock/api/_auth.php';

// 建資料庫：先用不帶資料庫名稱的連線 CREATE DATABASE（db() 帶資料庫名稱，資料庫不存在會直接 1049）
$dbName = (string)config('db_name');
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
    fwrite(STDERR, "config.php 的 db_name 只能用英文、數字、底線（最多 64 字）：{$dbName}\n");
    exit(1);
}
try {
    $server = db_connect(false);
} catch (PDOException $e) {
    db_setup_error($e);   // 命令列：印出說明後結束（不印密碼）
}
$server->exec("CREATE DATABASE IF NOT EXISTS `$dbName` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server = null;
$pdo = db();

if (in_array('--reset', $argv, true)) {
    $sure = in_array('--yes', $argv, true);
    if (!$sure && function_exists('stream_isatty') && stream_isatty(STDIN)) {
        echo "會刪掉資料庫「{$dbName}」裡所有的資料表和資料（帳號、委託、K 線全部清空）。確定的話輸入 yes：";
        $sure = trim((string)fgets(STDIN)) === 'yes';
    }
    if (!$sure) {
        fwrite(STDERR, "沒有確認，不重建。（命令列不能互動時加 --yes）\n");
        exit(1);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '``', $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    echo "已刪除資料庫「{$dbName}」裡的舊資料表。\n";
}

run_sql_file($pdo, __DIR__ . '/schema.sql');

require dirname(__DIR__) . '/htdocs/stock/api/_admin.php';
// 輸入不對（帳號格式、組數…）只印訊息，不印 PHP 錯誤堆疊
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, ($e instanceof UserError ? $e->getMessage() : (string)$e) . "\n");
    exit(1);
});

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => !str_starts_with($a, '--')));
$opt = function (string $name, $default) use ($argv) {
    foreach ($argv as $a) {
        if (str_starts_with($a, "--$name=")) {
            return substr($a, strlen($name) + 3);
        }
    }
    return $default;
};
$interactive = !in_array('--yes', $argv, true) && function_exists('stream_isatty') && stream_isatty(STDIN);
$ask = function (string $q, string $default) use ($interactive): string {
    if (!$interactive) {
        return $default;
    }
    echo $q;
    $line = fgets(STDIN);
    return $line === false ? $default : (trim($line) === '' ? $default : trim($line));
};
function print_invites(array $r): void
{
    echo '邀請碼（每組只能用一次，有效到 ' . substr($r['expires_at'], 0, 10) . "）：\n";
    foreach ($r['codes'] as $c) {
        echo "  $c\n";
    }
    echo "註冊網址：http://localhost/stock/register.php?code=邀請碼\n";
}
$days = (int)$opt('invite-days', $opt('days', 30));

switch ($args[0] ?? '') {
    case 'twse':
        // 證交所全市場收盤（首頁跑馬燈用）：線上抓一次，或讀手動存的 JSON（--twse-json=檔案）
        require_once dirname(__DIR__) . '/htdocs/stock/api/_market.php';
        $file = (string)$opt('twse-json', '');
        if ($file !== '') {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                throw new UserError("讀不到 $file");
            }
            $rows = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $raw), true);
            $from = $file;
        } else {
            [$code, $rows] = http_get_json(TWSE_STOCK_DAY_ALL, [], 30);
            if ($code >= 400) {
                throw new UserError("證交所回應 HTTP $code");
            }
            $from = TWSE_STOCK_DAY_ALL;
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UserError('不是證交所 STOCK_DAY_ALL 的 JSON 格式（應該是一個陣列）');
        }
        $parsed = twse_parse_stock_day_all($rows, date('Y-m-d'));
        if (count($parsed) < 100) {
            throw new UserError('證交所資料太少（' . count($parsed) . ' 檔），可能不是完整的 STOCK_DAY_ALL');
        }
        $date = store_stock_day_all($parsed);
        echo "證交所收盤：{$date}，" . count($parsed) . " 檔（來源 {$from}）\n";
        // 產業別（熱力圖的板塊成分股）與開休市表：連得到就順便抓；--twse-json 離線時略過
        if ($file === '') {
            require_once dirname(__DIR__) . '/htdocs/stock/api/_engine.php';
            try {
                [$c2, $rows2] = http_get_json(TWSE_COMPANIES_URL, [], 30);
                if ($c2 < 400 && is_array($rows2)) {
                    echo '上市公司產業別：' . store_industries(twse_parse_industries($rows2)) . " 檔\n";
                }
                [$c3, $rows3] = http_get_json(TWSE_HOLIDAYS_URL, [], 30);
                if ($c3 < 400 && is_array($rows3)) {
                    echo '證交所開休市表：' . store_twse_holidays(twse_parse_holidays($rows3)) . " 個休市日\n";
                }
            } catch (Throwable $e) {
                echo "產業別或開休市表沒抓到：{$e->getMessage()}\n";
            }
        }
        exit(0);
    case 'invite':
        print_invites(admin_create_invites(null, (int)($args[1] ?? 1), $days));
        exit(0);
    case 'admin':
    case 'passwd':
        $name = (string)($args[1] ?? '');
        if ($name === '') {
            fwrite(STDERR, "請加上帳號，例如：php seed.php {$args[0]} teacher\n");
            exit(1);
        }
        $st = $pdo->prepare('SELECT id, username FROM users WHERE username = ?');
        $st->execute([$name]);
        $u = $st->fetch();
        if ($args[0] === 'admin') {
            if ($u) {
                $pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$u['id']]);
                echo "{$u['username']} 已設為管理員。\n";
            } else {
                valid_username($name);
                $password = random_password();
                $id = tx(fn(PDO $p) => create_account($p, $name, $password, null));
                $pdo->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$id]);
                echo "已建立管理員 {$name}，密碼 {$password}（只顯示這一次，登入後可在「設定」改密碼）。\n";
            }
        } else {
            if (!$u) {
                fwrite(STDERR, "找不到帳號 {$name}\n");
                exit(1);
            }
            $password = random_password();
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
            echo "{$u['username']} 的新密碼：{$password}（只顯示這一次，登入後可在「設定」改密碼）。\n";
        }
        exit(0);
    case '':
        break;
    default:
        fwrite(STDERR, "不認得的指令：{$args[0]}（看 seed.php 開頭的說明）\n");
        exit(1);
}

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo '資料庫：' . config('db_host') . ':' . (int)config('db_port') . " / {$dbName}\n資料表（" . count($tables) . "）：" . implode(', ', $tables) . "\n";

// 產業別（證交所產業代碼）
$sectors = [
    '01' => '水泥工業', '02' => '食品工業', '03' => '塑膠工業', '04' => '紡織纖維', '05' => '電機機械',
    '06' => '電器電纜', '08' => '玻璃陶瓷', '09' => '造紙工業', '10' => '鋼鐵工業', '11' => '橡膠工業',
    '12' => '汽車工業', '14' => '建材營造', '15' => '航運業', '16' => '觀光餐旅', '17' => '金融保險',
    '18' => '貿易百貨', '20' => '其他', '21' => '化學工業', '22' => '生技醫療業', '23' => '油電燃氣業',
    '24' => '半導體業', '25' => '電腦及週邊設備業', '26' => '光電業', '27' => '通信網路業',
    '28' => '電子零組件業', '29' => '電子通路業', '30' => '資訊服務業', '31' => '其他電子業',
    '32' => '文化創意業', '33' => '農業科技業', '34' => '電子商務', '35' => '綠能環保',
    '36' => '數位雲端', '37' => '運動休閒', '38' => '居家生活',
];
$ins = $pdo->prepare('INSERT INTO sectors (code, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE code = code');
foreach ($sectors as $code => $name) {
    $ins->execute([(string)$code, $name]);
}

// 常見股票（富果 /intraday/tickers 每天會更新完整清單；這裡先放幾檔讓模擬行情可用）
$syms = [
    ['2330', '台積電', '24', 'EQUITY'], ['2317', '鴻海', '28', 'EQUITY'], ['2454', '聯發科', '24', 'EQUITY'],
    ['2308', '台達電', '28', 'EQUITY'], ['2412', '中華電', '27', 'EQUITY'], ['2881', '富邦金', '17', 'EQUITY'],
    ['2882', '國泰金', '17', 'EQUITY'], ['2603', '長榮', '15', 'EQUITY'], ['2002', '中鋼', '10', 'EQUITY'],
    ['0050', '元大台灣50', '00', 'ETF'], ['0056', '元大高股息', '00', 'ETF'], ['00878', '國泰永續高股息', '00', 'ETF'],
];
$ins = $pdo->prepare('INSERT INTO symbols (symbol, name, market, industry_code, type, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE symbol = symbol');
foreach ($syms as [$s, $n, $ind, $type]) {
    $ins->execute([$s, $n, 'TSE', $ind, $type, $now]);
}

function seed_account(string $username, string $password): bool
{
    return tx(function (PDO $pdo) use ($username, $password) {
        if (username_taken($pdo, $username)) {
            return false;
        }
        create_account($pdo, $username, $password, null);
        return true;
    });
}

$cash = number_format((int)$config['initial_cash']);
$firstInstall = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
if ($firstInstall) {
    // 第一個帳號是管理員（老師）。密碼不寫死：自己輸入，或直接按 Enter 產生隨機密碼
    echo "\n建立管理員帳號（老師用；能看使用者、產生與停用邀請碼）\n";
    while (true) {
        $adminName = $ask('管理員帳號（英文、數字、底線 3–20 字，直接按 Enter 用 admin）：', (string)$opt('admin', 'admin'));
        try {
            valid_username($adminName);
            break;
        } catch (UserError $e) {
            echo $e->getMessage() . "\n";
            if (!$interactive) {
                exit(1);
            }
        }
    }
    while (true) {
        $typed = $ask('管理員密碼（至少 8 個字元，會顯示在畫面上；直接按 Enter 自動產生）：', '');
        try {
            $password = $typed === '' ? random_password() : valid_password($typed);
            break;
        } catch (UserError $e) {
            echo $e->getMessage() . "\n";
        }
    }
    seed_account($adminName, $password);
    $pdo->prepare('UPDATE users SET is_admin = 1 WHERE username = ?')->execute([$adminName]);
    echo $typed === ''
        ? "已建立管理員 {$adminName}，密碼 {$password}（只顯示這一次，請記下來；登入後可在「設定」改密碼）。\n"
        : "已建立管理員 {$adminName}（密碼是你剛才輸入的）。\n";
    echo "初始模擬資金 {$cash} 元。\n\n";
    print_invites(admin_create_invites(null, 10, $days));
} elseif ((int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn() === 0) {
    // 舊版安裝：seed.php 建的 admin 沒有管理員旗標，補上
    $n = $pdo->exec("UPDATE users SET is_admin = 1 WHERE username = 'admin'");
    echo $n ? "已把 admin 設為管理員。\n" : "目前沒有管理員。用 php seed.php admin 帳號 設定一個。\n";
}
if (in_array('--demo', $argv, true)) {
    echo seed_account('demo', 'demo1234')
        ? "已建立開發用帳號 demo / demo1234（只在自己電腦上用，不要放到對外的伺服器）。\n"
        : "帳號 demo 已存在，略過。\n";
}
if (!$firstInstall) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM invite_codes WHERE used_by IS NULL AND disabled_at IS NULL AND expires_at > ?');
    $st->execute([$now]);
    $open = (int)$st->fetchColumn();
    echo "目前還有 {$open} 組未使用的邀請碼（管理員登入後在「管理」頁看；或 php seed.php invite 10 再產生）。\n";
}
echo "\n完成。接著開一個命令列視窗執行 worker：php " . __DIR__ . DIRECTORY_SEPARATOR . "worker.php\n";
