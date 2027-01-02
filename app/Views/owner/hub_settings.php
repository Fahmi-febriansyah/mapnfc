<div class="card">
    <h2 class="card-title" style="margin-bottom:6px;">Pengaturan Mode, Mini Hub, Wi-Fi &amp; Kontak</h2>
    <p class="card-desc" style="margin-bottom:14px;">Pilih <strong>Direct Redirect</strong> agar pelanggan langsung ke Google Review, atau <strong>Mini Hub</strong> untuk menampilkan ulasan, form masukan, menu, medsos &amp; Wi-Fi.</p>

    <form method="post" action="<?= e(url('/manage/settings')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group full">
                <label class="form-label" for="mode">Mode Kartu</label>
                <select class="form-control" id="mode" name="mode">
                    <option value="hub" <?= $card['mode'] === 'hub' ? 'selected' : '' ?>>Mini Hub (Ulasan + Form Masukan + Wi-Fi + Tautan)</option>
                    <option value="direct" <?= $card['mode'] === 'direct' ? 'selected' : '' ?>>Langsung ke Google Review (Direct)</option>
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
                <span class="form-help">Untuk tombol cepat Chat WA Owner di Mini Hub.</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_email">Email Pemilik (Opsional)</label>
                <input class="form-control" type="email" id="owner_email" name="owner_email" value="<?= e((string) ($card['owner_email'] ?? '')) ?>" maxlength="150" placeholder="owner@toko.com">
                <span class="form-help">Untuk tombol cepat Email Owner di Mini Hub.</span>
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
