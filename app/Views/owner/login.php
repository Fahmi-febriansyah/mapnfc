<?php use App\Core\Config; ?>
<div class="auth-card">
    <div class="auth-header">
        <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="<?= e(Config::appName()) ?>" width="52" height="52" style="margin:0 auto 12px;display:block;">
        <h1 class="auth-title">Portal Pemilik Toko</h1>
        <p class="auth-sub">Kelola statistik tap, Mini Hub, dan WiFi toko Anda</p>
    </div>

    <?php if (!empty($flashes) && is_array($flashes)): ?>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>">
                <?= e($f['message']) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/manage/login')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="identifier">Kode Kartu atau Email</label>
            <input class="form-control" type="text" id="identifier" name="identifier" placeholder="Mis. AB3K7P9 atau email@toko.com" autocomplete="username" required autofocus>
        </div>
        <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password portal" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Masuk ke Kartu Saya</button>
    </form>

    <p class="form-help" style="text-align:center;margin-top:18px;">
        Lupa password? Hubungi admin <?= e(Config::appName()) ?> untuk reset akses.
    </p>
</div>
