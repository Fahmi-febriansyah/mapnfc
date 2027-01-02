<?php
$quota = (int) ($reseller['card_quota'] ?? 0);
$placesActive = !empty($placesStats['configured']);
?>

<?php if ($quota <= 0): ?>
    <div class="alert alert-error">
        <strong>Kuota kartu Anda 0.</strong> Anda belum dapat membuat kartu baru sampai admin Desadroid melakukan top-up kuota.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Aktivasi 1 Toko Baru</h2>
            <p class="card-desc">Setiap kartu baru otomatis memotong <strong>1 kuota</strong> (sisa saat ini: <strong><?= $quota ?> kartu</strong>).</p>
        </div>
    </div>

    <form method="post" action="<?= e(url('/reseller/cards/create')) ?>">
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="card_type">Jenis Kartu</label>
                <select class="form-control" id="card_type" name="card_type">
                    <option value="nfc_qr">NFC + QR Code</option>
                    <option value="nfc_only">NFC Saja</option>
                    <option value="qr_only">QR Code Saja</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="plan">Paket Produk *</label>
                <select class="form-control" id="plan" name="plan">
                    <option value="basic">Paket 1 · Basic (Direct Google Review saja)</option>
                    <option value="medium">Paket 2 · Medium (Mini Hub jual lepas, tanpa /manage)</option>
                    <option value="pro">Paket 3 · Pro (Full Service + /manage + Masukan)</option>
                </select>
                <input type="hidden" id="mode" name="mode" value="direct">
            </div>
        </div>

        <?php if ($placesActive): ?>
            <div class="form-group places-wrap">
                <label class="form-label" for="placesSearchInput">Cari Nama Toko (Google Places Autocomplete)</label>
                <input class="form-control" type="text" id="placesSearchInput" placeholder="Ketik nama toko / warung / klinik (min. 3 huruf)..." autocomplete="off">
                <div class="places-dropdown" id="placesDropdown"></div>
                <div class="places-status" id="placesStatus">Pilih hasil dari daftar untuk mengisi link Google Review otomatis.</div>
            </div>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="business_name">Nama Toko / Bisnis *</label>
                <input class="form-control" type="text" id="business_name" name="business_name" maxlength="160" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_name">Nama Pemilik (Opsional)</label>
                <input class="form-control" type="text" id="owner_name" name="owner_name" maxlength="120">
            </div>
            <div class="form-group full">
                <label class="form-label" for="business_address">Alamat Toko (Opsional)</label>
                <input class="form-control" type="text" id="business_address" name="business_address" maxlength="255">
            </div>
            <div class="form-group full">
                <label class="form-label" for="target_url">Link Google Review *</label>
                <input class="form-control mono" type="url" id="target_url" name="target_url" maxlength="500" placeholder="https://search.google.com/local/writereview?placeid=..." required>
                <span class="form-help">Hanya mengizinkan HTTPS dari domain resmi Google.</span>
            </div>
            <div class="form-group" id="wifiSsidWrap" hidden>
                <label class="form-label" for="wifi_ssid">Nama Wi-Fi Toko (Opsional)</label>
                <input class="form-control" type="text" id="wifi_ssid" name="wifi_ssid" maxlength="100">
            </div>
            <div class="form-group" id="wifiPassWrap" hidden>
                <label class="form-label" for="wifi_password">Password Wi-Fi (Opsional)</label>
                <input class="form-control" type="text" id="wifi_password" name="wifi_password" maxlength="120">
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_wa">WhatsApp Pemilik (Opsional)</label>
                <input class="form-control mono" type="tel" id="owner_wa" name="owner_wa" placeholder="081234567890" maxlength="24">
            </div>
            <div class="form-group">
                <label class="form-label" for="owner_email">Email Pemilik (Opsional)</label>
                <input class="form-control" type="email" id="owner_email" name="owner_email" maxlength="150">
            </div>
            <div class="form-group full" id="ownerPassWrap" hidden>
                <label class="form-label" for="owner_password">Password Portal /manage (Khusus Paket 3 · Pro)</label>
                <input class="form-control" type="text" id="owner_password" name="owner_password" minlength="6" placeholder="Min. 6 karakter">
                <span class="form-help">Hanya aktif untuk Paket 3 (Pro).</span>
            </div>
        </div>

        <input type="hidden" id="place_id" name="place_id" value="">

        <button type="submit" class="btn btn-primary btn-block" <?= $quota <= 0 ? 'disabled' : '' ?>>
            <?= $quota > 0 ? 'Simpan & Aktifkan Kartu (Potong 1 Kuota)' : 'Kuota Habis — Hubungi Admin' ?>
        </button>
    </form>
</div>
<script>
(function () {
    var planSel = document.getElementById('plan');
    var modeIn = document.getElementById('mode');
    var wSsid = document.getElementById('wifiSsidWrap');
    var wPass = document.getElementById('wifiPassWrap');
    var pWrap = document.getElementById('ownerPassWrap');
    var pIn = document.getElementById('owner_password');
    function sync() {
        var p = planSel.value;
        modeIn.value = (p === 'basic') ? 'direct' : 'hub';
        wSsid.hidden = (p === 'basic');
        wPass.hidden = (p === 'basic');
        pWrap.hidden = (p !== 'pro');
        pIn.disabled = (p !== 'pro');
        if (p !== 'pro') pIn.value = '';
    }
    planSel.addEventListener('change', sync);
    sync();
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
