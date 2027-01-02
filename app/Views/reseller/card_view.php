<?php
use App\Core\Config;
use App\Core\QrCode;

$code = (string) $card['code'];
$nfcUrl = Config::nfcUrl($code);
$qrUrl = Config::qrUrl($code);
?>

<?php if (!empty($ownerAccessInfo)):
    $loginUrl = Config::fullUrl('/manage/login');
    $copyBundle = "Portal Pemilik: {$loginUrl}\nKode Kartu: {$ownerAccessInfo['code']}\nPassword: {$ownerAccessInfo['password']}";
?>
    <div class="alert alert-info" style="border-color:#60a5fa;">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div>
                <strong style="font-size:15px;">Akses Portal Pemilik (<code>/manage</code>)</strong>
                <div style="margin-top:6px;font-size:13.5px;">
                    URL Login: <a href="<?= e(url('/manage/login')) ?>" target="_blank" rel="noopener noreferrer"><?= e($loginUrl) ?></a><br>
                    Kode Kartu: <span class="code-pill"><?= e((string) $ownerAccessInfo['code']) ?></span>
                    &nbsp;·&nbsp; Password: <span class="code-pill"><?= e((string) $ownerAccessInfo['password']) ?></span>
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-copy-text="<?= e($copyBundle) ?>">Salin Info Login</button>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="margin-bottom:0;">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span class="code-pill" style="font-size:16px;"><?= e($code) ?></span>
                <span class="badge badge-<?= e((string) $card['status']) ?>"><?= e(Config::statusLabel((string) $card['status'])) ?></span>
                <span class="badge badge-<?= e((string) $card['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $card['card_type'])) ?></span>
                <span class="badge badge-<?= e((string) $card['mode']) ?>"><?= e(Config::modeLabel((string) $card['mode'])) ?></span>
            </div>
            <div class="form-help" style="margin-top:6px;">
                <strong><?= e((string) ($card['business_name'] ?: '-')) ?></strong>
                <?= !empty($card['business_address']) ? ' · ' . e((string) $card['business_address']) : '' ?>
            </div>
        </div>
        <div class="btn-group">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards')) ?>">&laquo; Kembali</a>
            <a class="btn btn-primary btn-sm" href="<?= e(url('/reseller/cards/edit?id=' . (int) $card['id'])) ?>">Edit Kartu</a>
        </div>
    </div>
</div>

<div class="grid-sidebar">
    <div>
        <div class="stats-grid" style="grid-template-columns:repeat(4, minmax(0, 1fr));">
            <div class="stat-card"><div class="stat-label">Hari Ini</div><div class="stat-value primary"><?= (int) $tapStats['today'] ?></div></div>
            <div class="stat-card"><div class="stat-label">7 Hari</div><div class="stat-value"><?= (int) $tapStats['last_7d'] ?></div></div>
            <div class="stat-card"><div class="stat-label">NFC / QR</div><div class="stat-value" style="font-size:20px;"><?= (int) $tapStats['nfc'] ?> / <?= (int) $tapStats['qr'] ?></div></div>
            <div class="stat-card"><div class="stat-label">Total Tap</div><div class="stat-value success"><?= (int) $tapStats['total'] ?></div></div>
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom:6px;">Tautan Mini Hub</h2>
            <?php if (!\App\Core\Package::allowsHub((string) ($card['plan'] ?? 'basic'))): ?>
                <div class="alert alert-info"><strong>Terkunci (Paket 1 · Basic):</strong> Basic hanya mendukung Direct Redirect. Upgrade ke Medium atau Pro melalui menu Edit untuk menambah tautan Mini Hub.</div>
            <?php else: ?>
            <p class="card-desc" style="margin-bottom:12px;">Tampil bila Mode kartu diset ke <strong>Mini Hub</strong>.</p>

            <?php if (!empty($links)): ?>
                <div class="table-wrap" style="margin-bottom:14px;">
                    <table class="table">
                        <thead><tr><th>Label</th><th>Tipe</th><th>Status</th><th>Klik</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($links as $lnk): ?>
                            <tr>
                                <td><strong><?= e((string) $lnk['label']) ?></strong><div class="mono" style="font-size:11px;color:var(--text-subtle);word-break:break-all;"><?= e((string) $lnk['url']) ?></div></td>
                                <td><span class="badge badge-direct"><?= e((string) $lnk['type']) ?></span></td>
                                <td><span class="badge <?= (int) $lnk['is_active'] === 1 ? 'badge-active' : 'badge-suspended' ?>"><?= (int) $lnk['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                                <td><?= (int) $lnk['click_count'] ?></td>
                                <td>
                                    <div class="btn-group">
                                        <form method="post" action="<?= e(url('/reseller/cards/links/toggle')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                            <input type="hidden" name="link_id" value="<?= (int) $lnk['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm"><?= (int) $lnk['is_active'] === 1 ? 'Matikan' : 'Aktifkan' ?></button>
                                        </form>
                                        <form method="post" action="<?= e(url('/reseller/cards/links/delete')) ?>" data-confirm="Hapus tautan ini?">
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
            <?php endif; ?>

            <form method="post" action="<?= e(url('/reseller/cards/links/add')) ?>" style="background:var(--surface-alt);padding:14px;border-radius:12px;border:1px solid var(--border);">
                <?= csrf_field() ?>
                <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Tipe</label>
                        <select class="form-control" name="type">
                            <option value="menu">Menu / Katalog</option>
                            <option value="instagram">Instagram</option>
                            <option value="tiktok">TikTok</option>
                            <option value="website">Website</option>
                            <option value="maps">Lokasi Google Maps</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Urutan</label>
                        <input class="form-control" type="number" name="sort_order" value="<?= count($links) + 1 ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Label</label>
                        <input class="form-control" type="text" name="label" placeholder="Mis. Lihat Menu" maxlength="100" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">URL</label>
                        <input class="form-control mono" type="url" name="url" placeholder="https://..." maxlength="500" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">+ Tambah Tautan</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <h2 class="card-title" style="margin-bottom:12px;">URL NFC &amp; QR</h2>
            <div class="form-group">
                <label class="form-label">URL Chip NFC</label>
                <div class="copy-row">
                    <input class="form-control" id="nfcUrlInput" type="text" readonly value="<?= e($nfcUrl) ?>">
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="#nfcUrlInput">Salin</button>
                </div>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label class="form-label">URL QR Code</label>
                <div class="copy-row">
                    <input class="form-control" id="qrUrlInput" type="text" readonly value="<?= e($qrUrl) ?>">
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="#qrUrlInput">Salin</button>
                </div>
            </div>
            <div class="btn-group">
                <a class="btn btn-primary btn-sm" target="_blank" href="<?= e(url('/r/' . $code)) ?>">Tes NFC</a>
                <a class="btn btn-secondary btn-sm" target="_blank" href="<?= e(url('/r/' . $code . '?s=qr')) ?>">Tes QR</a>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom:12px;">QR &amp; Cetak Stand A6</h2>
            <div class="qr-box" id="resQrPreview">
                <?= $qrSvg ?>
                <div class="code-pill"><?= e($code) ?></div>
                <div class="btn-group">
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards/qr?id=' . (int) $card['id'] . '&download=1&size=800')) ?>">SVG</a>
                    <button type="button" class="btn btn-primary btn-sm" data-download-qr-png="#resQrPreview" data-filename="QR-<?= e($code) ?>.png">PNG</button>
                </div>
                <a class="btn btn-primary btn-sm btn-block" target="_blank" href="<?= e(url('/reseller/cards/print-a6?id=' . (int) $card['id'])) ?>">Cetak Stand Meja A6</a>
                <a class="btn btn-secondary btn-sm btn-block" target="_blank" href="<?= e(url('/reseller/cards/print?id=' . (int) $card['id'])) ?>">Cetak Kartu Kecil</a>
            </div>
        </div>

        <?php if (!empty($card['wifi_ssid'])):
            $wifiSvg = QrCode::svg(QrCode::wifiPayload((string) $card['wifi_ssid'], (string) ($card['wifi_password'] ?? '')), 200, 3, '#13342a', '#ffffff');
        ?>
            <div class="card">
                <h2 class="card-title" style="margin-bottom:8px;">QR Wi-Fi Auto-Connect</h2>
                <div class="qr-box" id="resWifiPreview">
                    <?= $wifiSvg ?>
                    <button type="button" class="btn btn-primary btn-sm" data-download-qr-png="#resWifiPreview" data-filename="WIFI-<?= e($code) ?>.png">Download PNG Wi-Fi</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header" style="margin-bottom:8px;">
                <h2 class="card-title">Akses /manage (Paket 3 · Pro)</h2>
                <?php if (!\App\Core\Package::allowsManage((string) ($card['plan'] ?? 'basic'))): ?>
                    <span class="badge badge-unclaimed">Khusus Pro</span>
                <?php else: ?>
                    <span class="badge <?= !empty($card['owner_password_hash']) ? 'badge-active' : 'badge-unclaimed' ?>">
                        <?= !empty($card['owner_password_hash']) ? 'Aktif' : 'Belum Diatur' ?>
                    </span>
                <?php endif; ?>
            </div>
            <?php if (!\App\Core\Package::allowsManage((string) ($card['plan'] ?? 'basic'))): ?>
                <p class="card-desc">Kartu ini memakai <strong><?= e(\App\Core\Package::label((string) ($card['plan'] ?? 'basic'))) ?></strong>. Portal <code>/manage</code> hanya tersedia untuk <strong>Paket 3 · Pro</strong>.</p>
            <?php else: ?>
                <form method="post" action="<?= e(url('/reseller/cards/owner-password')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                    <div class="form-group">
                        <input class="form-control" type="text" name="owner_password" minlength="6" placeholder="Password min. 6 karakter" required>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm btn-block"><?= !empty($card['owner_password_hash']) ? 'Reset Password /manage' : 'Aktifkan Akses /manage' ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
