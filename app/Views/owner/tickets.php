<?php use App\Controllers\TicketController; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Bantuan &amp; Tiket</h2>
            <p class="card-desc">Ada kendala dengan kartu, link ulasan, atau Mini Hub? Kirim tiket — tim Desadroid akan membalas di sini.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/manage')) ?>">&laquo; Kembali ke Kartu</a>
    </div>

    <form method="post" action="<?= e(url('/manage/tickets/create')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="own_subject">Judul Kendala *</label>
                <input class="form-control" type="text" id="own_subject" name="subject" minlength="4" maxlength="160" placeholder="Mis. Ganti link Google Maps baru" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="own_cat">Kategori</label>
                <select class="form-control" id="own_cat" name="category">
                    <option value="teknis">Teknis / Kartu / Link</option>
                    <option value="cetak">Cetak / QR / Stand A6</option>
                    <option value="lainnya">Lainnya</option>
                </select>
            </div>
            <div class="form-group full">
                <label class="form-label" for="own_msg">Pesan *</label>
                <textarea class="form-control" id="own_msg" name="message" rows="4" minlength="5" maxlength="2000" placeholder="Jelaskan kendala toko Anda..." required></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Kirim Tiket Bantuan</button>
    </form>
</div>

<div class="card">
    <h2 class="card-title" style="margin-bottom:12px;">Tiket Saya</h2>
    <?php if (empty($tickets)): ?>
        <div class="empty-state"><strong>Belum ada tiket</strong>Semua pesan bantuan Anda akan tampil rapi di sini.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kode</th><th>Judul</th><th>Status</th><th>Update</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $t):
                    $stClass = $t['status'] === 'answered' ? 'badge-nfc_only' : ($t['status'] === 'closed' ? 'badge-active' : 'badge-unclaimed');
                ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $t['ticket_code']) ?></span></td>
                        <td><strong><?= e((string) $t['subject']) ?></strong><div class="form-help"><?= (int) $t['msg_count'] ?> pesan</div></td>
                        <td><span class="badge <?= $stClass ?>"><?= e(TicketController::statusLabel((string) $t['status'])) ?></span></td>
                        <td style="font-size:12.5px;"><?= e(date('d M Y H:i', strtotime((string) $t['last_reply_at']))) ?></td>
                        <td><a class="btn btn-secondary btn-sm" href="<?= e(url('/manage/tickets/view?id=' . (int) $t['id'])) ?>">Lihat</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
