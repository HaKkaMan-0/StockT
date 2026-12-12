<?php
// 管理員（老師）：看使用者、產生與停用邀請碼。管理員由 stock_data/seed.php 設定（安裝時建立，或 seed.php admin 帳號）。
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const ADMIN_INVITE_MAX = 50;      // 一次最多產生幾組
const ADMIN_INVITE_DAYS_MAX = 365;

/** 產生 $n 組邀請碼，$days 天內有效。$by = 產生的管理員（seed.php 產生的是 null）。 */
function admin_create_invites(?int $by, int $n, int $days): array
{
    if ($n < 1 || $n > ADMIN_INVITE_MAX) {
        throw new UserError('一次產生 1 到 ' . ADMIN_INVITE_MAX . ' 組');
    }
    if ($days < 1 || $days > ADMIN_INVITE_DAYS_MAX) {
        throw new UserError('有效天數 1 到 ' . ADMIN_INVITE_DAYS_MAX . ' 天');
    }
    return tx(function (PDO $pdo) use ($by, $n, $days) {
        $now = now_local();
        $expires = (new DateTimeImmutable($now))->modify("+$days days")->format('Y-m-d H:i:s');
        $ins = $pdo->prepare('INSERT INTO invite_codes (code, created_by, expires_at, created_at) VALUES (?, ?, ?, ?)');
        $codes = [];
        while (count($codes) < $n) {
            $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
            if (isset($codes[$code])) {
                continue;
            }
            $ins->execute([$code, $by, $expires, $now]);
            $codes[$code] = true;
        }
        return ['codes' => array_keys($codes), 'expires_at' => $expires];
    });
}

/** 停用還沒用掉的邀請碼 */
function admin_disable_invite(string $code): void
{
    $st = db()->prepare('UPDATE invite_codes SET disabled_at = ? WHERE code = ? AND used_by IS NULL AND disabled_at IS NULL');
    $st->execute([now_local(), strtoupper(trim($code))]);
    if ($st->rowCount() === 0) {
        throw new UserError('找不到這組邀請碼，或已經用掉、已停用');
    }
}

/** 全部邀請碼（新的在前）：code, created_at, expires_at, used_at, disabled_at, created_by_name, used_by_name, status */
function admin_invites(int $limit = 300): array
{
    $st = db()->prepare('SELECT i.code, i.created_at, i.expires_at, i.used_at, i.disabled_at,
                                c.username AS created_by_name, u.username AS used_by_name
                         FROM invite_codes i
                         LEFT JOIN users c ON c.id = i.created_by
                         LEFT JOIN users u ON u.id = i.used_by
                         ORDER BY i.created_at DESC, i.code LIMIT ?');
    $st->execute([$limit]);
    $now = now_local();
    return array_map(function ($r) use ($now) {
        $r['status'] = $r['used_at'] ? 'used' : ($r['disabled_at'] ? 'disabled' : ($r['expires_at'] <= $now ? 'expired' : 'open'));
        return $r;
    }, $st->fetchAll());
}

/** 使用者清單：不含密碼與金鑰，只標示有沒有填富果金鑰 */
function admin_users(): array
{
    return db()->query('SELECT u.id, u.username, u.is_admin, u.created_at, i.username AS invited_by_name,
                               (u.fugle_key_enc IS NOT NULL) AS has_key, a.cash,
                               (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders
                        FROM users u
                        LEFT JOIN users i ON i.id = u.invited_by
                        LEFT JOIN sim_accounts a ON a.user_id = u.id
                        ORDER BY u.id')->fetchAll();
}
