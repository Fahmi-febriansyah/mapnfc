<?php
use App\Controllers\TicketController;
$stClass = $ticket['status'] === 'answered' ? 'badge-nfc_only' : ($ticket['status'] === 'closed' ? 'badge-active' : 'badge-unclaimed');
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
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/tickets')) ?>">&laquo; Kembali</a>
    </div>

    <div class="ticket-thread">
        <?php foreach ($messages as $m):
            $isAdmin = ($m['sender_type'] === 'admin');
        ?>
            <div class="ticket-msg <?= $isAdmin ? 'from-admin' : 'from-me' ?>">
                <div class="ticket-msg-head">
                    <span><?= e((string) $m['sender_name']) ?> <?= $isAdmin ? '(Tim Desadroid)' : '(Anda)' ?></span>
                    <span><?= e(date('d M Y H:i', strtotime((string) $m['created_at']))) ?></span>
                </div>
                <div class="ticket-msg-body"><?= e((string) $m['message']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="post" action="<?= e(url('/reseller/tickets/reply')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
        <div class="form-group">
            <label class="form-label" for="res_reply">Kirim Balasan</label>
            <textarea class="form-control" id="res_reply" name="message" rows="3" maxlength="2000" placeholder="Tambahkan pesan atau informasi..." required></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Kirim Balasan</button>
    </form>
</div>
