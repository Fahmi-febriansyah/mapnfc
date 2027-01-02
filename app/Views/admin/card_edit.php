<?php
use App\Core\Config;
$placesActive = !empty($placesStats['configured']);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Edit Kartu <span class="code-pill"><?= e((string) $card['code']) ?></span></h2>
            <p class="card-desc">Batch <?= e((string) $card['batch_code']) ?> · Cari lokasi via Google Places (anti-boros) atau tempel link manual.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards/view?id=' . (int) $card['id'])) ?>">&laquo; Kembali</a>
    </div>

    <form method="post" action="<?= e(url('/admin/cards/edit')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="status">Status Kartu</label>
                <select class="form-control" id="status" name="status">
                    <option value="unclaimed" <?= $card['status'] === 'unclaimed' ? 'selected' : '' ?>>Belum Aktif (Stok)</option>
                    <option value="active" <?= $card['status'] === 'active' ? 'selected' : '' ?>>Aktif</option>
                    <option value="suspended" <?= $card['status'] === 'suspended' ? 'selected' : '' ?>>Nonaktif (Suspended)</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="mode">Mode Redirect</label>
                <select class="form-control" id="mode" name="mode">
                    <option value="direct" <?= $card['mode'] === 'direct' ? 'selected' : '' ?>>Direct Redirect (HTTP 302)</option>
                    <option value="hub" <?= $card['mode'] === 'hub' ? 'selected' : '' ?>>Mini Hub</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="card_type">Tipe Produk</label>
                <select class="form-control" id="card_type" name="card_type">
                    <option value="nfc_qr" <?= $card['card_type'] === 'nfc_qr' ? 'selected' : '' ?>>Combo NFC + QR</option>
                    <option value="nfc_only" <?= $card['card_type'] === 'nfc_only' ? 'selected' : '' ?>>NFC Saja</option>
                    <option value="qr_only" <?= $card['card_type'] === 'qr_only' ? 'selected' : '' ?>>QR Saja</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="plan">Paket Produk</label>
                <select class="form-control" id="plan" name="plan">
                    <option value="basic" <?= $card['plan'] === 'basic' ? 'selected' : '' ?>>Paket 1 · Basic (Direct saja)</option>
                    <option value="medium" <?= $card['plan'] === 'medium' ? 'selected' : '' ?>>Paket 2 · Medium (Hub jual lepas)</option>
                    <option value="pro" <?= $card['plan'] === 'pro' ? 'selected' : '' ?>>Paket 3 · Pro (Full Service + /manage)</option>
                </select>
                <span class="form-help">Turun dari Pro ke Basic/Medium otomatis mencabut akses /manage.</span>
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--border);margin:18px 0;">

        <h3 class="card-title" style="margin-bottom:10px;">Lokasi Bisnis &amp; Link Google Review</h3>

        <?php if ($placesActive): ?>
            <div class="form-group places-wrap">
                <label class="form-label" for="placesSearchInput">Cari Nama Toko (Google Places Autocomplete)</label>
                <input class="form-control" type="text" id="placesSearchInput" placeholder="Ketik nama toko / kafe / klinik (min. 3 huruf)..." autocomplete="off">
                <div class="places-dropdown" id="placesDropdown"></div>
                <div class="places-status" id="placesStatus">
                    Hemat kuota aktif: debounce 420ms, cache <?= (int) $placesStats['cache_ttl_hours'] ?> jam, sisa kuota harian <?= max(0, (int) $placesStats['daily_limit'] - (int) $placesStats['today_calls']) ?> / <?= (int) $placesStats['daily_limit'] ?>.
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <strong>Mode Input Manual Aktif:</strong> <code>GOOGLE_PLACES_API_KEY</code> belum diisi di file <code>.env</code>. Anda tetap bisa mengisi link Google Review secara manual di bawah, atau isi key di <code>.env</code> untuk mengaktifkan pencarian otomatis.
            </div>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="business_name">Nama Bisnis</label>
                <input class="form-control" type="text" id="business_name" name="business_name" value="<?= e((string) ($card['business_name'] ?? '')) ?>" maxlength="160">
            </div>
            <div class="form-group">
                <label class="form-label" for="place_id">Google Place ID (Opsional)</label>
                <input class="form-control mono" type="text" id="place_id" name="place_id" value="<?= e((string) ($card['place_id'] ?? '')) ?>" maxlength="180" placeholder="Otomatis terisi saat pilih dari Autocomplete">
            </div>
            <div class="form-group full">
                <label class="form-label" for="business_address">Alamat Bisnis</label>
                <input class="form-control" type="text" id="business_address" name="business_address" value="<?= e((string) ($card['business_address'] ?? '')) ?>" maxlength="255">
            </div>
            <div class="form-group full">
                <label class="form-label" for="target_url">URL Google Review Tujuan Akhir</label>
                <input class="form-control mono" type="url" id="target_url" name="target_url" value="<?= e((string) ($card['target_url'] ?? '')) ?>" maxlength="500" placeholder="https://search.google.com/local/writereview?placeid=...">
                <span class="form-help">Hanya mengizinkan <code>https://</code> dari domain resmi: <?= e(implode(', ', $allowlist)) ?>.</span>
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--border);margin:18px 0;">

        <h3 class="card-title" style="margin-bottom:10px;">Data Pemilik &amp; Pengaturan Mini Hub</h3>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="owner_name">Nama Pemilik</label>
                <input class="form-control" type="text" id="owner_name" name="owner_name" value="<?= e((string) ($card['owner_name'] ?? '')) ?>" maxlength="120">
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_wa">WhatsApp Pemilik (Opsional)</label>
                <input class="form-control mono" type="tel" id="owner_wa" name="owner_wa" value="<?= e((string) ($card['owner_wa'] ?? '')) ?>" placeholder="081234567890" maxlength="24">
                <span class="form-help">Untuk tombol terima kritik/saran di Mini Hub.</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_email">Email Pemilik (Opsional)</label>
                <input class="form-control" type="email" id="owner_email" name="owner_email" value="<?= e((string) ($card['owner_email'] ?? '')) ?>" maxlength="150">
            </div>
            <div class="form-group full">
                <label class="form-label" for="hub_bio">Keterangan Singkat / Jam Buka (Opsional)</label>
                <input class="form-control" type="text" id="hub_bio" name="hub_bio" value="<?= e((string) ($card['hub_bio'] ?? '')) ?>" maxlength="300" placeholder="Contoh: Buka setiap hari 08.00–22.00 WIB">
            </div>
            <div class="form-group">
                <label class="form-label" for="wifi_ssid">Nama WiFi (Opsional)</label>
                <input class="form-control" type="text" id="wifi_ssid" name="wifi_ssid" value="<?= e((string) ($card['wifi_ssid'] ?? '')) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label class="form-label" for="wifi_password">Password WiFi (Opsional)</label>
                <input class="form-control" type="text" id="wifi_password" name="wifi_password" value="<?= e((string) ($card['wifi_password'] ?? '')) ?>" maxlength="120">
            </div>
        </div>

        <div class="btn-group" style="margin-top:8px;">
            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            <a class="btn btn-secondary" href="<?= e(url('/admin/cards/view?id=' . (int) $card['id'])) ?>">Batal</a>
        </div>
    </form>
</div>
<script>
(function () {
    var planSel = document.getElementById('plan');
    var modeSel = document.getElementById('mode');
    function sync() {
        var p = planSel.value;
        if (p === 'basic') {
            modeSel.value = 'direct';
        } else if (p === 'medium') {
            modeSel.value = 'hub';
        }
    }
    if (planSel && modeSel) {
        planSel.addEventListener('change', sync);
        sync();
    }
})();
</script>

<?php if ($placesActive): ?>
<script src="<?= e(url('/public/assets/js/places.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.initPlacesAutocomplete({
        inputSelector: '#placesSearchInput',
        dropdownSelector: '#placesDropdown',
        statusSelector: '#placesStatus',
        endpoint: <?= json_encode(url('/api/places-search.php')) ?>,
        csrf: <?= json_encode(csrf_token()) ?>,
        onSelect: function (item) {
            document.getElementById('business_name').value = item.name || '';
            document.getElementById('business_address').value = item.address || '';
            document.getElementById('place_id').value = item.place_id || '';
            document.getElementById('target_url').value = item.review_url || '';
        }
    });
});
</script>
<?php endif; ?>
