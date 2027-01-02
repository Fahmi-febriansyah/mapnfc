<?php $placesActive = !empty($placesStats['configured']); ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Edit Kartu <span class="code-pill"><?= e((string) $card['code']) ?></span></h2>
            <p class="card-desc">Perbarui link Google Review, mode Hub, Wi-Fi, atau data toko.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards/view?id=' . (int) $card['id'])) ?>">&laquo; Kembali</a>
    </div>

    <form method="post" action="<?= e(url('/reseller/cards/edit')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">Jenis Kartu</label>
                <select class="form-control" name="card_type">
                    <option value="nfc_qr" <?= $card['card_type'] === 'nfc_qr' ? 'selected' : '' ?>>NFC + QR Code</option>
                    <option value="nfc_only" <?= $card['card_type'] === 'nfc_only' ? 'selected' : '' ?>>NFC Saja</option>
                    <option value="qr_only" <?= $card['card_type'] === 'qr_only' ? 'selected' : '' ?>>QR Code Saja</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="plan">Paket Produk</label>
                <select class="form-control" id="plan" name="plan">
                    <option value="basic" <?= $card['plan'] === 'basic' ? 'selected' : '' ?>>Paket 1 · Basic (Direct saja)</option>
                    <option value="medium" <?= $card['plan'] === 'medium' ? 'selected' : '' ?>>Paket 2 · Medium (Hub jual lepas)</option>
                    <option value="pro" <?= $card['plan'] === 'pro' ? 'selected' : '' ?>>Paket 3 · Pro (Full Service + /manage)</option>
                </select>
                <input type="hidden" id="mode" name="mode" value="<?= e((string) $card['mode']) ?>">
            </div>
        </div>

        <?php if ($placesActive): ?>
            <div class="form-group places-wrap">
                <label class="form-label" for="placesSearchInput">Cari Ulang Lokasi Toko (Opsional)</label>
                <input class="form-control" type="text" id="placesSearchInput" placeholder="Ketik nama toko (min. 3 huruf)..." autocomplete="off">
                <div class="places-dropdown" id="placesDropdown"></div>
                <div class="places-status" id="placesStatus"></div>
            </div>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label class="form-label">Nama Toko *</label>
                <input class="form-control" type="text" id="business_name" name="business_name" value="<?= e((string) ($card['business_name'] ?? '')) ?>" maxlength="160" required>
            </div>
            <div class="form-group">
                <label class="form-label">Nama Pemilik</label>
                <input class="form-control" type="text" name="owner_name" value="<?= e((string) ($card['owner_name'] ?? '')) ?>" maxlength="120">
            </div>
            <div class="form-group full">
                <label class="form-label">Alamat Toko</label>
                <input class="form-control" type="text" id="business_address" name="business_address" value="<?= e((string) ($card['business_address'] ?? '')) ?>" maxlength="255">
            </div>
            <div class="form-group full">
                <label class="form-label">Link Google Review *</label>
                <input class="form-control mono" type="url" id="target_url" name="target_url" value="<?= e((string) ($card['target_url'] ?? '')) ?>" maxlength="500" required>
            </div>
            <div class="form-group full">
                <label class="form-label">Keterangan Singkat / Jam Buka (Opsional)</label>
                <input class="form-control" type="text" name="hub_bio" value="<?= e((string) ($card['hub_bio'] ?? '')) ?>" maxlength="300">
            </div>
            <div class="form-group">
                <label class="form-label">Nama Wi-Fi (Opsional)</label>
                <input class="form-control" type="text" name="wifi_ssid" value="<?= e((string) ($card['wifi_ssid'] ?? '')) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label class="form-label">Password Wi-Fi (Opsional)</label>
                <input class="form-control" type="text" name="wifi_password" value="<?= e((string) ($card['wifi_password'] ?? '')) ?>" maxlength="120">
            </div>
            <div class="form-group">
                <label class="form-label">WhatsApp Pemilik (Opsional)</label>
                <input class="form-control mono" type="tel" name="owner_wa" value="<?= e((string) ($card['owner_wa'] ?? '')) ?>" placeholder="081234567890" maxlength="24">
            </div>
            <div class="form-group">
                <label class="form-label">Email Pemilik (Opsional)</label>
                <input class="form-control" type="email" name="owner_email" value="<?= e((string) ($card['owner_email'] ?? '')) ?>" maxlength="150">
            </div>
        </div>
        <input type="hidden" id="place_id" name="place_id" value="<?= e((string) ($card['place_id'] ?? '')) ?>">
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </form>
</div>
<script>
(function () {
    var planSel = document.getElementById('plan');
    var modeIn = document.getElementById('mode');
    function sync() {
        if (planSel && modeIn) {
            modeIn.value = (planSel.value === 'basic') ? 'direct' : 'hub';
        }
    }
    if (planSel) { planSel.addEventListener('change', sync); sync(); }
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
