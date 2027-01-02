<?php
if ($kind === 'suspended' || $kind === 'error') {
    $svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
} elseif ($kind === 'not_found') {
    $svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
} else {
    $svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($title) ?> — Desadroid</title>
    <meta name="theme-color" content="#13342a">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/public/assets/img/favicon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('/public/assets/img/favicon-32x32.png')) ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= e(url('/public/assets/img/favicon-16x16.png')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/public/assets/img/apple-touch-icon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(\App\Core\Config::asset('/public/assets/css/hub.css')) ?>">
</head>
<body>
<main class="hub-shell centered">
    <div class="hub-stack">
        <section class="mod-card status-card">
            <div class="status-icon <?= e($kind) ?>" aria-hidden="true"><?= $svg ?></div>
            <h1 class="status-title"><?= e($heading) ?></h1>
            <p class="status-msg"><?= e($message) ?></p>
            <?php if (!empty($code)): ?>
                <div class="status-code-pill"><?= e($code) ?></div>
            <?php endif; ?>
        </section>

        <footer class="hub-footer">
            <span class="hub-powered">
                <span class="hub-powered-mark" aria-hidden="true">D</span>
                <span>Powered by <strong>Desadroid</strong></span>
            </span>
            <?php if (!empty($code)): ?>
                <span class="hub-code-chip"><?= e($code) ?></span>
            <?php endif; ?>
        </footer>
    </div>
</main>
</body>
</html>
