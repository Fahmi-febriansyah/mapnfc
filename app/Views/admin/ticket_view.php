<?php
use App\Controllers\TicketController;
$stClass = $ticket['status'] === 'open' ? 'badge-suspended' : ($ticket['status'] === 'answered' ? 'badge-nfc_only' : 'badge-active');
?>

<div class="card">
    <div class="card-header">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                <span class="code-pill"><?= e((string) $ticket['ticket_code']) ?></span>
                <span class="badge <?= $stClass ?>"><?= e(TicketController::statusLabel((string) $ticket['status'])) ?></span>
                <span class="badge badge-direct"><?= e(TicketController::categoryLabel((string) $ticket['category'])) ?></span>
            </div>
            <h2 class="card-title" style="font-size:18px;"><?= e((string) $ticket['subject']) ?></h2>
            <p class="card-desc">
                Pengirim: <strong><?= $ticket['sender_type'] === 'reseller' ? 'Reseller · ' . e((string) ($ticket['reseller_name'] ?: '-')) : 'Pemilik Toko · ' . e((string) ($ticket['business_name'] ?: '-')) ?></strong>
                <?php if (!empty($ticket['card_id'])): ?>
                    · <a href="<?= e(url('/admin/cards/view?id=' . (int) $ticket['card_id'])) ?>">Kartu <?= e((string) $ticket['card_code']) ?></a>
                <?php endif; ?>
            </p>
        </div>
        <div class="btn-group">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/tickets')) ?>">&laquo; Kembali</a>
            <?php if ($ticket['status'] !== 'closed'): ?>
                <form method="post" action="<?= e(url('/admin/tickets/status')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                    <input type="hidden" name="status" value="closed">
                    <button type="submit" class="btn btn-warning btn-sm">Tutup Tiket</button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= e(url('/admin/tickets/status')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                    <input type="hidden" name="status" value="open">
                    <button type="submit" class="btn btn-secondary btn-sm">Buka Ulang</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="ticket-thread">
        <?php foreach ($messages as $m):
            $isAdmin = ($m['sender_type'] === 'admin');
        ?>
            <div class="ticket-msg <?= $isAdmin ? 'from-admin from-me' : '' ?>">
                <div class="ticket-msg-head">
                    <span><?= e((string) $m['sender_name']) ?> <?= $isAdmin ? '(Admin)' : '' ?></span>
                    <span><?= e(date('d M Y H:i', strtotime((string) $m['created_at']))) ?></span>
                </div>
                <div class="ticket-msg-body"><?= e((string) $m['message']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="post" action="<?= e(url('/admin/tickets/reply')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
        <div class="form-group">
            <label class="form-label" for="reply_msg">Balas Tiket</label>
            <textarea class="form-control" id="reply_msg" name="message" rows="4" maxlength="2000" placeholder="Tulis jawaban atau solusi..." required></textarea>
        </div>
        <div class="btn-group">
            <button type="submit" name="close_after" value="0" class="btn btn-primary">Kirim Balasan</button>
            <button type="submit" name="close_after" value="1" class="btn btn-success">Balas &amp; Tutup Tiket</button>
        </div>
    </form>
</div>
