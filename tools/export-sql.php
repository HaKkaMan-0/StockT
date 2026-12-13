<?php
// 把一個 StockT 資料庫匯出成 phpMyAdmin 可以直接匯入的 stockt.sql（打包免安裝版用，見 tools/make-portable-zip.sh）。
//
//   php tools/export-sql.php --data=資料夾 --db-name=名稱 --build-id=ID --out=檔案
//     --data       來源資料庫的 config.php 所在資料夾（打包時是暫存資料庫）
//     --db-name    匯出檔要建立的資料庫名稱（CREATE DATABASE、USE）
//     --build-id   打包標記，寫在檔案「最後一句」（匯入中途中斷就沒有標記，網站會顯示「資料庫和這份網站對不上」）
//   php tools/export-sql.php --data=資料夾 --verify --login=帳號
//     驗證：以 stockt_verify_<隨機> 匯出一份、逐句匯入、比對每張表每一列（含浮點數）、
//     帳號用環境變數 STOCKT_VERIFY_PASS 的密碼 password_verify、邀請碼查得到、打包標記相符，最後 DROP。
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$opt = function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $a) {
        if (str_starts_with($a, "--$name=")) {
            return substr($a, strlen($name) + 3);
        }
    }
    return $default;
};
$data = $opt('data');
if ($data === null || !is_file("$data/config.php")) {
    fwrite(STDERR, "請用 --data= 指定 config.php 所在的資料夾\n");
    exit(1);
}
putenv('STOCK_DATA_DIR=' . realpath($data));
require dirname(__DIR__) . '/htdocs/stock/api/_bootstrap.php';
date_default_timezone_set((string)config('timezone'));

const BUILD_KEY = 'stockt_build';
const ROWS_PER_INSERT = 200;

/** 一個值寫成 SQL：字串用 quote()、NULL、整數直接寫、浮點數用 var_export（(string) 只保留 14 位，avg_cost 會失真） */
function sql_value(PDO $pdo, $v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_int($v)) {
        return (string)$v;
    }
    if (is_float($v)) {
        if (!is_finite($v)) {
            throw new RuntimeException('資料庫裡有不是有限數的浮點數');
        }
        return var_export($v, true);
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    return $pdo->quote((string)$v);
}

/** 依 schema.sql 的順序列出資料表 */
function schema_tables(string $schema): array
{
    preg_match_all('/^CREATE TABLE IF NOT EXISTS (\w+)/m', $schema, $m);
    return $m[1];
}

function primary_key(PDO $pdo, string $table): array
{
    $cols = [];
    foreach ($pdo->query("SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'")->fetchAll() as $r) {
        $cols[(int)$r['Seq_in_index']] = $r['Column_name'];
    }
    ksort($cols);
    return array_values($cols);
}

/** 匯出成字串陣列（一行一個元素），寫進 $out。回傳 [資料列數, 收盤日期] */
function export_sql(PDO $pdo, string $dbName, string $buildId, string $out): array
{
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
        throw new RuntimeException("資料庫名稱只能用英文、數字、底線：$dbName");
    }
    if (!preg_match('/^[A-Za-z0-9]{8,64}$/', $buildId)) {
        throw new RuntimeException('build id 格式不對');
    }
    $schema = file_get_contents(dirname(__DIR__) . '/stock_data/schema.sql');
    $tkdate = (string)($pdo->query('SELECT MAX(date) FROM daily_value')->fetchColumn() ?: '無');
    $fh = fopen($out, 'wb');
    $w = function (string $line) use ($fh) {
        fwrite($fh, $line . "\n");
    };
    $w('-- StockT 資料庫（打包時間 ' . date('Y-m-d H:i:s') . "，證交所收盤日期 {$tkdate}）");
    $w("-- 在 phpMyAdmin 按「匯入」選這個檔案即可，會建立資料庫 `{$dbName}`");
    $w('SET NAMES utf8mb4;');
    $w("SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'NO_BACKSLASH_ESCAPES', '');");   // 字串用反斜線跳脫
    $w('SET FOREIGN_KEY_CHECKS = 0;');
    $w("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    $w("USE `{$dbName}`;");
    $w('');
    // schema.sql（從第一個分隔線開始，略過檔頭說明）。CREATE TABLE 不帶 IF NOT EXISTS：重複匯入會明確報 #1050
    $body = substr($schema, strpos($schema, '-- ----'));
    $w(rtrim(str_replace('CREATE TABLE IF NOT EXISTS ', 'CREATE TABLE ', $body)));
    $w('');
    $rows = 0;
    foreach (schema_tables($schema) as $t) {
        $pk = primary_key($pdo, $t);
        $order = $pk ? ' ORDER BY ' . implode(', ', array_map(fn($c) => "`$c`", $pk)) : '';
        $where = $t === 'app_state' ? " WHERE `key` <> '" . BUILD_KEY . "'" : '';
        $st = $pdo->query("SELECT * FROM `$t`{$where}{$order}");
        $batch = [];
        $cols = null;
        $flush = function () use (&$batch, &$cols, $t, $w) {
            if (!$batch) {
                return;
            }
            $w("INSERT INTO `$t` (" . implode(', ', array_map(fn($c) => "`$c`", $cols)) . ') VALUES');
            $w(implode(",\n", $batch) . ';');
            $batch = [];
        };
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $cols ??= array_keys($r);
            $batch[] = '(' . implode(', ', array_map(fn($v) => sql_value($pdo, $v), array_values($r))) . ')';
            $rows++;
            if (count($batch) >= ROWS_PER_INSERT) {
                $flush();
            }
        }
        $flush();
    }
    $w('');
    $w('SET FOREIGN_KEY_CHECKS = 1;');
    $w('-- 最後一句：打包標記（網站用來確認資料庫完整匯入、而且是這份網站附的版本）');
    fwrite($fh, "REPLACE INTO app_state (`key`, value, updated_at) VALUES ('" . BUILD_KEY . "', '{$buildId}', " . time() . ");\n");
    fclose($fh);
    return [$rows, $tkdate];
}

function table_dump(PDO $pdo, string $t): array
{
    $pk = primary_key($pdo, $t);
    $order = $pk ? ' ORDER BY ' . implode(', ', array_map(fn($c) => "`$c`", $pk)) : '';
    $where = $t === 'app_state' ? " WHERE `key` <> '" . BUILD_KEY . "'" : '';
    return $pdo->query("SELECT * FROM `$t`{$where}{$order}")->fetchAll(PDO::FETCH_ASSOC);
}

$pdo = db();
if (in_array('--verify', $argv, true)) {
    $login = (string)$opt('login', '');
    $pass = (string)getenv('STOCKT_VERIFY_PASS');
    $vname = 'stockt_verify_' . bin2hex(random_bytes(4));
    $vbuild = bin2hex(random_bytes(8));
    $tmp = tempnam(sys_get_temp_dir(), 'stockt_verify_');
    $server = db_connect(false);
    $fail = function (string $msg) use ($server, $vname, $tmp) {
        $server->exec("DROP DATABASE IF EXISTS `$vname`");
        @unlink($tmp);
        fwrite(STDERR, "驗證失敗：$msg\n");
        exit(1);
    };
    try {
        [$rows] = export_sql($pdo, $vname, $vbuild, $tmp);
        run_sql_file($server, $tmp);        // 和 phpMyAdmin 一樣：照檔案裡的 CREATE DATABASE、USE 建立
        $server->exec("USE `$vname`");
        $schema = file_get_contents(dirname(__DIR__) . '/stock_data/schema.sql');
        foreach (schema_tables($schema) as $t) {
            if (table_dump($pdo, $t) !== table_dump($server, $t)) {   // === 比對：型別和浮點數都要完全相同
                $fail("資料表 $t 匯入後和原本不同");
            }
        }
        $st = $server->prepare('SELECT value FROM app_state WHERE `key` = ?');
        $st->execute([BUILD_KEY]);
        if ($st->fetchColumn() !== $vbuild) {
            $fail('打包標記不符');
        }
        if ($login !== '') {
            $st = $server->prepare('SELECT password_hash FROM users WHERE username = ?');
            $st->execute([$login]);
            if (!password_verify($pass, (string)$st->fetchColumn())) {
                $fail("帳號 $login 登入失敗");
            }
        }
        $st = $server->prepare('SELECT COUNT(*) FROM invite_codes WHERE used_by IS NULL AND disabled_at IS NULL AND expires_at > ?');
        $st->execute([date('Y-m-d H:i:s')]);
        if ((int)$st->fetchColumn() < 1) {
            $fail('查不到可用的邀請碼');
        }
    } catch (Throwable $e) {
        $fail($e->getMessage());
    }
    $server->exec("DROP DATABASE IF EXISTS `$vname`");
    @unlink($tmp);
    echo "驗證通過：{$rows} 列資料匯出再匯入後完全相同\n";
    exit(0);
}

$dbName = (string)$opt('db-name', '');
$buildId = (string)$opt('build-id', '');
$out = (string)$opt('out', '');
if ($dbName === '' || $buildId === '' || $out === '') {
    fwrite(STDERR, "用法：php tools/export-sql.php --data=資料夾 --db-name=名稱 --build-id=ID --out=檔案\n");
    exit(1);
}
[$rows, $tkdate] = export_sql($pdo, $dbName, $buildId, $out);
printf("已匯出 %s：%d 列資料，%.1f KB（證交所收盤 %s）\n", $out, $rows, filesize($out) / 1024, $tkdate);
