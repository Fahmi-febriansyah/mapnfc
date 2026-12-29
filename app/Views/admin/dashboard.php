<?php
use App\Core\Config;

$dailyPct = 0;
if (($placesStats['daily_limit'] ?? 0) > 0) {
    $dailyPct = min(100, (int) round(($placesStats['today_calls'] / $placesStats['daily_limit']) * 100));
}
$barClass = $dailyPct >= 85 ? 'danger' : ($dailyPct >= 60 ? 'warning' : 'success');
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Kartu</div>
        <div class="stat-value primary"><?= number_format((int) $cardStats['total']) ?></div>
        <div class="stat-sub">
            NFC+QR: <?= (int) $cardStats['nfc_qr'] ?> · NFC: <?= (int) $cardStats['nfc_only'] ?> · QR: <?= (int) $cardStats['qr_only'] ?>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Belum Aktif (Stok)</div>
        <div class="stat-value warning"><?= number_format((int) $cardStats['unclaimed']) ?></div>
        <div class="stat-sub">Siap dijual &amp; diaktivasi</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kartu Aktif</div>
        <div class="stat-value success"><?= number_format((int) $cardStats['active']) ?></div>
        <div class="stat-sub">Nonaktif/Suspend: <?= (int) $cardStats['suspended'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Tap Bulan Ini</div>
        <div class="stat-value"><?= number_format((int) $tapMonth['total']) ?></div>
        <div class="stat-sub">NFC: <?= (int) $tapMonth['nfc'] ?> · QR: <?= (int) $tapMonth['qr'] ?></div>
    </div>
</div>

<div class="grid-sidebar">
    <div>
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Aksi Cepat Door-to-Door</h2>
                    <p class="card-desc">Input 1 kartu per toko saat ketemu owner, atau siapkan stok kecil (1–5 kartu).</p>
                </div>
                <div class="btn-group">
                    <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/cards/create')) ?>">+ Aktivasi 1 Toko Baru</a>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards?status=unclaimed')) ?>">Lihat Stok Kosong</a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Top 5 Toko Teraktif (Bulan Ini)</h2>
                    <p class="card-desc">Berdasarkan total tap NFC &amp; scan QR</p>
                </div>
                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards')) ?>">Lihat Semua Kartu</a>
            </div>
            <?php if (empty($topStores)): ?>
                <div class="empty-state">
                    <strong>Belum ada data tap bulan ini</strong>
                    Data tap NFC &amp; QR akan muncul otomatis setelah modul redirect pelanggan dijalankan.
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Toko</th>
                            <th>Kode</th>
                            <th>NFC</th>
                            <th>QR</th>
                            <th>Total</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($topStores as $store): ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('/admin/cards/view?id=' . (int) $store['id'])) ?>" style="font-weight:600;">
                                        <?= e((string) ($store['business_name'] ?: '(Tanpa Nama)')) ?>
                                    </a>
                                </td>
                                <td><span class="code-pill"><?= e((string) $store['code']) ?></span></td>
                                <td><?= number_format((int) $store['nfc_taps']) ?></td>
                                <td><?= number_format((int) $store['qr_taps']) ?></td>
                                <td><strong><?= number_format((int) $store['total_taps']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Batch Produksi Terbaru</h2>
                    <p class="card-desc">Cetak QR Code atau export CSV produksi sekali klik</p>
                </div>
                <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/batches')) ?>">Kelola Batch</a>
            </div>
            <?php if (empty($recentBatches)): ?>
                <div class="empty-state">
                    <strong>Belum ada batch kartu</strong>
                    Buat batch pertama Anda untuk men-generate kode kartu NFC &amp; QR massal beserta PIN aktivasi.
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Batch</th>
                            <th>Tipe</th>
                            <th>Jumlah</th>
                            <th>Aktif</th>
                            <th>Aksi</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recentBatches as $b): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string) $b['batch_code']) ?></strong>
                                    <div class="form-help"><?= e((string) $b['label']) ?></div>
                                </td>
                                <td><span class="badge badge-<?= e((string) $b['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $b['card_type'])) ?></span></td>
                                <td><?= (int) $b['quantity'] ?></td>
                                <td><?= (int) $b['active_count'] ?></td>
                                <td>
                                    <div class="btn-group">
                                        <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/batches/export-csv?id=' . (int) $b['id'])) ?>">CSV</a>
                                        <a class="btn btn-secondary btn-sm" target="_blank" href="<?= e(url('/admin/batches/print?id=' . (int) $b['id'])) ?>">Print QR</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Status Integrasi &amp; Kuota</h2>
                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/settings')) ?>">Detail</a>
            </div>

            <div class="kv-list" style="margin-bottom:16px;">
                <div class="kv-row">
                    <span class="kv-key">Google Places API</span>
                    <span class="kv-val">
                        <?php if ($placesStats['configured']): ?>
                            <span class="badge badge-active">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-unclaimed">Mode Manual</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="kv-row">
                    <span class="kv-key">Cache Places Aktif</span>
                    <span class="kv-val"><?= (int) $placesStats['cache_entries'] ?> query</span>
                </div>
                <div class="kv-row">
                    <span class="kv-key">Hemat dari Cache (Hari ini)</span>
                    <span class="kv-val"><?= (int) $placesStats['today_cache_hits'] ?> req</span>
                </div>
            </div>

            <div style="margin-top:14px;">
                <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:6px;">
                    <span style="color:var(--text-subtle);font-weight:600;">Kuota Places Harian</span>
                    <strong><?= (int) $placesStats['today_calls'] ?> / <?= (int) $placesStats['daily_limit'] ?></strong>
                </div>
                <div class="progress">
                    <div class="progress-bar <?= $barClass ?>" style="width: <?= $dailyPct ?>%;"></div>
                </div>
                <div class="form-help" style="margin-top:6px;">
                    Pemakaian bulan ini: <?= (int) $placesStats['month_calls'] ?> panggilan API (cache hit: <?= (int) $placesStats['month_cache_hits'] ?>).
                </div>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom:8px;">Tahap Sistem</h2>
            <p class="card-desc" style="margin-bottom:12px;">
                Saat ini <strong>Panel Admin</strong> sudah aktif penuh (input &amp; aktivasi 1-by-1 door-to-door, stok kecil NFC &amp; QR, download PNG/SVG, dan Google Autocomplete anti-boros).
            </p>
            <div class="kv-list">
                <div class="kv-row">
                    <span class="kv-key">Admin, 1-by-1, QR, Stok</span>
                    <span class="badge badge-active">Selesai</span>
                </div>
                <div class="kv-row">
                    <span class="kv-key">Redirect /r/{code} (NFC/QR)</span>
                    <span class="badge badge-active">Selesai</span>
                </div>
                <div class="kv-row">
                    <span class="kv-key">Mini Hub &amp; Kelola Link</span>
                    <span class="badge badge-active">Selesai</span>
                </div>
                <div class="kv-row">
                    <span class="kv-key">Portal Pemilik /manage</span>
                    <span class="badge badge-active">Selesai</span>
                </div>
            </div>
        </div>
    </div>
</div>
