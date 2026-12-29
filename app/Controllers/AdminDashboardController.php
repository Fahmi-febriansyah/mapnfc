<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\PlacesService;
use App\Core\Response;
use App\Core\Session;
use PDO;

final class AdminDashboardController
{
    public function index(): void
    {
        $pdo = Database::pdo();

        // Ringkasan kartu
        $cardStats = [
            'total' => 0,
            'unclaimed' => 0,
            'active' => 0,
            'suspended' => 0,
            'nfc_qr' => 0,
            'nfc_only' => 0,
            'qr_only' => 0,
        ];
        $stmt = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'unclaimed' THEN 1 ELSE 0 END) AS unclaimed,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended,
                SUM(CASE WHEN card_type = 'nfc_qr' THEN 1 ELSE 0 END) AS nfc_qr,
                SUM(CASE WHEN card_type = 'nfc_only' THEN 1 ELSE 0 END) AS nfc_only,
                SUM(CASE WHEN card_type = 'qr_only' THEN 1 ELSE 0 END) AS qr_only
             FROM `cards`"
        );
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            foreach ($cardStats as $k => $_) {
                $cardStats[$k] = (int) ($row[$k] ?? 0);
            }
        }

        // Tap bulan ini (total, NFC, QR)
        $monthStart = date('Y-m-01 00:00:00');
        $tapStmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN source = 'nfc' THEN 1 ELSE 0 END) AS nfc,
                SUM(CASE WHEN source = 'qr' THEN 1 ELSE 0 END) AS qr
             FROM `card_taps`
             WHERE `tapped_at` >= :ms"
        );
        $tapStmt->execute([':ms' => $monthStart]);
        $tapRow = $tapStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $tapMonth = [
            'total' => (int) ($tapRow['total'] ?? 0),
            'nfc' => (int) ($tapRow['nfc'] ?? 0),
            'qr' => (int) ($tapRow['qr'] ?? 0),
        ];

        // Top 5 toko teraktif bulan ini
        $topStmt = $pdo->prepare(
            "SELECT c.id, c.code, c.business_name, c.card_type, c.mode,
                    COUNT(t.id) AS total_taps,
                    SUM(CASE WHEN t.source = 'nfc' THEN 1 ELSE 0 END) AS nfc_taps,
                    SUM(CASE WHEN t.source = 'qr' THEN 1 ELSE 0 END) AS qr_taps
             FROM `cards` c
             INNER JOIN `card_taps` t ON t.card_id = c.id
             WHERE t.tapped_at >= :ms
             GROUP BY c.id, c.code, c.business_name, c.card_type, c.mode
             ORDER BY total_taps DESC
             LIMIT 5"
        );
        $topStmt->execute([':ms' => $monthStart]);
        $topStores = $topStmt->fetchAll(PDO::FETCH_ASSOC);

        // Batch terbaru
        $recentBatches = $pdo->query(
            "SELECT b.*,
                    (SELECT COUNT(*) FROM `cards` c WHERE c.batch_id = b.id AND c.status = 'active') AS active_count
             FROM `batches` b
             ORDER BY b.created_at DESC
             LIMIT 5"
        )->fetchAll(PDO::FETCH_ASSOC);

        // Status integrasi
        $placesStats = PlacesService::usageStats();

        Response::view('admin/dashboard', [
            'title' => 'Dashboard',
            'activeNav' => 'dashboard',
            'cardStats' => $cardStats,
            'tapMonth' => $tapMonth,
            'topStores' => $topStores,
            'recentBatches' => $recentBatches,
            'placesStats' => $placesStats,
            'flashes' => Session::consumeFlashes(),
        ]);
    }
}
