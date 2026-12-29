<?php use App\Core\Config; ?>

<?php if (!empty($tempPins)): ?>
    <div class="pin-reveal">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
            <div>
                <strong style="font-size:15.5px;color:#92400e;">PIN Aktivasi Sekali Tampil — Batch <?= e((string) $tempPins['batch_code']) ?></strong>
                <div style="font-size:13px;color:#78350f;margin-top:4px;">
                    PIN plaintext <strong>tidak disimpan di database</strong> (hanya bcrypt hash). Download CSV produksi atau cetak sheet QR sekarang sebelum membersihkan sesi!
                </div>
            </div>
            <div class="btn-group">
                <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/batches/export-csv?id=' . (int) $tempPins['batch_id'])) ?>">Download CSV (dengan PIN)</a>
                <a class="btn btn-secondary btn-sm" target="_blank" href="<?= e(url('/admin/batches/print?id=' . (int) $tempPins['batch_id'] . '&pin=1')) ?>">Print Sheet + PIN</a>
                <form method="post" action="<?= e(url('/admin/batches/clear-pins')) ?>" data-confirm="Sudah menyimpan CSV/PIN? Setelah dibersihkan, PIN plaintext tidak bisa dilihat lagi.">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-warning btn-sm">Tutup &amp; Hapus PIN</button>
                </form>
            </div>
        </div>

        <?php if (!empty($tempPins['preview'])): ?>
            <div class="table-wrap" style="margin-top:14px;background:#fff;border-radius:10px;border:1px solid #fcd34d;">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <th>PIN 6 Digit</th>
                        <th>URL NFC</th>
                        <th>URL QR</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tempPins['preview'] as $row): ?>
                        <tr>
                            <td><span class="code-pill"><?= e((string) $row['code']) ?></span></td>
                            <td class="mono" style="font-weight:800;color:#92400e;"><?= e((string) $row['pin']) ?></td>
                            <td class="mono" style="font-size:12px;"><?= e((string) $row['nfc_url']) ?></td>
                            <td class="mono" style="font-size:12px;"><?= e((string) $row['qr_url']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ((int) $tempPins['quantity'] > count($tempPins['preview'])): ?>
                <div style="font-size:12px;color:#78350f;margin-top:8px;">
                    Menampilkan 10 dari <?= (int) $tempPins['quantity'] ?> kartu. Unduh CSV untuk mendapatkan seluruh daftar.
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Buat Beberapa Kartu Stok Sekaligus (Opsional)</h2>
            <p class="card-desc">Untuk stok kecil (1–5 kartu) atau kalau sewaktu-waktu ingin cetak beberapa QR dalam satu lembar A4.</p>
        </div>
    </div>

    <form method="post" action="<?= e(url('/admin/batches/create')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="batch_code">Kode Stok / Grup</label>
                <input class="form-control mono" type="text" id="batch_code" name="batch_code" value="<?= e($suggestedCode) ?>" maxlength="32" required>
                <span class="form-help">Contoh: B2026-01 (otomatis dibuatkan)</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="label">Label / Keterangan</label>
                <input class="form-control" type="text" id="label" name="label" placeholder="Contoh: Stok 5 Kartu Januari" maxlength="120" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="card_type">Tipe Produk Kartu</label>
                <select class="form-control" id="card_type" name="card_type">
                    <option value="nfc_qr">Combo NFC + QR Code</option>
                    <option value="nfc_only">NFC Saja</option>
                    <option value="qr_only">QR Code Saja</option>
                </select>
                <span class="form-help">Mendukung kedua jalur NFC &amp; QR terpisah di analitik.</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="quantity">Jumlah Kartu</label>
                <input class="form-control" type="number" id="quantity" name="quantity" min="1" max="1000" value="5" required>
                <span class="form-help">Default 5 kartu untuk stok kecil door-to-door (bisa 1–1.000).</span>
            </div>
            <div class="form-group">
                <label class="form-label" for="code_length">Panjang Kode Kartu</label>
                <select class="form-control" id="code_length" name="code_length">
                    <option value="6">6 karakter</option>
                    <option value="7" selected>7 karakter (direkomendasikan)</option>
                    <option value="8">8 karakter</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="notes">Catatan Produksi (Opsional)</label>
                <input class="form-control" type="text" id="notes" name="notes" placeholder="Mis. vendor cetak PVC matte, chip NTAG213">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Generate Batch &amp; PIN</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Daftar Batch Produksi</h2>
            <p class="card-desc">Total <?= count($batches) ?> batch tercatat</p>
        </div>
    </div>

    <?php if (empty($batches)): ?>
        <div class="empty-state">
            <strong>Belum ada batch yang dibuat</strong>
            Gunakan form di atas untuk menghasilkan kartu NFC &amp; QR siap produksi.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Batch</th>
                    <th>Tipe</th>
                    <th>Jumlah</th>
                    <th>Stok / Aktif / Suspend</th>
                    <th>Dibuat</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($batches as $b): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $b['batch_code']) ?></strong>
                            <div class="form-help"><?= e((string) $b['label']) ?></div>
                            <?php if (!empty($b['notes'])): ?>
                                <div class="form-help" style="font-style:italic;"><?= e((string) $b['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-<?= e((string) $b['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $b['card_type'])) ?></span></td>
                        <td><strong><?= (int) $b['total_cards'] ?></strong></td>
                        <td>
                            <span class="badge badge-unclaimed"><?= (int) $b['unclaimed_count'] ?></span>
                            <span class="badge badge-active"><?= (int) $b['active_count'] ?></span>
                            <span class="badge badge-suspended"><?= (int) $b['suspended_count'] ?></span>
                        </td>
                        <td>
                            <?= e(date('d M Y H:i', strtotime((string) $b['created_at']))) ?>
                            <div class="form-help"><?= e((string) ($b['admin_name'] ?: '-')) ?></div>
                        </td>
                        <td>
                            <div class="btn-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards?batch_id=' . (int) $b['id'])) ?>">Lihat Kartu</a>
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/batches/export-csv?id=' . (int) $b['id'])) ?>">CSV</a>
                                <a class="btn btn-primary btn-sm" target="_blank" href="<?= e(url('/admin/batches/print?id=' . (int) $b['id'])) ?>">Print QR</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
