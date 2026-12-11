<?php
// 版面：預設值、驗證、讀寫 user_layouts。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const LAYOUT_SCHEMA = 1;
const LAYOUT_MAX_ITEMS = 16;

// 模組白名單與最小尺寸 [minW, minH]（手機欄數較少，minW 會再被欄數限制）
const LAYOUT_MODULES = [
    'quote' => [3, 2], 'orderbook' => [2, 6], 'timeframe' => [2, 1], 'chart' => [3, 6], 'order' => [2, 7],
    'indicator' => [3, 3], 'account' => [2, 4], 'positions' => [3, 3], 'orders' => [3, 3], 'watchlist' => [2, 4],
];
const CHART_SUBS = ['PULSE_MACD', 'PULSE_RSI', 'TW_KD', 'PULSE_ER'];
const CHART_OVERLAYS = ['TW_MA', 'PULSE_EMA', 'PULSE_BOLL'];
const CHART_TFS = ['1', '5', '15', '60', '240', 'D', 'W'];

function default_layout(): array
{
    static $d = null;
    return $d ??= json_decode(file_get_contents(__DIR__ . '/../config/default-layout.json'), true);
}

/** 驗證並正規化一份版面；不合格丟 UserError。 */
function validate_layout(string $device, $items): array
{
    if (!is_array($items) || !array_is_list($items)) {
        throw new UserError('版面格式不對');
    }
    if (count($items) > LAYOUT_MAX_ITEMS) {
        throw new UserError('模組最多 ' . LAYOUT_MAX_ITEMS . ' 個');
    }
    $cols = default_layout()['grid'][$device]['cols'];
    $seen = [];
    $out = [];
    foreach ($items as $it) {
        $id = $it['id'] ?? null;
        if (!is_string($id) || !isset(LAYOUT_MODULES[$id])) {
            throw new UserError('未知的模組：' . (is_string($id) ? $id : '?'));
        }
        if (isset($seen[$id])) {
            throw new UserError("模組重複：$id");
        }
        $seen[$id] = true;
        foreach (['x', 'y', 'w', 'h'] as $k) {
            if (!isset($it[$k]) || !is_int($it[$k]) || $it[$k] < 0) {
                throw new UserError("模組 $id 的 $k 必須是非負整數");
            }
        }
        [$minW, $minH] = LAYOUT_MODULES[$id];
        $minW = min($minW, $cols);
        if ($it['w'] < $minW || $it['h'] < $minH) {
            throw new UserError("模組 $id 太小（最小 {$minW}×{$minH}）");
        }
        if ($it['x'] + $it['w'] > $cols) {
            throw new UserError("模組 $id 超出 $cols 欄");
        }
        if ($it['y'] > 500 || $it['h'] > 60) {
            throw new UserError("模組 $id 的位置或高度太大");
        }
        $row = ['id' => $id, 'x' => $it['x'], 'y' => $it['y'], 'w' => $it['w'], 'h' => $it['h']];
        if ($id === 'chart' && isset($it['opts'])) {
            $row['opts'] = validate_chart_opts($it['opts']);
        }
        $out[] = $row;
    }
    // 不能重疊
    foreach ($out as $i => $a) {
        foreach (array_slice($out, $i + 1) as $b) {
            if ($a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h']) {
                throw new UserError("模組 {$a['id']} 和 {$b['id']} 重疊");
            }
        }
    }
    return $out;
}

/** K 線模組的多圖分割設定：split 1/2/4，每格 symbol、tf、sub；主圖疊加 overlays */
function validate_chart_opts($o): array
{
    if (!is_array($o)) {
        throw new UserError('K 線設定格式不對');
    }
    $split = $o['split'] ?? 1;
    if (!in_array($split, [1, 2, 4], true)) {
        throw new UserError('分割只能是 1、2、4 格');
    }
    $panes = [];
    foreach (array_slice(is_array($o['panes'] ?? null) ? $o['panes'] : [], 0, 4) as $p) {
        $sym = isset($p['symbol']) && $p['symbol'] !== '' ? valid_symbol($p['symbol']) : null;
        $tf = in_array($p['tf'] ?? null, CHART_TFS, true) ? $p['tf'] : 'D';
        $sub = in_array($p['sub'] ?? null, CHART_SUBS, true) ? $p['sub'] : null;
        $panes[] = ['symbol' => $sym, 'tf' => $tf, 'sub' => $sub];
    }
    $overlays = array_values(array_intersect(is_array($o['overlays'] ?? null) ? $o['overlays'] : ['TW_MA'], CHART_OVERLAYS));
    return ['split' => $split, 'panes' => $panes, 'overlays' => $overlays];
}

function load_layout(int $uid, string $device): array
{
    $st = db()->prepare('SELECT layout, schema_version, updated_at FROM user_layouts WHERE user_id = ? AND device = ?');
    $st->execute([$uid, $device]);
    $r = $st->fetch();
    if ($r && (int)$r['schema_version'] === LAYOUT_SCHEMA) {
        $items = json_decode($r['layout'], true);
        if (is_array($items)) {
            return ['items' => $items, 'is_default' => false, 'updated_at' => $r['updated_at']];
        }
    }
    return ['items' => default_layout()[$device], 'is_default' => true, 'updated_at' => null];
}

function save_layout(int $uid, string $device, $items): array
{
    $clean = validate_layout($device, $items);
    db()->prepare('INSERT OR REPLACE INTO user_layouts (user_id, device, layout, schema_version, updated_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $device, json_encode($clean), LAYOUT_SCHEMA, now_local()]);
    return $clean;
}
