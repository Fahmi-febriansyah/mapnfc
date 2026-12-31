<?php
use App\Core\Session;

$dailyPct = 0;
if (($placesStats['daily_limit'] ?? 0) > 0) {
    $dailyPct = min(100, (int) round(($placesStats['today_calls'] / $placesStats['daily_limit']) * 100));
}
$barClass = $dailyPct >= 85 ? 'danger' : ($dailyPct >= 60 ? 'warning' : 'success');
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Google Places API (New) &amp; Filter Anti-Boros</h2>
                <p class="card-desc">Key hanya dibaca di backend dari file <code>.env</code>.</p>
            </div>
            <?php if ($placesStats['configured']): ?>
                <span class="badge badge-active">Terhubung</span>
            <?php else: ?>
                <span class="badge badge-unclaimed">Key Kosong</span>
            <?php endif; ?>
        </div>

        <div class="kv-list" style="margin-bottom:14px;">
            <div class="kv-row"><span class="kv-key">Panggilan API Hari Ini</span><span class="kv-val"><?= (int) $placesStats['today_calls'] ?> / <?= (int) $placesStats['daily_limit'] ?></span></div>
            <div class="kv-row"><span class="kv-key">Dihemat Cache (Hari Ini)</span><span class="kv-val" style="color:var(--success);"><?= (int) $placesStats['today_cache_hits'] ?> req</span></div>
            <div class="kv-row"><span class="kv-key">Diblokir Rate-Limit/Spam</span><span class="kv-val"><?= (int) $placesStats['today_blocked'] ?> req</span></div>
            <div class="kv-row"><span class="kv-key">Total Bulan Ini</span><span class="kv-val"><?= (int) $placesStats['month_calls'] ?> panggilan</span></div>
            <div class="kv-row"><span class="kv-key">Cache Aktif (TTL <?= (int) $placesStats['cache_ttl_hours'] ?> jam)</span><span class="kv-val"><?= (int) $placesStats['cache_entries'] ?> query</span></div>
            <div class="kv-row"><span class="kv-key">Batas Per IP</span><span class="kv-val"><?= (int) $placesStats['rate_per_min'] ?>/mnt · <?= (int) $placesStats['rate_per_hour'] ?>/jam</span></div>
            <div class="kv-row"><span class="kv-key">Filter Wilayah</span><span class="kv-val mono"><?= e(implode(', ', $placesStats['region_codes'])) ?></span></div>
        </div>

        <div style="margin-bottom:16px;">
            <div class="progress"><div class="progress-bar <?= $barClass ?>" style="width: <?= $dailyPct ?>%;"></div></div>
        </div>

        <div class="btn-group">
            <form method="post" action="<?= e(url('/admin/settings/clear-cache')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="mode" value="expired">
                <button type="submit" class="btn btn-secondary btn-sm">Bersihkan Cache Kedaluwarsa</button>
            </form>
            <form method="post" action="<?= e(url('/admin/settings/clear-cache')) ?>" data-confirm="Hapus seluruh cache Google Places?">
                <?= csrf_field() ?>
                <input type="hidden" name="mode" value="all">
                <button type="submit" class="btn btn-warning btn-sm">Reset Semua Cache</button>
            </form>
        </div>

        <?php if ($placesStats['configured']): ?>
            <hr style="border:none;border-top:1px solid var(--border);margin:16px 0;">
            <div class="form-group places-wrap" style="margin-bottom:0;">
                <label class="form-label" for="testPlacesInput">Uji Cepat Autocomplete (terlindungi cache &amp; limit)</label>
                <input class="form-control" type="text" id="testPlacesInput" placeholder="Mis. Kopi Kenangan Jakarta..." autocomplete="off">
                <div class="places-dropdown" id="testPlacesDropdown"></div>
                <div class="places-status" id="testPlacesStatus">Hasil akan memakai cache lokal bila dicari ulang.</div>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Keamanan &amp; Sistem</h2>
                <p class="card-desc">Konfigurasi dibaca dari <code>.env</code>.</p>
            </div>
        </div>

        <div class="kv-list" style="margin-bottom:16px;">
            <div class="kv-row">
                <span class="kv-key">Notifikasi WA Tiket (GoWA)</span>
                <span class="kv-val">
                    <?php if (!empty($gowaCfg['ready'])): ?>
                        <span class="badge badge-active">Siap (Basic Auth)</span>
                    <?php else: ?>
                        <span class="badge badge-unclaimed">Belum Lengkap</span>
                    <?php endif; ?>
                </span>
            </div>
            <?php if (!empty($gowaCfg['base_url'])): ?>
                <div class="kv-row"><span class="kv-key">Server GoWA</span><span class="kv-val mono" style="font-size:12px;"><?= e((string) $gowaCfg['base_url']) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($gowaCfg['wa_admin'])): ?>
                <div class="kv-row"><span class="kv-key">WA Penerima Notif</span><span class="kv-val mono" style="font-size:12px;"><?= e((string) $gowaCfg['wa_admin']) ?></span></div>
            <?php endif; ?>
            <div class="kv-row"><span class="kv-key">Versi PHP</span><span class="kv-val mono"><?= e($phpVersion) ?></span></div>
            <div class="kv-row"><span class="kv-key">Timezone Aplikasi</span><span class="kv-val mono"><?= e(date_default_timezone_get()) ?></span></div>
            <div class="kv-row"><span class="kv-key">Proteksi .env / logs / DB</span><span class="kv-val"><span class="badge badge-active">.htaccess Aktif</span></span></div>
        </div>

        <div style="background:var(--surface-alt);border:1px solid var(--border);border-radius:10px;padding:12px 14px;margin-bottom:14px;">
            <form method="post" action="<?= e(url('/admin/settings/test-gowa')) ?>" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <?= csrf_field() ?>
                <div style="min-width:0;">
                    <strong style="font-size:13px;">Tes Koneksi WhatsApp GoWA</strong>
                    <div class="form-help">
                        <?= !empty($gowaCfg['ready'])
                            ? 'Kirim pesan percobaan ke ' . e((string) $gowaCfg['wa_admin']) . '.'
                            : 'Isi GOWA_URL, GOWA_PASS, dan WA_ADMIN di .env dulu.' ?>
                    </div>
                </div>
                <button type="submit" class="btn <?= !empty($gowaCfg['ready']) ? 'btn-success' : 'btn-secondary' ?> btn-sm">Tes Kirim WA</button>
            </form>
        </div>

        <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Allowlist Domain Google Review</label>
            <div class="form-help"><?= e(implode(', ', $allowlist)) ?></div>
        </div>
    </div>
</div>

<div class="grid-2" style="margin-top:20px;">
    <div class="card">
        <h2 class="card-title" style="margin-bottom:14px;">Ganti Password Akun Saya</h2>
        <form method="post" action="<?= e(url('/admin/settings/password')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label class="form-label" for="current_password">Password Saat Ini</label>
                <input class="form-control" type="password" id="current_password" name="current_password" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="new_password">Password Baru (min. 8 karakter)</label>
                <input class="form-control" type="password" id="new_password" name="new_password" minlength="8" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="confirm_password">Ulangi Password Baru</label>
                <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="8" required>
            </div>
            <button type="submit" class="btn btn-primary">Perbarui Password</button>
        </form>
    </div>

    <div class="card">
        <h2 class="card-title" style="margin-bottom:14px;">Daftar Akun Admin</h2>
        <div class="table-wrap" style="margin-bottom:16px;">
            <table class="table">
                <thead><tr><th>Nama</th><th>Email</th><th>Role</th></tr></thead>
                <tbody>
                <?php foreach ($admins as $a): ?>
                    <tr>
                        <td><strong><?= e((string) $a['name']) ?></strong></td>
                        <td class="mono" style="font-size:12px;"><?= e((string) $a['email']) ?></td>
                        <td><span class="badge <?= $a['role'] === 'superadmin' ? 'badge-active' : 'badge-direct' ?>"><?= e((string) $a['role']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (Session::isSuperAdmin()): ?>
            <hr style="border:none;border-top:1px solid var(--border);margin:14px 0;">
            <h3 class="card-title" style="font-size:14px;margin-bottom:10px;">Tambah Admin Baru</h3>
            <form method="post" action="<?= e(url('/admin/settings/admins')) ?>">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="admin_name">Nama</label>
                        <input class="form-control" type="text" id="admin_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_role">Role</label>
                        <select class="form-control" id="admin_role" name="role">
                            <option value="staff">Staff</option>
                            <option value="superadmin">Super Admin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_email">Email</label>
                        <input class="form-control" type="email" id="admin_email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_pass">Password</label>
                        <input class="form-control" type="password" id="admin_pass" name="password" minlength="8" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Tambah Admin</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($placesStats['configured']): ?>
<script src="<?= e(url('/public/assets/js/places.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.initPlacesAutocomplete({
        inputSelector: '#testPlacesInput',
        dropdownSelector: '#testPlacesDropdown',
        statusSelector: '#testPlacesStatus',
        endpoint: <?= json_encode(url('/api/places-search.php')) ?>,
        csrf: <?= json_encode(csrf_token()) ?>,
        onSelect: function (item) {
            document.getElementById('testPlacesInput').value = item.name + ' (' + item.place_id + ')';
        }
    });
});
</script>
<?php endif; ?>
