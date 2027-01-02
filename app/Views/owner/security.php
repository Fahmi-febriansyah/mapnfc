<div class="card">
    <h2 class="card-title" style="margin-bottom:6px;">Ganti Password Portal</h2>
    <p class="card-desc" style="margin-bottom:14px;">Gunakan password minimal 6 karakter yang sulit ditebak untuk menjaga keamanan kotak masuk masukan pelanggan.</p>
    <form method="post" action="<?= e(url('/manage/password')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="form-group full">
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
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Perbarui Password</button>
    </form>
</div>
