<?php use App\Core\Config; ?>

<div class="card">
    <form method="get" action="<?= e(url('/reseller/cards')) ?>" class="filter-bar">
        <input class="form-control filter-search" type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari kode atau nama toko...">
        <select class="form-control" name="status">
            <option value="">Semua Status</option>
            <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Aktif</option>
            <option value="suspended" <?= $filters['status'] === 'suspended' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Cari</button>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards')) ?>">Reset</a>
    </form>

    <?php if (empty($cards)): ?>
        <div class="empty-state">
            <strong>Belum ada kartu ditemukan</strong>
            Klik <strong>+ Tambah Kartu</strong> untuk mengaktifkan toko baru.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Toko</th>
                    <th>Tipe</th>
                    <th>Paket</th>
                    <th>Status</th>
                    <th>Tap</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($cards as $c): ?>
                    <tr>
                        <td><span class="code-pill"><?= e((string) $c['code']) ?></span></td>
                        <td>
                            <strong><?= e((string) ($c['business_name'] ?: '-')) ?></strong>
                            <div class="form-help"><?= e((string) ($c['owner_name'] ?: '-')) ?></div>
                        </td>
                        <td><span class="badge badge-<?= e((string) $c['card_type']) ?>"><?= e(Config::cardTypeLabel((string) $c['card_type'])) ?></span></td>
                        <td><span class="badge <?= e(\App\Core\Package::badgeClass((string) ($c['plan'] ?? 'basic'))) ?>"><?= e(\App\Core\Package::shortLabel((string) ($c['plan'] ?? 'basic'))) ?></span></td>
                        <td><span class="badge badge-<?= e((string) $c['status']) ?>"><?= e(Config::statusLabel((string) $c['status'])) ?></span></td>
                        <td><?= (int) $c['total_taps'] ?></td>
                        <td>
                            <div class="btn-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/reseller/cards/view?id=' . (int) $c['id'])) ?>">Detail &amp; QR</a>
                                <a class="btn btn-primary btn-sm" target="_blank" href="<?= e(url('/reseller/cards/print-a6?id=' . (int) $c['id'])) ?>">Print A6</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
