<?php
use App\Core\Config;
use App\Core\Session;

$admin = Session::admin();
$activeNav = $activeNav ?? '';
$appName = Config::appName();
$initials = 'AD';
if ($admin && !empty($admin['name'])) {
    $parts = preg_split('/\s+/', trim((string) $admin['name']));
    $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : substr($parts[0], 1, 1)));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Admin') ?> — <?= e($appName) ?> Admin</title>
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
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-brand" href="<?= e(url('/admin')) ?>">
            <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="<?= e($appName) ?>" width="36" height="36">
            <span>
                <?= e($appName) ?>
                <span class="brand-sub">Panel Admin NFC &amp; QR</span>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Menu Admin">
            <div class="nav-label">Menu Utama</div>
            <a class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('/admin')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard</span>
            </a>
            <a class="nav-link <?= $activeNav === 'create_card' ? 'active' : '' ?>" href="<?= e(url('/admin/cards/create')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                <span>Tambah Kartu (1-by-1)</span>
            </a>
            <a class="nav-link <?= $activeNav === 'cards' ? 'active' : '' ?>" href="<?= e(url('/admin/cards')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                <span>Daftar Kartu</span>
            </a>
            <a class="nav-link <?= $activeNav === 'batches' ? 'active' : '' ?>" href="<?= e(url('/admin/batches')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                <span>Stok / Cetak QR</span>
            </a>
            <a class="nav-link <?= $activeNav === 'resellers' ? 'active' : '' ?>" href="<?= e(url('/admin/resellers')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Reseller</span>
            </a>
            <?php $openTickets = \App\Controllers\TicketController::openCount(); ?>
            <a class="nav-link <?= $activeNav === 'tickets' ? 'active' : '' ?>" href="<?= e(url('/admin/tickets')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Tiket Bantuan</span>
                <?php if ($openTickets > 0): ?><span class="nav-badge"><?= $openTickets ?></span><?php endif; ?>
            </a>

            <div class="nav-label">Sistem</div>
            <a class="nav-link <?= $activeNav === 'settings' ? 'active' : '' ?>" href="<?= e(url('/admin/settings')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span>Integrasi &amp; Keamanan</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="admin-chip">
                <div class="admin-avatar"><?= e($initials) ?></div>
                <div class="admin-meta">
                    <div class="admin-name"><?= e((string) ($admin['name'] ?? 'Admin')) ?></div>
                    <div class="admin-role"><?= e((string) ($admin['role'] ?? 'staff')) ?></div>
                </div>
            </div>
            <form method="post" action="<?= e(url('/admin/logout')) ?>">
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
                <h1 class="topbar-title"><?= e($title ?? 'Panel Admin') ?></h1>
            </div>
            <div class="btn-group">
                <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/cards/create')) ?>">+ Tambah Kartu</a>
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
