<div class="auth-card">
    <div class="auth-header">
        <img class="brand-mark-img" src="<?= e(url('/public/assets/img/favicon.svg')) ?>" alt="Desadroid" width="52" height="52" style="margin:0 auto 12px;display:block;">
        <h1 class="auth-title">Portal Reseller</h1>
        <p class="auth-sub">Mitra penjualan kartu NFC &amp; QR Google Review · Desadroid</p>
    </div>

    <?php if (!empty($flashes) && is_array($flashes)): ?>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>">
                <?= e($f['message']) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/reseller/login')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="email">Email Reseller</label>
            <input class="form-control" type="email" id="email" name="email" placeholder="nama@email.com" autocomplete="username" required autofocus>
        </div>
        <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Masuk ke Portal Reseller</button>
    </form>

    <p class="form-help" style="text-align:center;margin-top:18px;">
        Powered by <strong>Desadroid</strong>
    </p>
</div>
