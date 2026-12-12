<?php
// 繪圖：每位使用者 × 每檔股票，用時間（毫秒）與價格定位，換刻度也在同一個位置。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// 工具 => 點數：線段、水平直線、矩形框、斐波那契回撤、日期與價格範圍
const DRAWING_TOOLS = ['segment' => 2, 'horizontalStraightLine' => 1, 'stRect' => 2, 'fibonacciLine' => 2, 'stDateRange' => 2];
const DRAWINGS_MAX_PER_SYMBOL = 200;

function valid_drawing_points(string $name, $points): array
{
    if (!isset(DRAWING_TOOLS[$name])) {
        throw new UserError('未知的繪圖工具');
    }
    if (!is_array($points) || count($points) !== DRAWING_TOOLS[$name]) {
        throw new UserError('繪圖的點數不對');
    }
    $out = [];
    foreach ($points as $p) {
        $ts = $p['timestamp'] ?? null;
        $v = $p['value'] ?? null;
        if (!is_int($ts) || $ts < 946684800000 || $ts > 4102444800000) { // 2000–2100 年
            throw new UserError('繪圖的時間不對');
        }
        if (!is_int($v) && !is_float($v) || !is_finite((float)$v) || $v < 0 || $v > 1e7) {
            throw new UserError('繪圖的價格不對');
        }
        $out[] = ['timestamp' => $ts, 'value' => (float)$v];
    }
    return $out;
}

function list_drawings(int $uid, string $symbol): array
{
    $st = db()->prepare('SELECT id, name, points FROM drawings WHERE user_id = ? AND symbol = ? ORDER BY id');
    $st->execute([$uid, $symbol]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'points' => json_decode($r['points'], true)], $st->fetchAll());
}

function create_drawing(int $uid, string $symbol, string $name, $points): array
{
    $pts = valid_drawing_points($name, $points);
    return tx(function (PDO $pdo) use ($uid, $symbol, $name, $pts) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM drawings WHERE user_id = ? AND symbol = ?');
        $st->execute([$uid, $symbol]);
        if ((int)$st->fetchColumn() >= DRAWINGS_MAX_PER_SYMBOL) {
            throw new UserError('每檔股票最多 ' . DRAWINGS_MAX_PER_SYMBOL . ' 個圖形');
        }
        $now = now_local();
        $pdo->prepare('INSERT INTO drawings (user_id, symbol, name, points, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$uid, $symbol, $name, json_encode($pts), $now, $now]);
        return ['id' => (int)$pdo->lastInsertId(), 'name' => $name, 'points' => $pts];
    });
}

function update_drawing(int $uid, int $id, $points): array
{
    $st = db()->prepare('SELECT name FROM drawings WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    $name = $st->fetchColumn();
    if (!$name) {
        throw new UserError('找不到這個圖形');
    }
    $pts = valid_drawing_points($name, $points);
    db()->prepare('UPDATE drawings SET points = ?, updated_at = ? WHERE id = ? AND user_id = ?')->execute([json_encode($pts), now_local(), $id, $uid]);
    return ['id' => $id, 'name' => $name, 'points' => $pts];
}

function delete_drawing(int $uid, int $id): void
{
    db()->prepare('DELETE FROM drawings WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
}

function clear_drawings(int $uid, string $symbol): int
{
    $st = db()->prepare('DELETE FROM drawings WHERE user_id = ? AND symbol = ?');
    $st->execute([$uid, $symbol]);
    return $st->rowCount();
}
