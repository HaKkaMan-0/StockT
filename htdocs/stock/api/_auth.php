<?php
// 帳號：註冊（邀請碼）、建立模擬帳戶、邀請碼產生與檢查。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const DEFAULT_WATCHLIST = ['2330', '2317', '2603', '0050'];
const DEFAULT_SECTORS = ['24', '28', '15', '17', '27']; // 半導體、電子零組件、航運、金融保險、通信網路

/** 邀請碼到期時間：$days 天後那一天的 23:59:59（台北時間），整天都能用。畫面只寫日期「有效到 YYYY-MM-DD」。 */
function invite_expires_at(string $now, int $days): string
{
    return (new DateTimeImmutable($now))->modify("+$days days")->format('Y-m-d') . ' 23:59:59';
}

/**
 * 建立帳號、模擬帳戶、預設自選股與追蹤板塊。呼叫端要在 tx() 裡面。
 * register_user() 與 seed.php 共用，兩邊的預設值才會一致。
 */
function create_account(PDO $pdo, string $username, string $password, ?int $invitedBy): int
{
    $now = now_local();
    $pdo->prepare('INSERT INTO users (username, password_hash, invited_by, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $invitedBy, $now]);
    $uid = (int)$pdo->lastInsertId();
    $cash = (int)config('initial_cash');
    $pdo->prepare('INSERT INTO sim_accounts (user_id, initial_cash, cash, reset_at) VALUES (?, ?, ?, ?)')->execute([$uid, $cash, $cash, $now]);
    $wl = $pdo->prepare('INSERT INTO watchlist (user_id, symbol, sort, added_at) VALUES (?, ?, ?, ?)');
    foreach (DEFAULT_WATCHLIST as $i => $s) {
        $wl->execute([$uid, $s, $i, $now]);
    }
    $us = $pdo->prepare('INSERT INTO user_sectors (user_id, industry_code, sort) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE sort = sort');
    foreach (DEFAULT_SECTORS as $i => $c) {
        $us->execute([$uid, $c, $i]);
    }
    return $uid;
}

/** 帳號是否已存在（不分大小寫） */
function username_taken(PDO $pdo, string $username): bool
{
    $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
    $st->execute([$username]);
    return (bool)$st->fetchColumn();
}

function valid_username(string $u): string
{
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $u)) {
        throw new UserError('帳號只能用英文字母、數字、底線，3 到 20 個字');
    }
    return $u;
}

function valid_password(string $p): string
{
    if (strlen($p) < 8 || strlen($p) > 72) {
        throw new UserError('密碼要 8 到 72 個字元');
    }
    return $p;
}

/** 用邀請碼註冊。成功回傳新使用者 id。 */
function register_user(string $code, string $username, string $password): int
{
    $code = strtoupper(trim($code));
    valid_username($username);
    valid_password($password);
    return tx(function (PDO $pdo) use ($code, $username, $password) {
        $now = now_local();
        $st = $pdo->prepare('SELECT * FROM invite_codes WHERE code = ?');
        $st->execute([$code]);
        $inv = $st->fetch();
        if (!$inv || $inv['used_by'] !== null || $inv['expires_at'] <= $now || ($inv['disabled_at'] ?? null) !== null) {
            throw new UserError('邀請碼無效、已使用、已過期或已停用');
        }
        if (username_taken($pdo, $username)) {
            throw new UserError('這個帳號已經有人用了');
        }
        $uid = create_account($pdo, $username, $password, $inv['created_by'] !== null ? (int)$inv['created_by'] : null);
        $pdo->prepare('UPDATE invite_codes SET used_by = ?, used_at = ? WHERE code = ?')->execute([$uid, $now, $code]);
        return $uid;
    });
}

/** 使用者產生邀請碼（每人最多 invite_max_open 組未使用）。 */
function create_invite(int $uid): array
{
    return tx(function (PDO $pdo) use ($uid) {
        $now = now_local();
        $st = $pdo->prepare('SELECT COUNT(*) FROM invite_codes WHERE created_by = ? AND used_by IS NULL AND disabled_at IS NULL AND expires_at > ?');
        $st->execute([$uid, $now]);
        $max = (int)config('invite_max_open');
        if ((int)$st->fetchColumn() >= $max) {
            throw new UserError("最多同時有 {$max} 組未使用的邀請碼");
        }
        $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
        $expires = invite_expires_at($now, (int)config('invite_days'));
        $pdo->prepare('INSERT INTO invite_codes (code, created_by, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$code, $uid, $expires, $now]);
        return ['code' => $code, 'expires_at' => $expires];
    });
}

function list_invites(int $uid): array
{
    $st = db()->prepare('SELECT i.code, i.expires_at, i.used_at, i.disabled_at, u.username AS used_by_name
                         FROM invite_codes i LEFT JOIN users u ON u.id = i.used_by
                         WHERE i.created_by = ? ORDER BY i.created_at DESC LIMIT 50');
    $st->execute([$uid]);
    return $st->fetchAll();
}

function is_admin(int $uid): bool
{
    $st = db()->prepare('SELECT is_admin FROM users WHERE id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn() === 1;
}

/** 自己改密碼：要輸入目前的密碼 */
function change_password(int $uid, string $current, string $new): void
{
    valid_password($new);
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$uid]);
    if (!password_verify($current, (string)$st->fetchColumn())) {
        throw new UserError('目前的密碼不對');
    }
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
}

/** 隨機密碼（安裝、重設密碼用；只顯示一次） */
function random_password(): string
{
    return rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'Ab'), '=');
}

function login_user(int $uid, string $username): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['username'] = $username;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
