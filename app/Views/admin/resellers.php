<?php use App\Core\Config; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Reseller</div>
        <div class="stat-value primary"><?= (int) $summary['count'] ?></div>
        <div class="stat-sub">Aktif: <?= (int) $summary['active_resellers'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Sisa Kuota Beredar</div>
        <div class="stat-value warning"><?= number_format((int) $summary['total_quota']) ?></div>
        <div class="stat-sub">Slot kartu siap dipakai reseller</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kartu Terjual Reseller</div>
        <div class="stat-value success"><?= number_format((int) $summary['total_used']) ?></div>
        <div class="stat-sub">Total kuota terpakai</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Link Login Reseller</div>
        <div style="margin-top:8px;">
            <a class="btn btn-secondary btn-sm btn-block" target="_blank" href="<?= e(url('/reseller/login')) ?>">Buka /reseller/login</a>
            <button type="button" class="btn btn-primary btn-sm btn-block" style="margin-top:6px;" data-copy-text="<?= e($loginUrl) ?>">Salin Link Login</button>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Tambah Akun Reseller (Model A: Kuota di Muka)</h2>
            <p class="card-desc">Reseller login di halaman terpisah (<code>/reseller</code>). Setiap buat 1 kartu, kuotanya otomatis berkurang 1.</p>
        </div>
    </div>

    <form method="post" action="<?= e(url('/admin/resellers/create')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="res_name">Nama Reseller *</label>
                <input class="form-control" type="text" id="res_name" name="name" placeholder="Mis. Andi Pratama" maxlength="100" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="res_email">Email Login *</label>
                <input class="form-control" type="email" id="res_email" name="email" placeholder="reseller@email.com" maxlength="150" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="res_pass">Password Awal *</label>
                <input class="form-control" type="text" id="res_pass" name="password" minlength="6" placeholder="Min. 6 karakter" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="res_quota">Kuota Kartu Awal</label>
                <input class="form-control" type="number" id="res_quota" name="card_quota" min="0" max="10000" value="5" required>
                <span class="form-help">Mis. bayar 5/10 kartu di muka.</span>
            </div>
            <div class="form-group full">
                <label class="form-label" for="res_notes">Catatan (Opsional)</label>
                <input class="form-control" type="text" id="res_notes" name="notes" placeholder="Mis. Area Jakarta Selatan, lunas transfer BCA" maxlength="255">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">+ Buat Akun Reseller</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Daftar Reseller</h2>
            <p class="card-desc">Top-up kuota, lihat kartu milik reseller, atau nonaktifkan akun kapan saja.</p>
        </div>
    </div>

    <?php if (empty($resellers)): ?>
        <div class="empty-state">
            <strong>Belum ada reseller terdaftar</strong>
            Gunakan form di atas untuk membuat akun reseller pertama.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Reseller</th>
                    <th>Status</th>
                    <th>Sisa Kuota</th>
                    <th>Kartu / Tap</th>
                    <th>Top-Up / Kurangi Kuota</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($resellers as $r): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $r['name']) ?></strong>
                            <div class="mono" style="font-size:11.5px;color:var(--text-subtle);"><?= e((string) $r['email']) ?></div>
                            <?php if (!empty($r['notes'])): ?>
                                <div class="form-help"><?= e((string) $r['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $r['status'] === 'active' ? 'badge-active' : 'badge-suspended' ?>">
                                <?= $r['status'] === 'active' ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td>
                            <strong style="font-size:17px;color:<?= (int) $r['card_quota'] > 0 ? 'var(--primary)' : 'var(--danger)' ?>;">
                                <?= (int) $r['card_quota'] ?>
                            </strong>
                            <div class="form-help">Terpakai: <?= (int) $r['used_cards'] ?></div>
                        </td>
                        <td>
                            <div><?= (int) $r['total_cards'] ?> kartu (<?= (int) $r['active_cards'] ?> aktif)</div>
                            <div class="form-help"><?= number_format((int) $r['total_taps']) ?> total tap</div>
                        </td>
                        <td>
                            <div class="btn-group">
                                <form method="post" action="<?= e(url('/admin/resellers/quota')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="delta" value="5">
                                    <button type="submit" class="btn btn-success btn-sm">+5</button>
                                </form>
                                <form method="post" action="<?= e(url('/admin/resellers/quota')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="delta" value="10">
                                    <button type="submit" class="btn btn-primary btn-sm">+10</button>
                                </form>
                                <form method="post" action="<?= e(url('/admin/resellers/quota')) ?>" style="display:inline-flex;gap:4px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="number" name="delta" class="form-control" style="width:70px;min-height:36px;padding:4px 8px;" placeholder="+/-" required>
                                    <button type="submit" class="btn btn-secondary btn-sm">Set</button>
                                </form>
                            </div>
                        </td>
                        <td>
                            <div class="btn-group">
                                <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/cards?reseller_id=' . (int) $r['id'])) ?>">Lihat Kartu</a>
                                <form method="post" action="<?= e(url('/admin/resellers/toggle')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="target_status" value="<?= $r['status'] === 'active' ? 'suspended' : 'active' ?>">
                                    <button type="submit" class="btn <?= $r['status'] === 'active' ? 'btn-warning' : 'btn-success' ?> btn-sm">
                                        <?= $r['status'] === 'active' ? 'Suspend' : 'Aktifkan' ?>
                                    </button>
                                </form>
                                <form method="post" action="<?= e(url('/admin/resellers/password')) ?>" style="display:inline-flex;gap:4px;" data-confirm="Reset password reseller ini?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <input type="text" name="new_password" class="form-control" style="width:110px;min-height:36px;padding:4px 8px;" placeholder="Pass baru" minlength="6" required>
                                    <button type="submit" class="btn btn-secondary btn-sm">Reset</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
