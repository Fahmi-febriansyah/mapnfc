<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Core\GowaService;
use App\Core\Logger;
use App\Core\PlacesService;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

final class AdminSettingsController
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $admins = $pdo->query('SELECT `id`, `name`, `email`, `role`, `last_login_at`, `created_at` FROM `admin_users` ORDER BY `id` ASC')->fetchAll(PDO::FETCH_ASSOC);

        $placesStats = PlacesService::usageStats();
        $gowaCfg = GowaService::config();

        Response::view('admin/settings', [
            'title' => 'Integrasi & Pengaturan',
            'activeNav' => 'settings',
            'admins' => $admins,
            'placesStats' => $placesStats,
            'gowaCfg' => [
                'ready' => $gowaCfg['ready'],
                'base_url' => $gowaCfg['base_url'],
                'wa_admin' => $gowaCfg['wa_admin'],
                'has_pass' => $gowaCfg['password'] !== '',
            ],
            'allowlist' => Security::googleDomainAllowlist(),
            'phpVersion' => PHP_VERSION,
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function testGowa(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/settings');
        }
        $cfg = GowaService::config();
        if (!$cfg['ready']) {
            Session::flash('error', 'GoWA belum siap: pastikan GOWA_URL, GOWA_PASS, dan WA_ADMIN sudah terisi di .env atau /home/desq9421/apikey/.env.');
            Response::redirect('/admin/settings');
        }
        $res = GowaService::sendText($cfg['wa_admin'], "[Tes Notifikasi] Integrasi GoWA TapReview (Desadroid) berhasil terhubung pada " . date('d M Y H:i') . ' WIB.');
        Session::flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Pesan tes WA berhasil dikirim (' . $res['message'] . ').' : 'Gagal kirim tes WA: ' . $res['message']);
        Response::redirect('/admin/settings');
    }

    public function clearCache(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/settings');
        }
        $mode = (string) ($_POST['mode'] ?? 'expired');
        $deleted = PlacesService::clearCache($mode !== 'all');
        Session::flash('success', $deleted . ' entri cache Google Places berhasil dibersihkan.');
        Response::redirect('/admin/settings');
    }

    public function changePassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/settings');
        }

        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($new) < 8) {
            Session::flash('error', 'Password baru minimal 8 karakter.');
            Response::redirect('/admin/settings');
        }
        if ($new !== $confirm) {
            Session::flash('error', 'Konfirmasi password baru tidak cocok.');
            Response::redirect('/admin/settings');
        }

        $admin = Session::admin();
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `password_hash` FROM `admin_users` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $admin['id']]);
        $hash = (string) ($stmt->fetchColumn() ?: '');

        if (!Security::verifySecret($current, $hash)) {
            Session::flash('error', 'Password saat ini salah.');
            Response::redirect('/admin/settings');
        }

        $pdo->prepare('UPDATE `admin_users` SET `password_hash` = :h WHERE `id` = :id')
            ->execute([':h' => Security::hashSecret($new), ':id' => $admin['id']]);

        Session::regenerate();
        Logger::info('Admin mengganti password', ['admin_id' => $admin['id']]);
        Session::flash('success', 'Password akun Anda berhasil diperbarui.');
        Response::redirect('/admin/settings');
    }

    public function createAdmin(): void
    {
        if (!Security::verifyCsrf() || !Session::isSuperAdmin()) {
            Session::flash('error', 'Hanya Super Admin yang dapat menambah akun admin.');
            Response::redirect('/admin/settings');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'staff');
        if (!in_array($role, ['superadmin', 'staff'], true)) {
            $role = 'staff';
        }

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            Session::flash('error', 'Isi nama, email valid, dan password minimal 8 karakter.');
            Response::redirect('/admin/settings');
        }

        $pdo = Database::pdo();
        $exists = $pdo->prepare('SELECT `id` FROM `admin_users` WHERE `email` = :e LIMIT 1');
        $exists->execute([':e' => $email]);
        if ($exists->fetchColumn()) {
            Session::flash('error', 'Email tersebut sudah terdaftar.');
            Response::redirect('/admin/settings');
        }

        $pdo->prepare('INSERT INTO `admin_users` (`name`, `email`, `password_hash`, `role`) VALUES (:n, :e, :h, :r)')
            ->execute([
                ':n' => mb_substr($name, 0, 100, 'UTF-8'),
                ':e' => $email,
                ':h' => Security::hashSecret($password),
                ':r' => $role,
            ]);

        Logger::info('Admin baru ditambahkan', ['email' => $email, 'role' => $role]);
        Session::flash('success', 'Akun admin "' . $name . '" berhasil ditambahkan.');
        Response::redirect('/admin/settings');
    }
}
