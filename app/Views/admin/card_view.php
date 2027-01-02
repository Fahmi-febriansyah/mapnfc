<?php
use App\Core\Config;

$code = (string) $card['code'];
$nfcUrl = Config::nfcUrl($code);
$qrUrl = Config::qrUrl($code);
$maxDaily = 1;
foreach ($dailySeries as $d) {
    if ($d['count'] > $maxDaily) {
        $maxDaily = $d['count'];
    }
}
?>

<?php if (!empty($ownerAccessInfo)):
    $loginUrl = Config::fullUrl('/manage/login');
    $copyBundle = "Portal Pemilik: {$loginUrl}\nKode Kartu: {$ownerAccessInfo['code']}\nPassword: {$ownerAccessInfo['password']}";
?>
    <div class="alert alert-info" style="border-color:#60a5fa;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div>
                <strong style="font-size:15px;">Akses Portal Pemilik (<code>/manage</code>) Siap Diberikan</strong>
                <div style="margin-top:6px;font-size:13.5px;">
                    URL Login: <a href="<?= e(url('/manage/login')) ?>" target="_blank" rel="noopener noreferrer"><?= e($loginUrl) ?></a><br>
                    Kode Kartu: <span class="code-pill"><?= e((string) $ownerAccessInfo['code']) ?></span>
                    &nbsp;·&nbsp; Password: <span class="code-pill"><?= e((string) $ownerAccessInfo['password']) ?></span>
                </div>
                <div class="form-help" style="margin-top:6px;">Password hanya ditampilkan sekali ini. Bisa di-reset kapan saja di panel kanan bawah.</div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-copy-text="<?= e($copyBundle) ?>">Salin Info Login</button>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($resetPinInfo)): ?>
    <div class="pin-reveal">
        <strong style="color:#92400e;">Kartu Direset ke Stok Kosong — <?= e((string) $resetPinInfo['code']) ?></strong>
        <div style="font-size:13px;color:#78350f;margin-top:4px;">PIN internal (untuk aktivasi mandiri jika diperlukan nanti): <span class="mono" style="font-weight:800;"><?= e((string) $resetPinInfo['pin']) ?></span></div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="margin-bottom:0;">
        <div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <span class="code-pill" style="font-size:16px;padding:5px 12px;"><?= e($code) ?></span>
                <span class="badge badge-<?= e((string) $card['status']) ?>"><?= e(Config::statusLabel((string) $card['status'])) ?></span>
                <span class="badge badge-<?= e((string) $card['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $card['card_type'])) ?></span>
                <span class="badge badge-<?= e((string) $card['mode']) ?>"><?= e(Config::modeLabel((string) $card['mode'])) ?></span>
            </div>
            <div class="form-help" style="margin-top:6px;">
                Batch <?= e((string) $card['batch_code']) ?> · Plan: <strong><?= e(strtoupper((string) $card['plan'])) ?></strong>
                <?php if (!empty($card['activated_at'])): ?> · Diaktivasi: <?= e(date('d M Y H:i', strtotime((string) $card['activated_at']))) ?> WIB<?php endif; ?>
            </div>
        </div>
        <div class="btn-group">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards')) ?>">&laquo; Kembali</a>
            <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/cards/edit?id=' . (int) $card['id'])) ?>">Edit Kartu</a>
            <?php if ($card['status'] === 'active'): ?>
                <form method="post" action="<?= e(url('/admin/cards/toggle-status')) ?>" data-confirm="Nonaktifkan (suspend) kartu ini sementara?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">
                    <input type="hidden" name="target_status" value="suspended">
                    <button type="submit" class="btn btn-warning btn-sm">Suspend</button>
                </form>
            <?php elseif ($card['status'] === 'suspended'): ?>
                <form method="post" action="<?= e(url('/admin/cards/toggle-status')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">
                    <input type="hidden" name="target_status" value="active">
                    <button type="submit" class="btn btn-success btn-sm">Aktifkan Lagi</button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/admin/cards/reset')) ?>" data-confirm="RESET kartu <?= e($code) ?> ke Belum Aktif? Semua data bisnis, pemilik, dan link Mini Hub akan dihapus serta PIN baru akan dibuat.">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Reset Kartu</button>
            </form>
        </div>
    </div>
</div>

<div class="grid-sidebar">
    <div>
        <div class="stats-grid" style="grid-template-columns:repeat(4, minmax(0, 1fr));">
            <div class="stat-card">
                <div class="stat-label">Hari Ini</div>
                <div class="stat-value primary"><?= (int) $tapStats['today'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">7 Hari</div>
                <div class="stat-value"><?= (int) $tapStats['last_7d'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">30 Hari</div>
                <div class="stat-value"><?= (int) $tapStats['last_30d'] ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Tap</div>
                <div class="stat-value success"><?= (int) $tapStats['total'] ?></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Grafik Tap 14 Hari Terakhir</h2>
                    <p class="card-desc">NFC: <strong><?= (int) $tapStats['nfc'] ?></strong> · QR: <strong><?= (int) $tapStats['qr'] ?></strong> · Android: <?= (int) $tapStats['android'] ?> · iOS: <?= (int) $tapStats['ios'] ?></p>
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
            <h2 class="card-title" style="margin-bottom:14px;">Informasi Bisnis &amp; Pemilik</h2>
            <div class="kv-list">
                <div class="kv-row"><span class="kv-key">Nama Bisnis</span><span class="kv-val"><?= e((string) ($card['business_name'] ?: '-')) ?></span></div>
                <div class="kv-row"><span class="kv-key">Paket</span><span class="kv-val"><span class="badge <?= e(\App\Core\Package::badgeClass((string) ($card['plan'] ?? 'basic'))) ?>"><?= e(\App\Core\Package::label((string) ($card['plan'] ?? 'basic'))) ?></span></span></div>
                <div class="kv-row"><span class="kv-key">Alamat</span><span class="kv-val"><?= e((string) ($card['business_address'] ?: '-')) ?></span></div>
                <div class="kv-row"><span class="kv-key">Place ID</span><span class="kv-val mono"><?= e((string) ($card['place_id'] ?: '-')) ?></span></div>
                <div class="kv-row">
                    <span class="kv-key">Target Google Review</span>
                    <span class="kv-val">
                        <?php if (!empty($card['target_url'])): ?>
                            <a href="<?= e((string) $card['target_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $card['target_url']) ?></a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </span>
                </div>
                <div class="kv-row"><span class="kv-key">Nama Pemilik</span><span class="kv-val"><?= e((string) ($card['owner_name'] ?: '-')) ?></span></div>
                <div class="kv-row"><span class="kv-key">WhatsApp</span><span class="kv-val mono"><?= e((string) ($card['owner_wa'] ?: '-')) ?></span></div>
                <div class="kv-row"><span class="kv-key">Email</span><span class="kv-val"><?= e((string) ($card['owner_email'] ?: '-')) ?></span></div>
                <div class="kv-row"><span class="kv-key">WiFi Toko</span><span class="kv-val"><?= !empty($card['wifi_ssid']) ? e((string) $card['wifi_ssid']) : '-' ?></span></div>
            </div>
        </div>

        <?php if (!empty($feedbacks)): ?>
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Masukan Pelanggan (<?= count($feedbacks) ?> terbaru)</h2>
                        <p class="card-desc">Kritik &amp; saran dari rating bintang 1–3 pada halaman Mini Hub.</p>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <?php foreach ($feedbacks as $fb): ?>
                        <div style="border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--surface-alt);">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                                <span>
                                    <span style="color:#f59e0b;letter-spacing:1px;"><?= str_repeat('★', (int) $fb['rating']) ?></span>
                                    <strong style="margin-left:6px;"><?= e((string) ($fb['customer_name'] ?: 'Anonim')) ?></strong>
                                    <?php if (!empty($fb['customer_contact'])): ?>
                                        <span style="font-size:12px;color:var(--text-subtle);margin-left:6px;">(<?= e((string) $fb['customer_contact']) ?>)</span>
                                    <?php endif; ?>
                                </span>
                                <span style="font-size:11.5px;color:var(--text-subtle);"><?= e(date('d/m/Y H:i', strtotime((string) $fb['created_at']))) ?></span>
                            </div>
                            <p style="margin:0;font-size:13.5px;line-height:1.45;white-space:pre-wrap;"><?= e((string) $fb['message']) ?></p>
                            <?php if (!empty($fb['attachment_file']) && !empty($fb['attachment_mime'])): ?>
                                <div style="margin-top:8px;">
                                    <a href="<?= e(url('/admin/cards/feedback-attachment?id=' . (int) $fb['id'])) ?>" target="_blank" rel="noopener noreferrer">
                                        <img src="<?= e(url('/admin/cards/feedback-attachment?id=' . (int) $fb['id'])) ?>" alt="Lampiran masukan" style="width:92px;height:92px;object-fit:cover;border-radius:8px;border:1px solid var(--border);display:block;" loading="lazy">
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Tautan Mini Hub</h2>
                    <p class="card-desc">Tampil saat Mode kartu diset ke <strong>Mini Hub</strong>. Tombol utama Google Review selalu tampil paling atas tanpa filter bintang.</p>
                </div>
            </div>
            <?php if (!\App\Core\Package::allowsHub((string) ($card['plan'] ?? 'basic'))): ?>
                <div class="alert alert-info">
                    <strong>Terkunci (Paket 1 · Basic):</strong> Basic hanya mendukung Direct Redirect ke Google Review. Upgrade paket ke <strong>Medium</strong> atau <strong>Pro</strong> melalui menu Edit untuk mengaktifkan Mini Hub &amp; tautan.
                </div>
            <?php else: ?>

            <?php if (!empty($links)): ?>
                <div class="table-wrap" style="margin-bottom:16px;">
                    <table class="table">
                        <thead><tr><th>Label</th><th>Tipe</th><th>Urut</th><th>Status</th><th>Klik</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($links as $lnk): ?>
                            <tr>
                                <td>
                                    <strong><?= e((string) $lnk['label']) ?></strong>
                                    <div class="mono" style="font-size:11.5px;color:var(--text-subtle);word-break:break-all;"><?= e((string) $lnk['url']) ?></div>
                                </td>
                                <td><span class="badge badge-direct"><?= e((string) $lnk['type']) ?></span></td>
                                <td><?= (int) $lnk['sort_order'] ?></td>
                                <td>
                                    <span class="badge <?= (int) $lnk['is_active'] === 1 ? 'badge-active' : 'badge-suspended' ?>">
                                        <?= (int) $lnk['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </td>
                                <td><?= (int) $lnk['click_count'] ?></td>
                                <td>
                                    <div class="btn-group">
                                        <form method="post" action="<?= e(url('/admin/cards/links/toggle')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                            <input type="hidden" name="link_id" value="<?= (int) $lnk['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm"><?= (int) $lnk['is_active'] === 1 ? 'Matikan' : 'Aktifkan' ?></button>
                                        </form>
                                        <form method="post" action="<?= e(url('/admin/cards/links/delete')) ?>" data-confirm="Hapus tautan ini?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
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
            <?php else: ?>
                <p class="form-help" style="margin-bottom:14px;">Belum ada tautan tambahan (Menu, Instagram, TikTok, Maps, Website, dll).</p>
            <?php endif; ?>

            <form method="post" action="<?= e(url('/admin/cards/links/add')) ?>" style="background:var(--surface-alt);padding:14px;border-radius:12px;border:1px solid var(--border);">
                <?= csrf_field() ?>
                <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="link_type">Tipe</label>
                        <select class="form-control" id="link_type" name="type">
                            <option value="menu">Menu / Katalog</option>
                            <option value="instagram">Instagram</option>
                            <option value="tiktok">TikTok</option>
                            <option value="website">Website</option>
                            <option value="maps">Lokasi Google Maps</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="link_sort">Urutan</label>
                        <input class="form-control" type="number" id="link_sort" name="sort_order" value="<?= count($links) + 1 ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="link_label">Label Tombol</label>
                        <input class="form-control" type="text" id="link_label" name="label" placeholder="Mis. Lihat Menu Digital" maxlength="100" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="link_url">URL Tujuan</label>
                        <input class="form-control mono" type="url" id="link_url" name="url" placeholder="https://..." maxlength="500" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">+ Tambah Tautan Mini Hub</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <h2 class="card-title" style="margin-bottom:12px;">URL Produksi (NFC &amp; QR)</h2>

            <div class="form-group">
                <label class="form-label">URL Chip NFC (NTAG213)</label>
                <div class="copy-row">
                    <input class="form-control" id="nfcUrlInput" type="text" readonly value="<?= e($nfcUrl) ?>">
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="#nfcUrlInput">Salin</button>
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">URL QR Code (?s=qr)</label>
                <div class="copy-row">
                    <input class="form-control" id="qrUrlInput" type="text" readonly value="<?= e($qrUrl) ?>">
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="#qrUrlInput">Salin</button>
                </div>
            </div>

            <div class="btn-group" style="margin-top:14px;">
                <a class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer" href="<?= e(url('/r/' . $code)) ?>">Tes Link NFC</a>
                <a class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer" href="<?= e(url('/r/' . $code . '?s=qr')) ?>">Tes Link QR</a>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom:12px;">QR Code Siap Cetak</h2>
            <div class="qr-box" id="cardQrPreview">
                <?= $qrSvg ?>
                <div class="code-pill"><?= e($code) ?></div>
                <div class="btn-group">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards/qr?id=' . (int) $card['id'] . '&download=1&size=800')) ?>">Download SVG</a>
                    <button type="button" class="btn btn-primary btn-sm" data-download-qr-png="#cardQrPreview" data-filename="QR-<?= e($code) ?>.png">Download PNG</button>
                </div>
                <a class="btn btn-primary btn-sm btn-block" target="_blank" href="<?= e(url('/admin/cards/print-a6?id=' . (int) $card['id'])) ?>">Cetak Stand Meja A6</a>
                <a class="btn btn-secondary btn-sm btn-block" target="_blank" href="<?= e(url('/admin/cards/print?id=' . (int) $card['id'])) ?>">Cetak Kartu Kecil</a>
                <span class="form-help" style="text-align:center;">A6 pas untuk stand akrilik kasir (105 × 148 mm).</span>
            </div>
        </div>

        <?php if (!empty($card['wifi_ssid'])):
            $wifiPayload = \App\Core\QrCode::wifiPayload((string) $card['wifi_ssid'], (string) ($card['wifi_password'] ?? ''));
            $wifiQrSvg = \App\Core\QrCode::svg($wifiPayload, 200, 3, '#13342a', '#ffffff');
        ?>
            <div class="card">
                <h2 class="card-title" style="margin-bottom:6px;">QR Wi-Fi Auto-Connect</h2>
                <p class="card-desc" style="margin-bottom:12px;">Scan langsung konek ke <strong><?= e((string) $card['wifi_ssid']) ?></strong> tanpa ketik password.</p>
                <div class="qr-box" id="wifiQrPreview">
                    <?= $wifiQrSvg ?>
                    <button type="button" class="btn btn-primary btn-sm" data-download-qr-png="#wifiQrPreview" data-filename="WIFI-<?= e($code) ?>.png">Download PNG Wi-Fi</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header" style="margin-bottom:10px;">
                <h2 class="card-title">Akses Portal Pemilik (Pro)</h2>
                <?php if (!\App\Core\Package::allowsManage((string) ($card['plan'] ?? 'basic'))): ?>
                    <span class="badge badge-unclaimed">Khusus Pro</span>
                <?php elseif (!empty($card['owner_password_hash'])): ?>
                    <span class="badge badge-active">Aktif</span>
                <?php else: ?>
                    <span class="badge badge-unclaimed">Belum Diatur</span>
                <?php endif; ?>
            </div>
            <?php if (!\App\Core\Package::allowsManage((string) ($card['plan'] ?? 'basic'))): ?>
                <p class="card-desc">Kartu ini memakai <strong><?= e(\App\Core\Package::label((string) ($card['plan'] ?? 'basic'))) ?></strong>. Akses <code>/manage</code>, kotak masuk masukan DB, dan upload foto bukti hanya aktif untuk <strong>Paket 3 · Pro</strong>.</p>
            <?php else: ?>
                <p class="card-desc" style="margin-bottom:12px;">
                    Halaman terpisah (<a href="<?= e(url('/manage/login')) ?>" target="_blank" rel="noopener noreferrer"><code>/manage</code></a>) agar pemilik toko bisa lihat statistik, kotak masuk saran + foto, ganti mode, WiFi &amp; tautan Mini Hub sendiri.
                </p>
                <form method="post" action="<?= e(url('/admin/cards/owner-password')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                    <div class="form-group">
                        <label class="form-label" for="set_owner_password"><?= !empty($card['owner_password_hash']) ? 'Reset Password Pemilik' : 'Buat Password Pemilik' ?></label>
                        <input class="form-control" type="text" id="set_owner_password" name="owner_password" minlength="6" placeholder="Min. 6 karakter" required>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm btn-block"><?= !empty($card['owner_password_hash']) ? 'Reset Password /manage' : 'Aktifkan Akses /manage' ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
