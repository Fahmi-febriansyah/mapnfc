<?php use App\Core\Config; ?>
<div class="auth-card">
    <div class="auth-header">
        <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="<?= e(Config::appName()) ?>" width="52" height="52" style="margin:0 auto 12px;display:block;">
        <h1 class="auth-title"><?= e(Config::appName()) ?> Admin</h1>
        <p class="auth-sub">Kelola batch produksi kartu NFC &amp; QR Google Review</p>
    </div>

    <?php if (!empty($flashes) && is_array($flashes)): ?>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>">
                <?= e($f['message']) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/admin/login')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="email">Email Admin</label>
            <input class="form-control" type="email" id="email" name="email" placeholder="admin@tapreview.local" autocomplete="username" required autofocus>
        </div>
        <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Masuk ke Panel Admin</button>
    </form>

    <p class="form-help" style="text-align:center;margin-top:18px;">
        Dilindungi proteksi brute-force &amp; CSRF. Timezone WIB (Asia/Jakarta).
    </p>
</div>
