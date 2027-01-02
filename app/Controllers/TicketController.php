<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\GowaService;
use App\Core\Logger;
use App\Core\Package;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use PDO;

/**
 * Sistem Tiket Bantuan (non-realtime) untuk Pemilik Toko (/manage),
 * Reseller (/reseller), dan Super Admin (/admin).
 * Isolasi kepemilikan dicek ketat pada setiap query.
 */
final class TicketController
{
    private const CATEGORIES = ['teknis', 'cetak', 'kuota', 'lainnya'];
    private const STATUSES = ['open', 'answered', 'closed'];

    public static function openCount(): int
    {
        try {
            $stmt = Database::pdo()->query("SELECT COUNT(*) FROM `support_tickets` WHERE `status` = 'open'");
            return $stmt ? (int) $stmt->fetchColumn() : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function statusLabel(string $status): string
    {
        switch ($status) {
            case 'answered':
                return 'Dibalas';
            case 'closed':
                return 'Selesai';
            default:
                return 'Menunggu';
        }
    }

    public static function categoryLabel(string $cat): string
    {
        switch ($cat) {
            case 'cetak':
                return 'Cetak / QR / A6';
            case 'kuota':
                return 'Kuota / Top-Up';
            case 'lainnya':
                return 'Lainnya';
            default:
                return 'Teknis / NFC';
        }
    }

    // ==================== ADMIN (/admin/tickets) ====================

    public function adminIndex(): void
    {
        $pdo = Database::pdo();
        $status = (string) ($_GET['status'] ?? '');
        $senderType = (string) ($_GET['sender'] ?? '');

        $where = [];
        $params = [];
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        if (in_array($senderType, ['owner', 'reseller'], true)) {
            $where[] = 't.sender_type = :stype';
            $params[':stype'] = $senderType;
        }
        $whereSql = empty($where) ? '' : ('WHERE ' . implode(' AND ', $where));

        $sql = "SELECT t.*, c.code AS card_code, c.business_name, r.name AS reseller_name,
                       (SELECT COUNT(*) FROM `support_messages` m WHERE m.ticket_id = t.id) AS msg_count
                FROM `support_tickets` t
                LEFT JOIN `cards` c ON c.id = t.card_id
                LEFT JOIN `resellers` r ON r.id = t.reseller_id
                {$whereSql}
                ORDER BY (t.status = 'open') DESC, t.last_reply_at DESC
                LIMIT 100";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $counts = ['open' => 0, 'answered' => 0, 'closed' => 0];
        $cStmt = $pdo->query('SELECT `status`, COUNT(*) AS cnt FROM `support_tickets` GROUP BY `status`');
        if ($cStmt) {
            foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $k = (string) $row['status'];
                if (isset($counts[$k])) {
                    $counts[$k] = (int) $row['cnt'];
                }
            }
        }

        Response::view('admin/tickets', [
            'title' => 'Tiket Bantuan',
            'activeNav' => 'tickets',
            'tickets' => $tickets,
            'counts' => $counts,
            'filters' => ['status' => $status, 'sender' => $senderType],
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function adminShow(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $ticket = $this->findTicketFull($id);
        if (!$ticket) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/admin/tickets');
        }

        Response::view('admin/ticket_view', [
            'title' => 'Tiket ' . $ticket['ticket_code'],
            'activeNav' => 'tickets',
            'ticket' => $ticket,
            'messages' => $this->loadMessages($id),
            'flashes' => Session::consumeFlashes(),
        ]);
    }

    public function adminReply(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/tickets');
        }
        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $closeAfter = (($_POST['close_after'] ?? '0') === '1');

        if ($id <= 0 || mb_strlen($message, 'UTF-8') < 2 || mb_strlen($message, 'UTF-8') > 2000) {
            Session::flash('error', 'Isi balasan antara 2 sampai 2.000 karakter.');
            Response::redirect('/admin/tickets/view?id=' . $id);
        }

        $ticket = $this->findTicketFull($id);
        if (!$ticket) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/admin/tickets');
        }

        $admin = Session::admin();
        $senderName = (string) ($admin['name'] ?? 'Admin Desadroid');
        $newStatus = $closeAfter ? 'closed' : 'answered';

        $this->appendMessage($id, 'admin', $senderName, $message, $newStatus);
        Logger::info('Admin membalas tiket', ['ticket_id' => $id, 'status' => $newStatus]);
        Session::flash('success', $closeAfter ? 'Balasan terkirim dan tiket ditutup.' : 'Balasan terkirim ke pengirim.');
        Response::redirect('/admin/tickets/view?id=' . $id);
    }

    public function adminStatus(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/admin/tickets');
        }
        $id = (int) ($_POST['ticket_id'] ?? 0);
        $target = (string) ($_POST['status'] ?? 'closed');
        if (!in_array($target, self::STATUSES, true)) {
            $target = 'closed';
        }
        Database::pdo()->prepare('UPDATE `support_tickets` SET `status` = :s WHERE `id` = :id')
            ->execute([':s' => $target, ':id' => $id]);
        Session::flash('success', 'Status tiket diperbarui menjadi ' . self::statusLabel($target) . '.');
        Response::redirect('/admin/tickets/view?id=' . $id);
    }

    // ==================== RESELLER (/reseller/tickets) ====================

    public function resellerIndex(): void
    {
        $reseller = $this->requireActiveReseller();
        $rid = (int) $reseller['id'];
        $pdo = Database::pdo();

        $tStmt = $pdo->prepare(
            "SELECT t.*, c.code AS card_code, c.business_name,
                    (SELECT COUNT(*) FROM `support_messages` m WHERE m.ticket_id = t.id) AS msg_count
             FROM `support_tickets` t
             LEFT JOIN `cards` c ON c.id = t.card_id
             WHERE t.reseller_id = :rid AND t.sender_type = 'reseller'
             ORDER BY (t.status = 'answered') DESC, t.last_reply_at DESC
             LIMIT 100"
        );
        $tStmt->execute([':rid' => $rid]);

        $cStmt = $pdo->prepare('SELECT `id`, `code`, `business_name` FROM `cards` WHERE `reseller_id` = :rid ORDER BY `id` DESC LIMIT 100');
        $cStmt->execute([':rid' => $rid]);

        Response::view('reseller/tickets', [
            'title' => 'Tiket Bantuan',
            'activeNav' => 'tickets',
            'reseller' => $reseller,
            'tickets' => $tStmt->fetchAll(PDO::FETCH_ASSOC),
            'myCards' => $cStmt->fetchAll(PDO::FETCH_ASSOC),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function resellerCreate(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/tickets');
        }
        $reseller = $this->requireActiveReseller();
        $rid = (int) $reseller['id'];

        $subject = trim((string) ($_POST['subject'] ?? ''));
        $category = (string) ($_POST['category'] ?? 'teknis');
        $cardId = (int) ($_POST['card_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));

        if (!in_array($category, self::CATEGORIES, true)) {
            $category = 'teknis';
        }
        if (mb_strlen($subject, 'UTF-8') < 4 || mb_strlen($message, 'UTF-8') < 5 || mb_strlen($message, 'UTF-8') > 2000) {
            Session::flash('error', 'Judul minimal 4 karakter dan pesan 5–2.000 karakter.');
            Response::redirect('/reseller/tickets');
        }

        // Anti-spam: maks 10 tiket per jam per reseller
        $rlKey = 'ticket:reseller:' . $rid;
        if (!Security::rateLimitCheck($rlKey, 10, 3600)['allowed']) {
            Session::flash('error', 'Terlalu banyak tiket dalam 1 jam. Silakan tunggu sebentar.');
            Response::redirect('/reseller/tickets');
        }

        $pdo = Database::pdo();
        $verifiedCardId = null;
        if ($cardId > 0) {
            $chk = $pdo->prepare('SELECT `id` FROM `cards` WHERE `id` = :cid AND `reseller_id` = :rid LIMIT 1');
            $chk->execute([':cid' => $cardId, ':rid' => $rid]);
            $verifiedCardId = $chk->fetchColumn() ? $cardId : null;
        }

        Security::rateLimitHit($rlKey, 10, 3600, 1800);
        $ticketId = $this->createTicket('reseller', $verifiedCardId, $rid, $subject, $category, (string) $reseller['name'], $message);
        GowaService::notifyAdminTicket([
            'is_reply' => false,
            'ticket_id' => $ticketId,
            'ticket_code' => $this->lookupTicketCode($ticketId),
            'sender_type' => 'reseller',
            'sender_name' => (string) $reseller['name'],
            'category_label' => self::categoryLabel($category),
            'subject' => $subject,
            'message' => $message,
        ]);
        Logger::info('Reseller buat tiket', ['reseller_id' => $rid, 'ticket_id' => $ticketId]);
        Session::flash('success', 'Tiket bantuan berhasil dikirim. Admin akan segera membalas.');
        Response::redirect('/reseller/tickets/view?id=' . $ticketId);
    }

    public function resellerShow(): void
    {
        $reseller = $this->requireActiveReseller();
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = Database::pdo()->prepare(
            "SELECT t.*, c.code AS card_code, c.business_name
             FROM `support_tickets` t
             LEFT JOIN `cards` c ON c.id = t.card_id
             WHERE t.id = :id AND t.reseller_id = :rid AND t.sender_type = 'reseller'
             LIMIT 1"
        );
        $stmt->execute([':id' => $id, ':rid' => (int) $reseller['id']]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/reseller/tickets');
        }

        Response::view('reseller/ticket_view', [
            'title' => 'Tiket ' . $ticket['ticket_code'],
            'activeNav' => 'tickets',
            'reseller' => $reseller,
            'ticket' => $ticket,
            'messages' => $this->loadMessages($id),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/reseller');
    }

    public function resellerReply(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/reseller/tickets');
        }
        $reseller = $this->requireActiveReseller();
        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));

        if ($id <= 0 || mb_strlen($message, 'UTF-8') < 2 || mb_strlen($message, 'UTF-8') > 2000) {
            Session::flash('error', 'Isi pesan antara 2 sampai 2.000 karakter.');
            Response::redirect('/reseller/tickets/view?id=' . $id);
        }

        $chk = Database::pdo()->prepare("SELECT `id`, `ticket_code`, `subject`, `category` FROM `support_tickets` WHERE `id` = :id AND `reseller_id` = :rid AND `sender_type` = 'reseller' LIMIT 1");
        $chk->execute([':id' => $id, ':rid' => (int) $reseller['id']]);
        $tRow = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$tRow) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/reseller/tickets');
        }

        $this->appendMessage($id, 'reseller', (string) $reseller['name'], $message, 'open');
        GowaService::notifyAdminTicket([
            'is_reply' => true,
            'ticket_id' => $id,
            'ticket_code' => (string) $tRow['ticket_code'],
            'sender_type' => 'reseller',
            'sender_name' => (string) $reseller['name'],
            'category_label' => self::categoryLabel((string) $tRow['category']),
            'subject' => (string) $tRow['subject'],
            'message' => $message,
        ]);
        Session::flash('success', 'Balasan terkirim.');
        Response::redirect('/reseller/tickets/view?id=' . $id);
    }

    // ==================== OWNER (/manage/tickets) ====================

    public function ownerIndex(): void
    {
        $owner = $this->requireOwner();
        $cid = (int) $owner['id'];

        $stmt = Database::pdo()->prepare(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM `support_messages` m WHERE m.ticket_id = t.id) AS msg_count
             FROM `support_tickets` t
             WHERE t.card_id = :cid AND t.sender_type = 'owner'
             ORDER BY (t.status = 'answered') DESC, t.last_reply_at DESC
             LIMIT 100"
        );
        $stmt->execute([':cid' => $cid]);

        Response::view('owner/tickets', [
            'title' => 'Bantuan & Tiket',
            'tickets' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'ownerNav' => 'tickets',
            'unreadFeedbackCount' => $this->unreadFeedbackCount($cid),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/owner');
    }

    public function ownerCreate(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage/tickets');
        }
        $owner = $this->requireOwner();
        $cid = (int) $owner['id'];

        $subject = trim((string) ($_POST['subject'] ?? ''));
        $category = (string) ($_POST['category'] ?? 'teknis');
        $message = trim((string) ($_POST['message'] ?? ''));

        if (!in_array($category, ['teknis', 'cetak', 'lainnya'], true)) {
            $category = 'teknis';
        }
        if (mb_strlen($subject, 'UTF-8') < 4 || mb_strlen($message, 'UTF-8') < 5 || mb_strlen($message, 'UTF-8') > 2000) {
            Session::flash('error', 'Judul minimal 4 karakter dan pesan 5–2.000 karakter.');
            Response::redirect('/manage/tickets');
        }

        $rlKey = 'ticket:owner:' . $cid;
        if (!Security::rateLimitCheck($rlKey, 10, 3600)['allowed']) {
            Session::flash('error', 'Terlalu banyak tiket dalam 1 jam. Silakan tunggu sebentar.');
            Response::redirect('/manage/tickets');
        }

        Security::rateLimitHit($rlKey, 10, 3600, 1800);
        $senderName = (string) ($owner['business_name'] ?: $owner['code']);
        $ticketId = $this->createTicket('owner', $cid, null, $subject, $category, $senderName, $message);
        GowaService::notifyAdminTicket([
            'is_reply' => false,
            'ticket_id' => $ticketId,
            'ticket_code' => $this->lookupTicketCode($ticketId),
            'sender_type' => 'owner',
            'sender_name' => $senderName,
            'category_label' => self::categoryLabel($category),
            'subject' => $subject,
            'message' => $message,
        ]);
        Logger::info('Pemilik toko buat tiket', ['card_id' => $cid, 'ticket_id' => $ticketId]);
        Session::flash('success', 'Tiket bantuan terkirim. Tim Desadroid akan segera membalas.');
        Response::redirect('/manage/tickets/view?id=' . $ticketId);
    }

    public function ownerShow(): void
    {
        $owner = $this->requireOwner();
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = Database::pdo()->prepare(
            "SELECT t.* FROM `support_tickets` t
             WHERE t.id = :id AND t.card_id = :cid AND t.sender_type = 'owner'
             LIMIT 1"
        );
        $stmt->execute([':id' => $id, ':cid' => (int) $owner['id']]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/manage/tickets');
        }

        Response::view('owner/ticket_view', [
            'title' => 'Tiket ' . $ticket['ticket_code'],
            'ticket' => $ticket,
            'messages' => $this->loadMessages($id),
            'ownerNav' => 'tickets',
            'unreadFeedbackCount' => $this->unreadFeedbackCount((int) $owner['id']),
            'flashes' => Session::consumeFlashes(),
        ], 'layouts/owner');
    }

    public function ownerReply(): void
    {
        if (!Security::verifyCsrf()) {
            Response::redirect('/manage/tickets');
        }
        $owner = $this->requireOwner();
        $id = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));

        if ($id <= 0 || mb_strlen($message, 'UTF-8') < 2 || mb_strlen($message, 'UTF-8') > 2000) {
            Session::flash('error', 'Isi pesan antara 2 sampai 2.000 karakter.');
            Response::redirect('/manage/tickets/view?id=' . $id);
        }

        $chk = Database::pdo()->prepare("SELECT `id`, `ticket_code`, `subject`, `category` FROM `support_tickets` WHERE `id` = :id AND `card_id` = :cid AND `sender_type` = 'owner' LIMIT 1");
        $chk->execute([':id' => $id, ':cid' => (int) $owner['id']]);
        $tRow = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$tRow) {
            Session::flash('error', 'Tiket tidak ditemukan.');
            Response::redirect('/manage/tickets');
        }

        $senderName = (string) ($owner['business_name'] ?: $owner['code']);
        $this->appendMessage($id, 'owner', $senderName, $message, 'open');
        GowaService::notifyAdminTicket([
            'is_reply' => true,
            'ticket_id' => $id,
            'ticket_code' => (string) $tRow['ticket_code'],
            'sender_type' => 'owner',
            'sender_name' => $senderName,
            'category_label' => self::categoryLabel((string) $tRow['category']),
            'subject' => (string) $tRow['subject'],
            'message' => $message,
        ]);
        Session::flash('success', 'Balasan terkirim.');
        Response::redirect('/manage/tickets/view?id=' . $id);
    }

    // ==================== PRIVATE HELPERS ====================

    private function createTicket(string $senderType, ?int $cardId, ?int $resellerId, string $subject, string $category, string $senderName, string $message): int
    {
        $pdo = Database::pdo();
        $code = 'TK-' . Security::generateCardCode(6);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO `support_tickets` (`ticket_code`, `sender_type`, `card_id`, `reseller_id`, `subject`, `category`, `status`, `last_reply_by`, `last_reply_at`)
                 VALUES (:tc, :st, :cid, :rid, :sub, :cat, \'open\', :lrb, NOW())'
            )->execute([
                ':tc' => $code,
                ':st' => $senderType,
                ':cid' => $cardId,
                ':rid' => $resellerId,
                ':sub' => mb_substr($subject, 0, 160, 'UTF-8'),
                ':cat' => $category,
                ':lrb' => $senderType,
            ]);
            $ticketId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO `support_messages` (`ticket_id`, `sender_type`, `sender_name`, `message`)
                 VALUES (:tid, :st, :sn, :msg)'
            )->execute([
                ':tid' => $ticketId,
                ':st' => $senderType,
                ':sn' => mb_substr($senderName, 0, 100, 'UTF-8'),
                ':msg' => mb_substr($message, 0, 2000, 'UTF-8'),
            ]);
            $pdo->commit();
            return $ticketId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Gagal membuat tiket', ['msg' => $e->getMessage()]);
            throw $e;
        }
    }

    private function appendMessage(int $ticketId, string $senderType, string $senderName, string $message, string $newStatus): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO `support_messages` (`ticket_id`, `sender_type`, `sender_name`, `message`)
                 VALUES (:tid, :st, :sn, :msg)'
            )->execute([
                ':tid' => $ticketId,
                ':st' => $senderType,
                ':sn' => mb_substr($senderName, 0, 100, 'UTF-8'),
                ':msg' => mb_substr($message, 0, 2000, 'UTF-8'),
            ]);
            $pdo->prepare(
                'UPDATE `support_tickets` SET `status` = :s, `last_reply_by` = :lrb, `last_reply_at` = NOW() WHERE `id` = :id'
            )->execute([
                ':s' => $newStatus,
                ':lrb' => $senderType,
                ':id' => $ticketId,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::error('Gagal menambah balasan tiket', ['ticket_id' => $ticketId, 'msg' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findTicketFull(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT t.*, c.code AS card_code, c.business_name, r.name AS reseller_name, r.email AS reseller_email
             FROM `support_tickets` t
             LEFT JOIN `cards` c ON c.id = t.card_id
             LEFT JOIN `resellers` r ON r.id = t.reseller_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function lookupTicketCode(int $ticketId): string
    {
        $stmt = Database::pdo()->prepare('SELECT `ticket_code` FROM `support_tickets` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $ticketId]);
        return (string) ($stmt->fetchColumn() ?: ('#' . $ticketId));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadMessages(int $ticketId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM `support_messages` WHERE `ticket_id` = :tid ORDER BY `id` ASC');
        $stmt->execute([':tid' => $ticketId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireActiveReseller(): array
    {
        $sess = Session::reseller();
        if ($sess === null) {
            Response::redirect('/reseller/login');
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM `resellers` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => (int) $sess['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || (string) $row['status'] !== 'active') {
            Session::clearReseller();
            Session::flash('error', 'Akun reseller tidak aktif.');
            Response::redirect('/reseller/login');
        }
        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireOwner(): array
    {
        $sess = Session::owner();
        if ($sess === null) {
            Response::redirect('/manage/login');
        }
        $stmt = Database::pdo()->prepare('SELECT `id`, `code`, `business_name`, `status`, `plan`, `owner_password_hash` FROM `cards` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => (int) $sess['id']]);
        $card = $stmt->fetch(PDO::FETCH_ASSOC);
        if (
            !$card
            || (string) $card['status'] !== 'active'
            || empty($card['owner_password_hash'])
            || !Package::allowsManage((string) ($card['plan'] ?? 'basic'))
        ) {
            Session::clearOwner();
            Session::flash('error', 'Sesi portal tidak aktif atau paket kartu bukan Pro.');
            Response::redirect('/manage/login');
        }
        return $card;
    }

    private function unreadFeedbackCount(int $cardId): int
    {
        try {
            $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM `card_feedbacks` WHERE `card_id` = :cid AND `is_read` = 0');
            $stmt->execute([':cid' => $cardId]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
