<?php
// 登入後頁面共用的頁首（儀表板、看盤、熱力圖）：品牌、導覽「儀表板｜看盤｜熱力圖｜設定」、狀態、深淺切換、管理、登出（art-spec 6）
declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const PAGE_V = '20261218a'; // 靜態檔版本，改版時更新

function page_is_admin(int $uid): bool
{
    $st = db()->prepare('SELECT is_admin FROM users WHERE id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn() === 1;
}

/** $active：dashboard／index／heatmap；$extra：放在右側按鈕前（看盤頁的「編輯版面」） */
function page_header(string $active, string $username, string $csrf, bool $isAdmin, string $extra = ''): void
{
    $nav = ['dashboard' => ['dashboard.php', '儀表板'], 'index' => ['index.php', '看盤'], 'heatmap' => ['heatmap.php', '熱力圖'], 'settings' => ['settings.php', '設定']];
    ?>
<header class="topbar">
  <div class="brand">StockT <span class="muted">台股看盤 · 模擬下單</span></div>
  <nav class="topnav" aria-label="主要頁面">
    <?php foreach ($nav as $key => [$href, $label]): ?><a href="<?= $href ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
  </nav>
  <div id="status" class="status top-status"></div>
  <div class="top-actions">
    <button type="button" class="btn small theme-toggle" id="theme-toggle" title="切換深色／淺色">淺色</button>
    <?= $extra ?>
    <?php if ($isAdmin): ?><a class="btn small" href="admin.php">管理</a><?php endif; ?>
    <form method="post" action="logout.php" class="user">
      <span><?= h($username) ?></span>
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button type="submit" class="btn small">登出</button>
    </form>
  </div>
</header>
<div id="status-banner" role="alert"></div>
<?php
}
