<?php
use App\Core\Config;
use App\Core\Package;

$code = (string) $card['code'];
$maxDaily = 1;
foreach ($dailySeries as $d) {
    if ($d['count'] > $maxDaily) {
        $maxDaily = $d['count'];
    }
}
$unreadCount = (int) ($feedbackStats['unread'] ?? 0);
$totalFb = (int) ($feedbackStats['total'] ?? 0);
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="margin-bottom:0;">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span class="code-pill"><?= e($code) ?></span>
                <span class="badge <?= e(Package::badgeClass((string) ($card['plan'] ?? 'pro'))) ?>"><?= e(Package::label((string) ($card['plan'] ?? 'pro'))) ?></span>
                <span class="badge badge-<?= e((string) $card['status']) ?>"><?= e(Config::statusLabel((string) $card['status'])) ?></span>
                <span class="badge badge-<?= e((string) $card['mode']) ?>"><?= e(Config::modeLabel((string) $card['mode'])) ?></span>
            </div>
            <p class="card-desc" style="margin-top:6px;">
                <?= e((string) ($card['business_address'] ?: 'Pantau statistik tap & kelola kartu ulasan toko Anda.')) ?>
            </p>
        </div>
        <div class="btn-group">
            <a class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer" href="<?= e(url('/r/' . $code)) ?>">Lihat Halaman Kartu</a>
            <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($nfcUrl) ?>">Salin Link Kartu</button>
        </div>
    </div>
</div>

<?php if ($unreadCount > 0): ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #f5b93a;color:#92400e;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px;">
        <span>Ada <strong><?= $unreadCount ?> masukan pelanggan baru</strong> (rating 1–3) yang belum Anda baca.</span>
        <a class="btn btn-primary btn-sm" href="<?= e(url('/manage/feedbacks?filter=unread')) ?>">Buka Kotak Masuk</a>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Tap Hari Ini</div>
        <div class="stat-value primary"><?= (int) $tapStats['today'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">7 Hari Terakhir</div>
        <div class="stat-value"><?= (int) $tapStats['last_7d'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">30 Hari Terakhir</div>
        <div class="stat-value"><?= (int) $tapStats['last_30d'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Semua Tap</div>
        <div class="stat-value success"><?= (int) $tapStats['total'] ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Statistik 14 Hari Terakhir</h2>
            <p class="card-desc">
                NFC: <strong><?= (int) $tapStats['nfc'] ?></strong> · QR Code: <strong><?= (int) $tapStats['qr'] ?></strong> ·
                Android: <?= (int) $tapStats['android'] ?> · iOS: <?= (int) $tapStats['ios'] ?>
            </p>
        </div>
    </div>
    <div class="bar-chart">
        <?php foreach ($dailySeries as $d):
            $hPct = $d['count'] > 0 ? max(8, (int) round(($d['count'] / $maxDaily) * 100)) : 2;
        ?>
            <div class="bar-col" title="<?= e($d['date'] . ': ' . $d['count'] . ' tap') ?>">
                <span class="bar-val"><?= $d['count'] > 0 ? (int) $d['count'] : '' ?></span>
                <div class="bar-fill" style="height: <?= $hPct ?>%;<?= $d['count'] === 0 ? 'background:#e2e8f0;' : '' ?>"></div>
                <span class="bar-lbl"><?= e($d['label']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="card">
    <div class="card-header" style="margin-bottom:0;">
        <div>
            <h2 class="card-title">Akses Cepat</h2>
            <p class="card-desc">Total masukan pelanggan masuk: <strong><?= $totalFb ?></strong> (<?= $unreadCount ?> belum dibaca).</p>
        </div>
        <div class="btn-group">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/manage/feedbacks')) ?>">Lihat Masukan</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/manage/hub')) ?>">Atur Mini Hub &amp; Wi-Fi</a>
        </div>
    </div>
</div>
