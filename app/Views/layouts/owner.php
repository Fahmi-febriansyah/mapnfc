<?php
use App\Core\Config;
use App\Core\Session;

$owner = Session::owner();
$appName = Config::appName();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Portal Pemilik') ?> — <?= e($appName) ?></title>
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= e(url('/public/assets/img/favicon-16x16.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(Config::asset('/public/assets/css/admin.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="topbar-left">
        <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="<?= e($appName) ?>" width="34" height="34">
        <div style="min-width:0;">
            <div style="font-weight:800;font-size:15.5px;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                <?= e((string) ($owner['business_name'] ?? $appName)) ?>
            </div>
            <div style="font-size:11.5px;color:var(--text-subtle);">
                Portal Pemilik · <span class="mono"><?= e((string) ($owner['code'] ?? '')) ?></span>
            </div>
        </div>
    </div>
    <div class="btn-group">
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/manage/tickets')) ?>">Bantuan / Tiket</a>
        <form method="post" action="<?= e(url('/manage/logout')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary btn-sm">Keluar</button>
        </form>
    </div>
</header>

<main class="content" style="max-width:980px;">
    <?php if (!empty($flashes) && is_array($flashes)): ?>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>">
                <?= e($f['message']) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?= $content ?>
</main>

<script src="<?= e(Config::asset('/public/assets/js/admin.js')) ?>"></script>
</body>
</html>
