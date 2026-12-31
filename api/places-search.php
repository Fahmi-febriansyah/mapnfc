<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/app/bootstrap.php';
}

use App\Core\PlacesService;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;

Session::start();

// Proteksi berlapis: bukan endpoint publik agar kuota Google Places API tidak disedot bot!
$isAdmin = Session::isAdmin();
$isReseller = Session::isReseller();
if (!$isAdmin && !$isReseller) {
    Response::json([
        'ok' => false,
        'fallback_manual' => true,
        'message' => 'Sesi tidak sah. Silakan login kembali.',
        'results' => [],
    ], 401);
}

$actorKey = '';
if ($isAdmin) {
    $actorKey = 'admin:' . (int) (Session::admin()['id'] ?? 0);
} elseif ($isReseller) {
    $actorKey = 'reseller:' . (int) (Session::reseller()['id'] ?? 0);
}

if (!Security::isSameOrigin()) {
    Response::json([
        'ok' => false,
        'fallback_manual' => true,
        'message' => 'Origin permintaan ditolak.',
        'results' => [],
    ], 403);
}

$token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? $_GET['_csrf'] ?? '');
if (!Security::verifyCsrf($token)) {
    Response::json([
        'ok' => false,
        'fallback_manual' => true,
        'message' => 'Token keamanan (CSRF) tidak valid.',
        'results' => [],
    ], 403);
}

$query = '';
$sessionToken = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $json = ($raw !== false && $raw !== '') ? json_decode($raw, true) : null;
    if (is_array($json)) {
        $query = (string) ($json['q'] ?? '');
        $sessionToken = (string) ($json['session_token'] ?? '');
    } else {
        $query = (string) ($_POST['q'] ?? '');
        $sessionToken = (string) ($_POST['session_token'] ?? '');
    }
} else {
    $query = (string) ($_GET['q'] ?? '');
    $sessionToken = (string) ($_GET['session_token'] ?? '');
}

$result = PlacesService::autocomplete($query, $sessionToken, $actorKey);
Response::json($result, $result['ok'] ? 200 : ($result['fallback_manual'] ? 200 : 400));
