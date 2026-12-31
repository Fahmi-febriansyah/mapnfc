<?php use App\Core\Config; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Sisa Kuota Kartu</div>
        <div class="stat-value <?= $stats['quota'] > 0 ? 'primary' : 'danger' ?>"><?= (int) $stats['quota'] ?></div>
        <div class="stat-sub">Terpakai: <?= (int) $stats['used'] ?> kartu</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Kartu Saya</div>
        <div class="stat-value"><?= (int) $stats['total'] ?></div>
        <div class="stat-sub">Aktif: <?= (int) $stats['active'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Mode Mini Hub</div>
        <div class="stat-value success"><?= (int) $stats['hub'] ?></div>
        <div class="stat-sub">Paket Hub &amp; Full Service</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Tap Bulan Ini</div>
        <div class="stat-value"><?= number_format((int) $stats['tap_month']) ?></div>
        <div class="stat-sub">Dari semua toko Anda</div>
    </div>
</div>

<?php if ($stats['quota'] <= 0): ?>
    <div class="alert alert-warning">
        <strong>Kuota kartu Anda sudah habis.</strong> Hubungi admin Desadroid untuk top-up kuota agar bisa mengaktifkan toko baru.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Kartu Terbaru Saya</h2>
            <p class="card-desc">Kelola link NFC, download QR, dan cetak Stand Meja A6.</p>
        </div>
        <div class="btn-group">
            <a class="btn btn-primary btn-sm" href="<?= e(url('/reseller/cards/create')) ?>">+ Tambah Kartu (1-by-1)</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards')) ?>">Lihat Semua</a>
        </div>
    </div>

    <?php if (empty($recentCards)): ?>
        <div class="empty-state">
            <strong>Belum ada kartu yang diaktifkan</strong>
            Klik <strong>+ Tambah Kartu (1-by-1)</strong> saat ketemu pemilik toko untuk mulai menggunakan kuota Anda.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Kode</th>
                    <th>Toko</th>
                    <th>Tipe</th>
                    <th>Mode</th>
                    <th>Tap</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentCards as $c): ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $c['code']) ?></span></td>
                        <td><strong><?= e((string) ($c['business_name'] ?: '-')) ?></strong></td>
                        <td><span class="badge badge-<?= e((string) $c['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $c['card_type'])) ?></span></td>
                        <td><span class="badge badge-<?= e((string) $c['mode']) ?>"><?= e(Config::modeLabel((string) $c['mode'])) ?></span></td>
                        <td><?= (int) $c['total_taps'] ?></td>
                        <td>
                            <div class="btn-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards/view?id=' . (int) $c['id'])) ?>">Detail &amp; QR</a>
                                <a class="btn btn-primary btn-sm" target="_blank" href="<?= e(url('/reseller/cards/print-a6?id=' . (int) $c['id'])) ?>">Print A6</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
