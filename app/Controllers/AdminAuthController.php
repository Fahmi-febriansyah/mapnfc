<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

final class AdminAuthController
{
    public function showLogin(): void
    {
        if (Session::isAdmin()) {
            Response::redirect('/admin');
        }
        Response::view('admin/login', [
            'title' => 'Login Admin',
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/auth');
    }

    public function login(): void
    {
        if (!Security::verifyCsrf()) {
            Session::flash('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
            Response::redirect('/admin/login');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            Session::flash('error', 'Email dan password wajib diisi.');
            Response::redirect('/admin/login');
        }

        // Proteksi brute-force: maks 5 percobaan salah per IP / email dalam 15 menit
        $ipHash = Security::dailyIpHash();
        $ipKey = 'admin_login:ip:' . $ipHash;
        $emailKey = 'admin_login:em:' . hash('sha256', $email);

        $ipCheck = Security::rateLimitCheck($ipKey, 5, 900);
        $emCheck = Security::rateLimitCheck($emailKey, 5, 900);
        if (!$ipCheck['allowed'] || !$emCheck['allowed']) {
            $retry = max($ipCheck['retry_after'], $emCheck['retry_after']);
            $mins = max(1, (int) ceil($retry / 60));
            Session::flash('error', 'Terlalu banyak percobaan login gagal. Coba lagi dalam sekitar ' . $mins . ' menit.');
            Response::redirect('/admin/login');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT `id`, `name`, `email`, `password_hash`, `role` FROM `admin_users` WHERE `email` = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !Security::verifySecret($password, (string) $user['password_hash'])) {
            Security::rateLimitHit($ipKey, 5, 900, 900);
            Security::rateLimitHit($emailKey, 5, 900, 900);
            Logger::warning('Login admin gagal', ['email' => $email]);
            Session::flash('error', 'Email atau password salah.');
            Response::redirect('/admin/login');
        }

        Security::rateLimitReset($ipKey);
        Security::rateLimitReset($emailKey);

        Session::regenerate();
        $_SESSION['admin_user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];

        $pdo->prepare('UPDATE `admin_users` SET `last_login_at` = NOW() WHERE `id` = :id')
            ->execute([':id' => $user['id']]);

        Logger::info('Admin login berhasil', ['id' => $user['id'], 'email' => $user['email']]);
        Response::redirect('/admin');
    }

    public function logout(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin');
        }
        Session::destroy();
        Session::start();
        Session::flash('success', 'Anda telah keluar dari Panel Admin.');
        Response::redirect('/admin/login');
    }
}
