<?php
use App\Core\Security;

$code = (string) $card['code'];
$filter = (string) ($filter ?? 'all');
$totalFb = (int) ($feedbackStats['total'] ?? 0);
$unreadFb = (int) ($feedbackStats['unread'] ?? 0);
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Kotak Masuk Masukan Pelanggan</h2>
            <p class="card-desc">Total <strong><?= $totalFb ?></strong> kritik/saran (rating 1–3) · <strong><?= $unreadFb ?></strong> belum dibaca.</p>
        </div>
        <?php if ($unreadFb > 0): ?>
            <form method="post" action="<?= e(url('/manage/feedback/read')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="feedback_id" value="0">
                <button type="submit" class="btn btn-secondary btn-sm">Tandai Semua Dibaca</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="fb-filter-bar">
        <a class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/manage/feedbacks')) ?>">Semua (<?= $totalFb ?>)</a>
        <a class="btn btn-sm <?= $filter === 'unread' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/manage/feedbacks?filter=unread')) ?>">Belum Dibaca (<?= $unreadFb ?>)</a>
        <a class="btn btn-sm <?= $filter === '1' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/manage/feedbacks?filter=1')) ?>">★ 1</a>
        <a class="btn btn-sm <?= $filter === '2' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/manage/feedbacks?filter=2')) ?>">★ 2</a>
        <a class="btn btn-sm <?= $filter === '3' ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/manage/feedbacks?filter=3')) ?>">★ 3</a>
    </div>

    <?php if (empty($feedbacks)): ?>
        <p class="card-desc" style="padding:18px 0;text-align:center;">
            Tidak ada masukan pada filter ini. Saat pelanggan memberi bintang 1–3 dan mengisi form saran, pesan &amp; foto lampiran akan muncul di sini.
        </p>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:14px;">
            <?php foreach ($feedbacks as $fb):
                $fbUnread = (int) $fb['is_read'] === 0;
                $fbContact = trim((string) ($fb['customer_contact'] ?? ''));
                $hasAttachment = !empty($fb['attachment_file']) && !empty($fb['attachment_mime']);
                $attUrl = $hasAttachment ? url('/manage/feedbacks/attachment?id=' . (int) $fb['id']) : '';

                $replyHref = '';
                $replyLabel = '';
                if ($fbContact !== '') {
                    if (filter_var($fbContact, FILTER_VALIDATE_EMAIL)) {
                        $replyHref = 'mailto:' . $fbContact . '?subject=' . rawurlencode('Tindak Lanjut Masukan — ' . ($card['business_name'] ?: $code));
                        $replyLabel = 'Balas Email';
                    } else {
                        $normContactWa = Security::normalizeWa($fbContact);
                        if (preg_match('/^[0-9]{9,15}$/', $normContactWa)) {
                            $replyHref = 'https://wa.me/' . $normContactWa . '?text=' . rawurlencode('Halo ' . ($fb['customer_name'] ?: 'Kak') . ', terima kasih atas masukannya untuk ' . ($card['business_name'] ?: $code) . '. ');
                            $replyLabel = 'Balas WA';
                        }
                    }
                }
            ?>
                <div style="border:1px solid <?= $fbUnread ? '#f5b93a' : 'var(--border)' ?>;background:<?= $fbUnread ? '#fffdf5' : 'var(--surface-alt)' ?>;border-radius:14px;padding:16px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <span style="color:#f59e0b;font-weight:700;letter-spacing:1px;font-size:15px;"><?= str_repeat('★', (int) $fb['rating']) ?><span style="color:#cbd5e1;"><?= str_repeat('★', max(0, 5 - (int) $fb['rating'])) ?></span></span>
                            <strong><?= e((string) ($fb['customer_name'] ?: 'Anonim')) ?></strong>
                            <?php if ($fbUnread): ?>
                                <span class="badge badge-suspended">Baru</span>
                            <?php endif; ?>
                        </div>
                        <span style="font-size:12px;color:var(--text-subtle);"><?= e(date('d/m/Y H:i', strtotime((string) $fb['created_at']))) ?></span>
                    </div>

                    <p style="margin:6px 0 12px;font-size:14px;line-height:1.55;white-space:pre-wrap;"><?= e((string) $fb['message']) ?></p>

                    <?php if ($hasAttachment): ?>
                        <div style="margin-bottom:12px;">
                            <img
                                class="fb-thumb"
                                src="<?= e($attUrl) ?>"
                                alt="Lampiran foto masukan"
                                data-lightbox-src="<?= e($attUrl) ?>"
                                loading="lazy"
                            >
                        </div>
                    <?php endif; ?>

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                        <span style="font-size:12.5px;color:var(--text-subtle);">
                            <?= $fbContact !== '' ? 'Kontak: <strong>' . e($fbContact) . '</strong>' : 'Tanpa kontak balik' ?>
                        </span>
                        <div class="btn-group">
                            <?php if ($replyHref !== ''): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e($replyHref) ?>" target="_blank" rel="noopener noreferrer"><?= e($replyLabel) ?></a>
                            <?php endif; ?>
                            <?php if ($fbUnread): ?>
                                <form method="post" action="<?= e(url('/manage/feedback/read')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Tandai Dibaca</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(url('/manage/feedback/delete')) ?>" data-confirm="Hapus masukan ini beserta foto lampirannya?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="feedback_id" value="<?= (int) $fb['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="fb-lightbox" id="fbLightbox" role="dialog" aria-modal="true" aria-label="Preview foto lampiran">
    <button type="button" class="fb-lightbox-close" id="fbLightboxClose" aria-label="Tutup">&times;</button>
    <img id="fbLightboxImg" src="" alt="Preview lampiran masukan">
</div>

<script>
(function () {
    var box = document.getElementById('fbLightbox');
    var img = document.getElementById('fbLightboxImg');
    var closeBtn = document.getElementById('fbLightboxClose');
    if (!box || !img) return;
    function close() { box.classList.remove('open'); img.src = ''; }
    document.querySelectorAll('[data-lightbox-src]').forEach(function (el) {
        el.addEventListener('click', function () {
            img.src = el.getAttribute('data-lightbox-src') || '';
            box.classList.add('open');
        });
    });
    if (closeBtn) closeBtn.addEventListener('click', close);
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
