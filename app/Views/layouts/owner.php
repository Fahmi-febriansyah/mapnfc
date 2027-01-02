<?php
use App\Core\Config;
use App\Core\Session;

$owner = Session::owner();
$appName = Config::appName();
$ownerNav = (string) ($ownerNav ?? '');
$unreadFeedbackCount = (int) ($unreadFeedbackCount ?? 0);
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
    <style>
        .owner-tabs {
            background: var(--surface, #fff);
            border-bottom: 1px solid var(--border, #e2e8f0);
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .owner-tabs-inner {
            max-width: 980px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .owner-tab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 13px 14px;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--text-subtle, #64748b);
            text-decoration: none;
            border-bottom: 2.5px solid transparent;
            transition: color 0.15s ease, border-color 0.15s ease;
        }
        .owner-tab:hover { color: var(--text, #0f172a); }
        .owner-tab.active {
            color: #13342a;
            border-bottom-color: #13342a;
            font-weight: 700;
        }
        .owner-tab-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            background: #dc2626;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
        }
        .fb-filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 16px;
        }
        .fb-thumb {
            width: 110px;
            height: 110px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--border, #e2e8f0);
            cursor: zoom-in;
            display: block;
            background: #f1f5f9;
        }
        .fb-lightbox {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 999;
            background: rgba(15, 23, 42, 0.82);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .fb-lightbox.open { display: flex; }
        .fb-lightbox img {
            max-width: 100%;
            max-height: 85vh;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
        }
        .fb-lightbox-close {
            position: fixed;
            top: 16px;
            right: 20px;
            border: 0;
            background: rgba(255, 255, 255, 0.18);
            color: #fff;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            font-size: 22px;
            cursor: pointer;
        }
    </style>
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
                Portal Pro · <span class="mono"><?= e((string) ($owner['code'] ?? '')) ?></span>
            </div>
        </div>
    </div>
    <div class="btn-group">
        <form method="post" action="<?= e(url('/manage/logout')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-secondary btn-sm">Keluar</button>
        </form>
    </div>
</header>

<nav class="owner-tabs" aria-label="Menu Portal Pemilik">
    <div class="owner-tabs-inner">
        <a class="owner-tab <?= $ownerNav === 'overview' ? 'active' : '' ?>" href="<?= e(url('/manage')) ?>">Ringkasan</a>
        <a class="owner-tab <?= $ownerNav === 'feedbacks' ? 'active' : '' ?>" href="<?= e(url('/manage/feedbacks')) ?>">
            <span>Masukan</span>
            <?php if ($unreadFeedbackCount > 0): ?>
                <span class="owner-tab-badge"><?= $unreadFeedbackCount ?></span>
            <?php endif; ?>
        </a>
        <a class="owner-tab <?= $ownerNav === 'hub' ? 'active' : '' ?>" href="<?= e(url('/manage/hub')) ?>">Pengaturan Hub</a>
        <a class="owner-tab <?= $ownerNav === 'security' ? 'active' : '' ?>" href="<?= e(url('/manage/security')) ?>">Keamanan</a>
        <a class="owner-tab <?= $ownerNav === 'tickets' ? 'active' : '' ?>" href="<?= e(url('/manage/tickets')) ?>">Bantuan / Tiket</a>
    </div>
</nav>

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
