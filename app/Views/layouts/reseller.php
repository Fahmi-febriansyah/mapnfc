<?php
use App\Core\Config;
use App\Core\Session;

$sess = Session::reseller();
$activeNav = $activeNav ?? '';
$quota = isset($reseller['card_quota']) ? (int) $reseller['card_quota'] : 0;
$name = (string) ($reseller['name'] ?? ($sess['name'] ?? 'Reseller'));
$initials = strtoupper(substr(trim($name), 0, 1) ?: 'R');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <title><?= e($title ?? 'Portal Reseller') ?> — Desadroid Reseller</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(Config::asset('/public/assets/css/admin.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" style="background:#13342a;">
        <a class="sidebar-brand" href="<?= e(url('/reseller')) ?>">
            <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="Desadroid" width="36" height="36">
            <span>
                Portal Reseller
                <span class="brand-sub" style="color:rgba(191,240,117,0.8);">by Desadroid</span>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Menu Reseller">
            <div class="nav-label" style="color:rgba(255,255,255,0.45);">Menu</div>
            <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('/reseller')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard</span>
            </a>
            <a class="nav-link <?= $activeNav === 'create' ? 'active' : '' ?>" href="<?= e(url('/reseller/cards/create')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                <span>Tambah Kartu</span>
            </a>
            <a class="nav-link <?= $activeNav === 'cards' ? 'active' : '' ?>" href="<?= e(url('/reseller/cards')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                <span>Kartu Saya</span>
            </a>
            <a class="nav-link <?= $activeNav === 'tickets' ? 'active' : '' ?>" href="<?= e(url('/reseller/tickets')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Tiket Bantuan</span>
            </a>
            <a class="nav-link <?= $activeNav === 'password' ? 'active' : '' ?>" href="<?= e(url('/reseller/password')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>Ganti Password</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div style="background:rgba(255,255,255,0.08);border-radius:10px;padding:10px 12px;margin-bottom:12px;">
                <div style="font-size:11px;color:rgba(255,255,255,0.65);text-transform:uppercase;letter-spacing:0.06em;">Sisa Kuota</div>
                <div style="font-size:20px;font-weight:800;color:<?= $quota > 0 ? '#bff075' : '#fca5a5' ?>;"><?= $quota ?> Kartu</div>
            </div>
            <div class="admin-chip">
                <div class="admin-avatar" style="background:#1e4b3d;color:#bff075;"><?= e($initials) ?></div>
                <div class="admin-meta">
                    <div class="admin-name"><?= e($name) ?></div>
                    <div class="admin-role" style="color:rgba(255,255,255,0.55);">Mitra Reseller</div>
                </div>
            </div>
            <form method="post" action="<?= e(url('/reseller/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost-dark btn-sm btn-block">Keluar</button>
            </form>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka Menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h1 class="topbar-title"><?= e($title ?? 'Portal Reseller') ?></h1>
            </div>
            <div class="btn-group">
                <a class="btn btn-primary btn-sm" href="<?= e(url('/reseller/cards/create')) ?>">+ Tambah Kartu</a>
            </div>
        </header>

        <main class="content">
            <?php if (!empty($flashes) && is_array($flashes)): ?>
                <?php foreach ($flashes as $f): ?>
                    <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'warning' ? 'warning' : 'success')) ?>">
                        <?= e($f['message']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?= $content ?>
        </main>
    </div>
</div>

<script src="<?= e(Config::asset('/public/assets/js/admin.js')) ?>"></script>
</body>
</html>
