<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

/**
 * Manajemen Akun & Kuota Reseller (Model A: beli kuota di muka) khusus Super Admin.
 */
final class AdminResellerController
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $resellers = $pdo->query(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.reseller_id = r.id) AS total_cards,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.reseller_id = r.id AND c.status = 'active') AS active_cards,
                    (SELECT COUNT(*) FROM `card_taps` t INNER JOIN `cards` c ON c.id = t.card_id WHERE c.reseller_id = r.id) AS total_taps
             FROM `resellers` r
             ORDER BY r.id DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $summary = [
            'count' => count($resellers),
            'active_resellers' => 0,
            'total_quota' => 0,
            'total_used' => 0,
        ];
        foreach ($resellers as $r) {
            if (($r['status'] ?? '') === 'active') {
                $summary['active_resellers']++;
            }
            $summary['total_quota'] += (int) $r['card_quota'];
            $summary['total_used'] += (int) $r['used_cards'];
        }

        Response::view('admin/resellers', [
            'title' => 'Kelola Reseller',
            'activeNav' => 'resellers',
            'resellers' => $resellers,
            'summary' => $summary,
            'loginUrl' => \App\Core\Config::fullUrl('/reseller/login'),
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function create(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/resellers');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $quota = max(0, min(10000, (int) ($_POST['card_quota'] ?? 0)));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            Session::flash('error', 'Isi nama, email valid, dan password minimal 6 karakter.');
            Response::redirect('/admin/resellers');
        }

        $pdo = Database::pdo();
        $dup = $pdo->prepare('SELECT `id` FROM `resellers` WHERE `email` = :e LIMIT 1');
        $dup->execute([':e' => $email]);
        if ($dup->fetchColumn()) {
            Session::flash('error', 'Email reseller tersebut sudah terdaftar.');
            Response::redirect('/admin/resellers');
        }

        $pdo->prepare(
            'INSERT INTO `resellers` (`name`, `email`, `password_hash`, `card_quota`, `used_cards`, `status`, `notes`)
             VALUES (:n, :e, :h, :q, 0, :s, :notes)'
        )->execute([
            ':n' => mb_substr($name, 0, 100, 'UTF-8'),
            ':e' => $email,
            ':h' => Security::hashSecret($password),
            ':q' => $quota,
            ':s' => 'active',
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 255, 'UTF-8') : null,
        ]);

        Logger::info('Reseller baru dibuat', ['email' => $email, 'quota' => $quota]);
        Session::flash('success', 'Reseller "' . $name . '" berhasil dibuat dengan kuota awal ' . $quota . ' kartu.');
        Response::redirect('/admin/resellers');
    }

    public function adjustQuota(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/resellers');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $delta = (int) ($_POST['delta'] ?? 0);
        if ($id <= 0 || $delta === 0 || abs($delta) > 5000) {
            Session::flash('error', 'Jumlah perubahan kuota tidak valid.');
            Response::redirect('/admin/resellers');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Atomic row lock agar top-up/pengurangan kuota tidak bentrok dengan pembuatan kartu reseller
            $stmt = $pdo->prepare('SELECT `name`, `card_quota` FROM `resellers` WHERE `id` = :id FOR UPDATE');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                Session::flash('error', 'Reseller tidak ditemukan.');
                Response::redirect('/admin/resellers');
            }

            $newQuota = max(0, ((int) $row['card_quota']) + $delta);
            $pdo->prepare('UPDATE `resellers` SET `card_quota` = :q WHERE `id` = :id')
                ->execute([':q' => $newQuota, ':id' => $id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Gagal ubah kuota reseller', ['reseller_id' => $id, 'msg' => $e->getMessage()]);
            Session::flash('error', 'Gagal memperbarui kuota reseller.');
            Response::redirect('/admin/resellers');
        }

        Logger::info('Admin ubah kuota reseller', ['reseller_id' => $id, 'delta' => $delta, 'new_quota' => $newQuota]);
        Session::flash('success', 'Kuota "' . $row['name'] . '" diperbarui menjadi ' . $newQuota . ' kartu (' . ($delta > 0 ? '+' . $delta : $delta) . ').');
        Response::redirect('/admin/resellers');
    }

    public function toggleStatus(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/resellers');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $target = (string) ($_POST['target_status'] ?? 'suspended');
        if (!in_array($target, ['active', 'suspended'], true)) {
            $target = 'suspended';
        }

        $stmt = Database::pdo()->prepare('UPDATE `resellers` SET `status` = :s WHERE `id` = :id');
        $stmt->execute([':s' => $target, ':id' => $id]);
        if ($stmt->rowCount() < 1) {
            Session::flash('error', 'Reseller tidak ditemukan atau status tidak berubah.');
            Response::redirect('/admin/resellers');
        }

        Logger::info('Admin ubah status reseller', ['reseller_id' => $id, 'status' => $target]);
        Session::flash('success', 'Status reseller diubah menjadi ' . ($target === 'active' ? 'Aktif' : 'Nonaktif') . '.');
        Response::redirect('/admin/resellers');
    }

    public function resetPassword(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/resellers');
        }

        $id = (int) ($_POST['id'] ?? 0);
        $password = (string) ($_POST['new_password'] ?? '');
        if ($id <= 0 || strlen($password) < 6) {
            Session::flash('error', 'Password baru minimal 6 karakter.');
            Response::redirect('/admin/resellers');
        }

        $stmt = Database::pdo()->prepare('UPDATE `resellers` SET `password_hash` = :h WHERE `id` = :id');
        $stmt->execute([':h' => Security::hashSecret($password), ':id' => $id]);
        if ($stmt->rowCount() < 1) {
            Session::flash('error', 'Reseller tidak ditemukan.');
            Response::redirect('/admin/resellers');
        }

        Logger::info('Admin reset password reseller', ['reseller_id' => $id]);
        Session::flash('success', 'Password reseller berhasil direset.');
        Response::redirect('/admin/resellers');
    }
}
