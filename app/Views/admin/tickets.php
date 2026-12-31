<?php use App\Controllers\TicketController; ?>

<div class="stats-grid" style="grid-template-columns:repeat(3, minmax(0, 1fr));">
    <div class="stat-card">
        <div class="stat-label">Menunggu Balasan</div>
        <div class="stat-value danger"><?= (int) $counts['open'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Sudah Dibalas</div>
        <div class="stat-value primary"><?= (int) $counts['answered'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Selesai / Ditutup</div>
        <div class="stat-value success"><?= (int) $counts['closed'] ?></div>
    </div>
</div>

<div class="card">
    <form method="get" action="<?= e(url('/admin/tickets')) ?>" class="filter-bar">
        <select class="form-control" name="status">
            <option value="">Semua Status</option>
            <option value="open" <?= $filters['status'] === 'open' ? 'selected' : '' ?>>Menunggu</option>
            <option value="answered" <?= $filters['status'] === 'answered' ? 'selected' : '' ?>>Dibalas</option>
            <option value="closed" <?= $filters['status'] === 'closed' ? 'selected' : '' ?>>Selesai</option>
        </select>
        <select class="form-control" name="sender">
            <option value="">Semua Pengirim</option>
            <option value="owner" <?= $filters['sender'] === 'owner' ? 'selected' : '' ?>>Pemilik Toko</option>
            <option value="reseller" <?= $filters['sender'] === 'reseller' ? 'selected' : '' ?>>Reseller</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/tickets')) ?>">Reset</a>
    </form>

    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 14px;margin-bottom:14px;border-radius:10px;background:var(--surface-alt);border:1px solid var(--border);">
        <span class="form-help" style="margin:0;">Cek apakah notifikasi tiket ke WhatsApp admin (GoWA) sudah tersambung:</span>
        <form method="post" action="<?= e(url('/admin/settings/test-gowa')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-success btn-sm">Tes Kirim WA GoWA</button>
        </form>
    </div>

    <?php if (empty($tickets)): ?>
        <div class="empty-state">
            <strong>Belum ada tiket bantuan</strong>
            Tiket dari Pemilik Toko maupun Reseller akan muncul di sini.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Kode</th>
                    <th>Subjek &amp; Kategori</th>
                    <th>Pengirim</th>
                    <th>Status</th>
                    <th>Update</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t):
                    $stClass = $t['status'] === 'open' ? 'badge-suspended' : ($t['status'] === 'answered' ? 'badge-nfc_only' : 'badge-active');
                ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $t['ticket_code']) ?></span></td>
                        <td>
                            <strong><?= e((string) $t['subject']) ?></strong>
                            <div class="form-help"><?= e(TicketController::categoryLabel((string) $t['category'])) ?> · <?= (int) $t['msg_count'] ?> pesan</div>
                        </td>
                        <td>
                            <?php if ($t['sender_type'] === 'reseller'): ?>
                                <span class="badge badge-nfc_qr">Reseller</span>
                                <div class="form-help"><?= e((string) ($t['reseller_name'] ?: '-')) ?></div>
                            <?php else: ?>
                                <span class="badge badge-direct">Toko</span>
                                <div class="form-help"><?= e((string) ($t['business_name'] ?: ($t['card_code'] ?: '-'))) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $stClass ?>"><?= e(TicketController::statusLabel((string) $t['status'])) ?></span></td>
                        <td style="font-size:12.5px;"><?= e(date('d M Y H:i', strtotime((string) $t['last_reply_at']))) ?></td>
                        <td><a class="btn btn-primary btn-sm" href="<?= e(url('/admin/tickets/view?id=' . (int) $t['id'])) ?>">Buka</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
