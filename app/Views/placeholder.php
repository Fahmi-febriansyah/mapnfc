<?php
use App\Core\Config;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? Config::appName()) ?></title>
    <link rel="stylesheet" href="<?= e(url('/public/assets/css/admin.css')) ?>">
</head>
<body>
<div class="auth-page">
    <div class="auth-card" style="max-width:480px;text-align:center;">
        <div class="auth-header">
            <div class="brand-mark" style="margin:0 auto 14px;">T</div>
            <h1 class="auth-title" style="font-size:20px;"><?= e($heading ?? 'Informasi') ?></h1>
        </div>
        <?php if (!empty($code)): ?>
            <p style="margin-bottom:12px;">
                <span class="code-pill"><?= e($code) ?></span>
                <?php if (!empty($source)): ?>
                    <span class="badge badge-nfc_qr" style="margin-left:6px;">Sumber: <?= e($source) ?></span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <p style="color:#475569;margin-bottom:22px;"><?= e($message ?? '') ?></p>
        <a href="<?= e(url('/admin')) ?>" class="btn btn-primary">Buka Panel Admin</a>
    </div>
</div>
</body>
</html>
