<?php use App\Controllers\TicketController; ?>

<div class="card">
    <h2 class="card-title" style="margin-bottom:6px;">Buat Tiket Bantuan</h2>
    <p class="card-desc" style="margin-bottom:14px;">Sampaikan kendala teknis, cetak A6, atau permintaan top-up kuota. Bukan chat realtime — tim Desadroid akan membalas di sini.</p>

    <form method="post" action="<?= e(url('/reseller/tickets/create')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="tk_subject">Judul Kendala *</label>
                <input class="form-control" type="text" id="tk_subject" name="subject" minlength="4" maxlength="160" placeholder="Mis. Minta top-up 10 kuota kartu" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="tk_cat">Kategori</label>
                <select class="form-control" id="tk_cat" name="category">
                    <option value="teknis">Teknis / NFC / QR</option>
                    <option value="kuota">Kuota / Top-Up</option>
                    <option value="cetak">Cetak / Stand A6</option>
                    <option value="lainnya">Lainnya</option>
                </select>
            </div>
            <div class="form-group full">
                <label class="form-label" for="tk_card">Kartu Terkait (Opsional)</label>
                <select class="form-control" id="tk_card" name="card_id">
                    <option value="0">— Tidak terkait kartu tertentu —</option>
                    <?php foreach ($myCards as $mc): ?>
                        <option value="<?= (int) $mc['id'] ?>"><?= e((string) $mc['code']) ?> — <?= e((string) ($mc['business_name'] ?: '-')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full">
                <label class="form-label" for="tk_msg">Detail Pesan *</label>
                <textarea class="form-control" id="tk_msg" name="message" rows="4" minlength="5" maxlength="2000" placeholder="Jelaskan kendala atau kebutuhan Anda..." required></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Kirim Tiket</button>
    </form>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom:12px;">Riwayat Tiket Saya</h2>
    <?php if (empty($tickets)): ?>
        <div class="empty-state"><strong>Belum ada tiket</strong>Gunakan form di atas bila ada kendala.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Judul</th><th>Kategori</th><th>Status</th><th>Update</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $t):
                    $stClass = $t['status'] === 'answered' ? 'badge-nfc_only' : ($t['status'] === 'closed' ? 'badge-active' : 'badge-unclaimed');
                ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $t['ticket_code']) ?></span></td>
                        <td><strong><?= e((string) $t['subject']) ?></strong><div class="form-help"><?= (int) $t['msg_count'] ?> pesan</div></td>
                        <td><?= e(TicketController::categoryLabel((string) $t['category'])) ?></td>
                        <td><span class="badge <?= $stClass ?>"><?= e(TicketController::statusLabel((string) $t['status'])) ?></span></td>
                        <td style="font-size:12.5px;"><?= e(date('d M Y H:i', strtotime((string) $t['last_reply_at']))) ?></td>
                        <td><a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/tickets/view?id=' . (int) $t['id'])) ?>">Lihat</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
