<?php use App\Core\Config; ?>

<?php if (!empty($tempStockPins)): ?>
    <div class="pin-reveal">
        <strong style="color:#92400e;">PIN Stok Baru (Sekali Tampil)</strong>
        <div style="font-size:13px;color:#78350f;margin:4px 0 10px;">Catat sekarang bila diperlukan untuk aktivasi mandiri. Setelah halaman ini ditutup, PIN hanya tersimpan sebagai bcrypt hash.</div>
        <div class="table-wrap" style="background:#fff;border-radius:10px;border:1px solid #fcd34d;">
            <table class="table">
                <thead><tr><th>Kode Kartu</th><th>PIN 6 Digit</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($tempStockPins as $tp): ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $tp['code']) ?></span></td>
                        <td class="mono" style="font-weight:800;color:#92400e;"><?= e((string) $tp['pin']) ?></td>
                        <td><a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards/view?id=' . (int) $tp['id'])) ?>">Detail &amp; QR</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <form method="get" action="<?= e(url('/admin/cards')) ?>" class="filter-bar">
        <input class="form-control filter-search" type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari kode kartu, nama toko, atau pemilik...">

        <select class="form-control" name="batch_id">
            <option value="0">Semua Batch</option>
            <?php foreach ($batches as $b): ?>
                <option value="<?= (int) $b['id'] ?>" <?= $filters['batch_id'] === (int) $b['id'] ? 'selected' : '' ?>>
                    <?= e((string) $b['batch_code']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="form-control" name="status">
            <option value="">Semua Status</option>
            <option value="unclaimed" <?= $filters['status'] === 'unclaimed' ? 'selected' : '' ?>>Belum Aktif</option>
            <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Aktif</option>
            <option value="suspended" <?= $filters['status'] === 'suspended' ? 'selected' : '' ?>>Nonaktif</option>
        </select>

        <select class="form-control" name="card_type">
            <option value="">Semua Tipe</option>
            <option value="nfc_qr" <?= $filters['card_type'] === 'nfc_qr' ? 'selected' : '' ?>>NFC + QR</option>
            <option value="nfc_only" <?= $filters['card_type'] === 'nfc_only' ? 'selected' : '' ?>>NFC Saja</option>
            <option value="qr_only" <?= $filters['card_type'] === 'qr_only' ? 'selected' : '' ?>>QR Saja</option>
        </select>

        <select class="form-control" name="mode">
            <option value="">Semua Mode</option>
            <option value="direct" <?= $filters['mode'] === 'direct' ? 'selected' : '' ?>>Direct</option>
            <option value="hub" <?= $filters['mode'] === 'hub' ? 'selected' : '' ?>>Mini Hub</option>
        </select>

        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="<?= e(url('/admin/cards')) ?>" class="btn btn-secondary btn-sm">Reset</a>
    </form>

    <?php if (empty($cards)): ?>
        <div class="empty-state">
            <strong>Tidak ada kartu yang sesuai</strong>
            Coba ubah kata kunci pencarian atau buat batch kartu baru.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Kode</th>
                    <th>Batch</th>
                    <th>Tipe</th>
                    <th>Status</th>
                    <th>Paket</th>
                    <th>Toko / Pemilik</th>
                    <th>Tap</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($cards as $c): ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $c['code']) ?></span></td>
                        <td class="mono" style="font-size:12px;"><?= e((string) $c['batch_code']) ?></td>
                        <td><span class="badge badge-<?= e((string) $c['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $c['card_type'])) ?></span></td>
                        <td><span class="badge badge-<?= e((string) $c['status']) ?>"><?= e(Config::statusLabel((string) $c['status'])) ?></span></td>
                        <td><span class="badge <?= e(\App\Core\Package::badgeClass((string) ($c['plan'] ?? 'basic'))) ?>"><?= e(\App\Core\Package::shortLabel((string) ($c['plan'] ?? 'basic'))) ?></span></td>
                        <td>
                            <?php if (!empty($c['business_name'])): ?>
                                <strong><?= e((string) $c['business_name']) ?></strong>
                                <div class="form-help">
                                    <?= e((string) ($c['owner_name'] ?: '-')) ?>
                                    <?php if (!empty($c['reseller_name'])): ?>
                                        · <span class="badge badge-nfc_qr" style="font-size:10.5px;">Reseller: <?= e((string) $c['reseller_name']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:var(--text-subtle);">— Belum diaktivasi —</span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= number_format((int) $c['total_taps']) ?></strong></td>
                        <td>
                            <div class="btn-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards/view?id=' . (int) $c['id'])) ?>">Detail &amp; QR</a>
                                <?php if ($c['status'] === 'unclaimed'): ?>
                                    <a class="btn btn-success btn-sm" href="<?= e(url('/admin/cards/edit?id=' . (int) $c['id'])) ?>">Aktifkan</a>
                                <?php else: ?>
                                    <a class="btn btn-primary btn-sm" href="<?= e(url('/admin/cards/edit?id=' . (int) $c['id'])) ?>">Edit</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="pagination">
            <span class="form-help">Menampilkan <?= count($cards) ?> dari <?= number_format((int) $pagination['total_rows']) ?> kartu (hal. <?= (int) $pagination['page'] ?>/<?= (int) $pagination['total_pages'] ?>)</span>
            <div class="btn-group">
                <?php
                $buildPageUrl = static function (int $p) use ($filters): string {
                    $qs = array_filter([
                        'q' => $filters['q'],
                        'batch_id' => $filters['batch_id'] ?: null,
                        'reseller_id' => ($filters['reseller_id'] ?? 0) ?: null,
                        'status' => $filters['status'],
                        'card_type' => $filters['card_type'],
                        'mode' => $filters['mode'],
                        'page' => $p,
                    ], static function ($v): bool { return $v !== '' && $v !== null; });
                    return url('/admin/cards?' . http_build_query($qs));
                };
                ?>
                <?php if ($pagination['page'] > 1): ?>
                    <a class="btn btn-secondary btn-sm" href="<?= e($buildPageUrl($pagination['page'] - 1)) ?>">&laquo; Sebelumnya</a>
                <?php endif; ?>
                <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                    <a class="btn btn-secondary btn-sm" href="<?= e($buildPageUrl($pagination['page'] + 1)) ?>">Berikutnya &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
