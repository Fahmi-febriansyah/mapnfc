<?php use App\Core\Config; $placesActive = !empty($placesStats['configured']); ?>

<div class="grid-sidebar">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Aktivasi 1 Toko Baru (Door-to-Door)</h2>
                <p class="card-desc">Isi saat ketemu pemilik toko — langsung jadi URL NFC &amp; QR Code siap pakai.</p>
            </div>
        </div>

        <form method="post" action="<?= e(url('/admin/cards/create')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action_type" value="activate_now">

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
                        <option value="pro">Paket 3 · Pro (Full Service + /manage + Upload Masukan)</option>
                    </select>
                </div>
                <div class="form-group full" id="modeWrap" hidden>
                    <label class="form-label" for="mode">Mode Tujuan</label>
                    <select class="form-control" id="mode" name="mode">
                        <option value="direct">Langsung ke Google Review (Direct)</option>
                        <option value="hub">Mini Hub (Ulasan + Wi-Fi + Tautan)</option>
                    </select>
                    <span class="form-help" id="planRuleHint"></span>
                </div>
            </div>

            <?php if ($placesActive): ?>
                <div class="form-group places-wrap">
                    <label class="form-label" for="placesSearchInput">Cari Nama Toko (Google Places Autocomplete)</label>
                    <input class="form-control" type="text" id="placesSearchInput" placeholder="Ketik nama toko / warung / kafe (min. 3 huruf)..." autocomplete="off">
                    <div class="places-dropdown" id="placesDropdown"></div>
                    <div class="places-status" id="placesStatus">
                        Anti-boros aktif: cache <?= (int) $placesStats['cache_ttl_hours'] ?> jam · sisa kuota hari ini <strong><?= max(0, (int) $placesStats['daily_limit'] - (int) $placesStats['today_calls']) ?> / <?= (int) $placesStats['daily_limit'] ?></strong>.
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    <strong>Mode Manual Aktif:</strong> Isi <code>GOOGLE_PLACES_API_KEY</code> di file <code>.env</code> jika ingin pencarian toko otomatis. Saat ini cukup tempel link Google Review manual di bawah.
                </div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="business_name">Nama Toko / Bisnis *</label>
                    <input class="form-control" type="text" id="business_name" name="business_name" placeholder="Otomatis terisi atau ketik manual" maxlength="160" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="owner_name">Nama Pemilik (Opsional)</label>
                    <input class="form-control" type="text" id="owner_name" name="owner_name" placeholder="Mis. Pak Budi" maxlength="120">
                </div>
                <div class="form-group full">
                    <label class="form-label" for="business_address">Alamat Toko (Opsional)</label>
                    <input class="form-control" type="text" id="business_address" name="business_address" maxlength="255">
                </div>
                <div class="form-group full">
                    <label class="form-label" for="target_url">Link Google Review *</label>
                    <input class="form-control mono" type="url" id="target_url" name="target_url" placeholder="https://search.google.com/local/writereview?placeid=..." maxlength="500" required>
                    <span class="form-help">Terisi otomatis saat memilih toko dari Google, atau tempel manual (hanya HTTPS domain resmi Google).</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="owner_wa">WhatsApp Pemilik (Opsional)</label>
                    <input class="form-control mono" type="tel" id="owner_wa" name="owner_wa" placeholder="081234567890" maxlength="24">
                    <span class="form-help">Untuk tombol terima kritik/saran di Mini Hub.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="owner_email">Email Pemilik (Opsional)</label>
                    <input class="form-control" type="email" id="owner_email" name="owner_email" placeholder="opsional@toko.com" maxlength="150">
                </div>
                <div class="form-group full" id="ownerPassWrap" hidden>
                    <label class="form-label" for="owner_password">Password Portal Pemilik /manage (Khusus Paket 3 · Pro)</label>
                    <input class="form-control" type="text" id="owner_password" name="owner_password" minlength="6" placeholder="Min. 6 karakter untuk login /manage">
                    <span class="form-help">Hanya aktif untuk Paket 3 (Pro). Memberi akses dashboard statistik, kotak masuk saran &amp; lampiran foto.</span>
                </div>
            </div>

            <input type="hidden" id="place_id" name="place_id" value="">
            <input type="hidden" name="code_length" value="7">

            <button type="submit" class="btn btn-primary btn-block" style="margin-top:6px;">
                Simpan &amp; Buat URL NFC + QR Sekarang
            </button>
        </form>
        <script>
        (function () {
            var planSel = document.getElementById('plan');
            var modeSel = document.getElementById('mode');
            var modeWrap = document.getElementById('modeWrap');
            var passWrap = document.getElementById('ownerPassWrap');
            var passInput = document.getElementById('owner_password');
            var hint = document.getElementById('planRuleHint');
            function sync() {
                var p = planSel.value;
                if (p === 'basic') {
                    modeSel.value = 'direct';
                    modeWrap.hidden = true;
                    passWrap.hidden = true;
                    passInput.value = '';
                    passInput.disabled = true;
                } else if (p === 'medium') {
                    modeSel.value = 'hub';
                    modeWrap.hidden = false;
                    hint.textContent = 'Paket Medium dikunci ke Mini Hub (jual lepas, tanpa akses /manage).';
                    passWrap.hidden = true;
                    passInput.value = '';
                    passInput.disabled = true;
                } else {
                    modeSel.value = 'hub';
                    modeWrap.hidden = false;
                    hint.textContent = 'Paket Pro dapat Mini Hub, portal /manage, inbox masukan DB & upload foto bukti.';
                    passWrap.hidden = false;
                    passInput.disabled = false;
                }
            }
            planSel.addEventListener('change', sync);
            sync();
        })();
        </script>
    </div>

    <div>
        <div class="card">
            <h2 class="card-title" style="margin-bottom:6px;">Atau Simpan Stok Kosong (1–5 Kartu)</h2>
            <p class="card-desc" style="margin-bottom:14px;">
                Kalau mau siapin beberapa kartu polos dulu sebelum ketemu toko. Nanti tinggal klik <strong>Aktifkan</strong> di Daftar Kartu.
            </p>
            <form method="post" action="<?= e(url('/admin/cards/create')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action_type" value="stock">
                <input type="hidden" name="code_length" value="7">
                <div class="form-group">
                    <label class="form-label" for="stock_type">Jenis Kartu</label>
                    <select class="form-control" id="stock_type" name="card_type">
                        <option value="nfc_qr">NFC + QR Code</option>
                        <option value="nfc_only">NFC Saja</option>
                        <option value="qr_only">QR Code Saja</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="stock_qty">Jumlah Stok (1–5 / maks 10)</label>
                    <input class="form-control" type="number" id="stock_qty" name="stock_qty" min="1" max="10" value="1" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-block">+ Tambah ke Stok</button>
            </form>
        </div>

        <div class="card">
            <h2 class="card-title" style="margin-bottom:8px;">Alur Praktis Door-to-Door</h2>
            <div class="kv-list" style="font-size:13px;">
                <div class="kv-row"><span class="kv-key">1. Cari Toko</span><span class="kv-val">Google Autocomplete / Manual</span></div>
                <div class="kv-row"><span class="kv-key">2. Tulis NFC</span><span class="kv-val">Salin URL → NFC Tools</span></div>
                <div class="kv-row"><span class="kv-key">3. Siapkan QR</span><span class="kv-val">Download SVG / PNG 1024px</span></div>
                <div class="kv-row"><span class="kv-key">4. Tes &amp; Serahkan</span><span class="kv-val">Coba tap di HP pemilik</span></div>
            </div>
        </div>
    </div>
</div>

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
