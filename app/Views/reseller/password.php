<div class="card" style="max-width:480px;">
    <h2 class="card-title" style="margin-bottom:14px;">Ganti Password Akun Reseller</h2>
    <form method="post" action="<?= e(url('/reseller/password')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="current_password">Password Saat Ini</label>
            <input class="form-control" type="password" id="current_password" name="current_password" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="new_password">Password Baru (min. 6 karakter)</label>
            <input class="form-control" type="password" id="new_password" name="new_password" minlength="6" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="confirm_password">Ulangi Password Baru</label>
            <input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="6" required>
        </div>
        <button type="submit" class="btn btn-primary">Perbarui Password</button>
    </form>
</div>
