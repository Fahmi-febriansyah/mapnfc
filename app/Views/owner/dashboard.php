<?php
use App\Core\Config;

$code = (string) $card['code'];
$maxDaily = 1;
foreach ($dailySeries as $d) {
    if ($d['count'] > $maxDaily) {
        $maxDaily = $d['count'];
    }
}
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="margin-bottom:0;">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span class="code-pill"><?= e($code) ?></span>
                <span class="badge badge-<?= e((string) $card['status']) ?>"><?= e(Config::statusLabel((string) $card['status'])) ?></span>
                <span class="badge badge-<?= e((string) $card['mode']) ?>"><?= e(Config::modeLabel((string) $card['mode'])) ?></span>
            </div>
            <p class="card-desc" style="margin-top:6px;">
                <?= e((string) ($card['business_address'] ?: 'Kelola tampilan & statistik kartu ulasan toko Anda.')) ?>
            </p>
        </div>
        <div class="btn-group">
            <a class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer" href="<?= e(url('/r/' . $code)) ?>">Lihat Halaman Kartu</a>
            <button type="button" class="btn btn-secondary btn-sm" data-copy-text="<?= e($nfcUrl) ?>">Salin Link Kartu</button>
        </div>
    </div>
</div>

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

<div class="card" id="feedbackBox">
    <div class="card-header">
        <div>
            <h2 class="card-title">
                Masukan Pelanggan (Rating 1–3)
                <?php if (($feedbackStats['unread'] ?? 0) > 0): ?>
                    <span class="badge badge-suspended" style="margin-left:6px;"><?= (int) $feedbackStats['unread'] ?> baru</span>
                <?php endif; ?>
            </h2>
            <p class="card-desc">Total: <strong><?= (int) ($feedbackStats['total'] ?? 0) ?></strong> masukan masuk langsung dari halaman Mini Hub.</p>
        </div>
        <?php if (($feedbackStats['unread'] ?? 0) > 0): ?>
            <form method="post" action="<?= e(url('/manage/feedback/read')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="feedback_id" value="0">
                <button type="submit" class="btn btn-secondary btn-sm">Tandai Semua Dibaca</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (empty($feedbacks)): ?>
        <p class="card-desc" style="padding:12px 0;">Belum ada masukan masuk. Saat pelanggan memberi bintang 1–3 dan mengisi form saran, pesannya akan muncul di sini.</p>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:12px;">
            <?php foreach ($feedbacks as $fb):
                $fbUnread = (int) $fb['is_read'] === 0;
                $fbContact = trim((string) ($fb['customer_contact'] ?? ''));
                $replyHref = '';
                $replyLabel = '';
                if ($fbContact !== '') {
                    if (filter_var($fbContact, FILTER_VALIDATE_EMAIL)) {
                        $replyHref = 'mailto:' . $fbContact . '?subject=' . rawurlencode('Tindak Lanjut Masukan — ' . ($card['business_name'] ?: $code));
                        $replyLabel = 'Balas Email';
                    } else {
                        $normContactWa = \App\Core\Security::normalizeWa($fbContact);
                        if (preg_match('/^[0-9]{9,15}$/', $normContactWa)) {
                            $replyHref = 'https://wa.me/' . $normContactWa . '?text=' . rawurlencode('Halo ' . ($fb['customer_name'] ?: 'Kak') . ', terima kasih atas masukannya untuk ' . ($card['business_name'] ?: $code) . '. ');
                            $replyLabel = 'Balas WA';
                        }
                    }
                }
            ?>
                <div style="border:1px solid <?= $fbUnread ? '#f5b93a' : 'var(--border)' ?>;background:<?= $fbUnread ? '#fffdf5' : 'var(--surface-alt)' ?>;border-radius:12px;padding:14px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <span style="color:#f59e0b;font-weight:700;letter-spacing:1px;"><?= str_repeat('★', (int) $fb['rating']) ?><span style="color:#cbd5e1;"><?= str_repeat('★', max(0, 5 - (int) $fb['rating'])) ?></span></span>
                            <strong><?= e((string) ($fb['customer_name'] ?: 'Anonim')) ?></strong>
                            <?php if ($fbUnread): ?>
                                <span class="badge badge-suspended">Baru</span>
                            <?php endif; ?>
                        </div>
                        <span style="font-size:12px;color:var(--text-subtle);"><?= e(date('d/m/Y H:i', strtotime((string) $fb['created_at']))) ?></span>
                    </div>
                    <p style="margin:6px 0 10px;font-size:14px;line-height:1.5;white-space:pre-wrap;"><?= e((string) $fb['message']) ?></p>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                        <span style="font-size:12.5px;color:var(--text-subtle);">
                            <?= $fbContact !== '' ? 'Kontak: <strong>' . e($fbContact) . '</strong>' : 'Tanpa kontak balik' ?>
                        </span>
                        <div class="btn-group">
                            <?php if ($replyHref !== ''): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($replyHref) ?>" target="_blank" rel="noopener noreferrer"><?= e($replyLabel) ?></a>
                            <?php endif; ?>
                            <?php if ($fbUnread): ?>
                                <form method="post" action="<?= e(url('/manage/feedback/read')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Tandai Dibaca</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(url('/manage/feedback/delete')) ?>" data-confirm="Hapus masukan ini?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom:6px;">Pengaturan Mode, Mini Hub &amp; WiFi</h2>
    <p class="card-desc" style="margin-bottom:14px;">Pilih <strong>Direct Redirect</strong> agar pelanggan langsung ke Google Review, atau <strong>Mini Hub</strong> untuk menampilkan menu, medsos &amp; WiFi.</p>

    <form method="post" action="<?= e(url('/manage/settings')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group full">
                <label class="form-label" for="mode">Mode Kartu</label>
                <select class="form-control" id="mode" name="mode">
                    <option value="direct" <?= $card['mode'] === 'direct' ? 'selected' : '' ?>>Langsung ke Google Review (Direct)</option>
                    <option value="hub" <?= $card['mode'] === 'hub' ? 'selected' : '' ?>>Mini Hub (Ulasan + Wi-Fi + Tautan)</option>
                </select>
            </div>
            <div class="form-group full">
                <label class="form-label" for="hub_bio">Keterangan Singkat / Jam Buka (Opsional)</label>
                <input class="form-control" type="text" id="hub_bio" name="hub_bio" value="<?= e((string) ($card['hub_bio'] ?? '')) ?>" maxlength="300" placeholder="Contoh: Buka setiap hari 08.00–22.00 WIB">
            </div>
            <div class="form-group">
                <label class="form-label" for="wifi_ssid">Nama WiFi Toko (Opsional)</label>
                <input class="form-control" type="text" id="wifi_ssid" name="wifi_ssid" value="<?= e((string) ($card['wifi_ssid'] ?? '')) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label class="form-label" for="wifi_password">Password WiFi (Opsional)</label>
                <input class="form-control" type="text" id="wifi_password" name="wifi_password" value="<?= e((string) ($card['wifi_password'] ?? '')) ?>" maxlength="120">
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_wa">WhatsApp Pemilik (Opsional)</label>
                <input class="form-control mono" type="tel" id="owner_wa" name="owner_wa" value="<?= e((string) ($card['owner_wa'] ?? '')) ?>" maxlength="24" placeholder="081234567890">
                <span class="form-help">Untuk tombol kirim masukan langsung via WA di Mini Hub.</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_email">Email Pemilik (Opsional)</label>
                <input class="form-control" type="email" id="owner_email" name="owner_email" value="<?= e((string) ($card['owner_email'] ?? '')) ?>" maxlength="150" placeholder="owner@toko.com">
                <span class="form-help">Untuk tombol kirim masukan langsung via Email di Mini Hub.</span>
            </div>
            <div class="form-group full">
                <label class="form-label" for="target_url">Link Google Review</label>
                <input class="form-control mono" type="url" id="target_url" name="target_url" value="<?= e((string) ($card['target_url'] ?? '')) ?>" maxlength="500">
                <span class="form-help">Hanya mengizinkan HTTPS dari domain resmi Google (<?= e(implode(', ', $allowlist)) ?>).</span>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Tautan Mini Hub</h2>
            <p class="card-desc">Tambahkan tombol Menu, Instagram, TikTok, Website, atau Lokasi Maps. Tombol Google Review selalu tampil di atas.</p>
        </div>
    </div>

    <?php if (!empty($links)): ?>
        <div class="table-wrap" style="margin-bottom:16px;">
            <table class="table">
                <thead><tr><th>Label</th><th>Tipe</th><th>Status</th><th>Klik</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($links as $lnk): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $lnk['label']) ?></strong>
                            <div class="mono" style="font-size:11.5px;color:var(--text-subtle);word-break:break-all;"><?= e((string) $lnk['url']) ?></div>
                        </td>
                        <td><span class="badge badge-direct"><?= e((string) $lnk['type']) ?></span></td>
                        <td>
                            <span class="badge <?= (int) $lnk['is_active'] === 1 ? 'badge-active' : 'badge-suspended' ?>">
                                <?= (int) $lnk['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td><?= (int) $lnk['click_count'] ?></td>
                        <td>
                            <div class="btn-group">
                                <form method="post" action="<?= e(url('/manage/links/toggle')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="link_id" value="<?= (int) $lnk['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm"><?= (int) $lnk['is_active'] === 1 ? 'Matikan' : 'Aktifkan' ?></button>
                                </form>
                                <form method="post" action="<?= e(url('/manage/links/delete')) ?>" data-confirm="Hapus tautan ini?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="link_id" value="<?= (int) $lnk['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/manage/links/add')) ?>" style="background:var(--surface-alt);padding:14px;border-radius:12px;border:1px solid var(--border);">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="owner_link_type">Tipe</label>
                <select class="form-control" id="owner_link_type" name="type">
                    <option value="menu">Menu / Katalog</option>
                    <option value="instagram">Instagram</option>
                    <option value="tiktok">TikTok</option>
                    <option value="website">Website</option>
                    <option value="maps">Lokasi Google Maps</option>
                    <option value="custom">Custom</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_link_sort">Urutan</label>
                <input class="form-control" type="number" id="owner_link_sort" name="sort_order" value="<?= count($links) + 1 ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_link_label">Label Tombol</label>
                <input class="form-control" type="text" id="owner_link_label" name="label" placeholder="Mis. Lihat Menu" maxlength="100" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_link_url">URL Tujuan</label>
                <input class="form-control mono" type="url" id="owner_link_url" name="url" placeholder="https://..." maxlength="500" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">+ Tambah Tautan</button>
    </form>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom:12px;">Ganti Password Portal</h2>
    <form method="post" action="<?= e(url('/manage/password')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group full">
                <label class="form-label" for="current_password">Password Saat Ini</label>
                <input class="form-control" type="password" id="current_password" name="current_password" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="new_password">Password Baru (min. 6 karakter)</label>
                <input class="form-control" type="password" id="new_password" name="new_password" minlength="6" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="confirm_password">Ulangi Password Baru</label>
                <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="6" required>
            </div>
        </div>
        <button type="submit" class="btn btn-secondary btn-sm">Perbarui Password</button>
    </form>
</div>
