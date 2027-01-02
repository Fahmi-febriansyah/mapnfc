<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

use App\Controllers\AdminAuthController;
use App\Controllers\AdminBatchController;
use App\Controllers\AdminCardController;
use App\Controllers\AdminDashboardController;
use App\Controllers\AdminResellerController;
use App\Controllers\AdminSettingsController;
use App\Controllers\OwnerController;
use App\Controllers\RedirectController;
use App\Controllers\ResellerController;
use App\Controllers\TicketController;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\PlacesService;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;

// Normalisasi path request relatif terhadap basePath (aman untuk subfolder berspasi)
$rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$parsedPath = (string) (parse_url($rawUri, PHP_URL_PATH) ?? '/');
$decodedPath = rawurldecode($parsedPath);

$basePath = Config::basePath();
if ($basePath !== '' && strpos($decodedPath, $basePath) === 0) {
    $route = substr($decodedPath, strlen($basePath));
} else {
    $route = $decodedPath;
}

$route = '/' . trim($route, '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    // ---- Health Check (stateless, tanpa session, aman untuk uptime monitor) ----
    if ($route === '/health') {
        $dbOk = Database::ping();
        $logsWritable = is_dir(APP_ROOT . '/logs') && is_writable(APP_ROOT . '/logs');
        $healthy = $dbOk && $logsWritable;
        Response::json([
            'status' => $healthy ? 'ok' : 'degraded',
            'db' => $dbOk ? 'up' : 'down',
            'logs' => $logsWritable ? 'writable' : 'readonly',
            'time' => date('c'),
        ], $healthy ? 200 : 503);
    }

    // ---- Redirect Engine (/r/{code}) & Mini Hub Links (stateless, hot-path, zero session) ----
    if (preg_match('#^/r/([A-Za-z0-9]+)/feedback$#', $route, $m) && $method === 'POST') {
        (new RedirectController())->submitFeedback($m[1]);
        exit;
    }

    if (preg_match('#^/r/([A-Za-z0-9]+)/link/(\d+)$#', $route, $m)) {
        (new RedirectController())->openHubLink($m[1], (int) $m[2]);
        exit;
    }

    if (preg_match('#^/r/([A-Za-z0-9]+)$#', $route, $m)) {
        (new RedirectController())->handle($m[1]);
        exit;
    }

    // Root → arahkan langsung ke Panel Admin
    if ($route === '/') {
        Response::redirect('/admin');
    }

    // ---- Mulai sesi hanya untuk rute terproteksi / interaktif ----
    Session::start();

    // ---- Proxy API Google Places (terproteksi auth + Same-Origin + CSRF + anti-boros) ----
    if ($route === '/api/places-search' || $route === '/api/places-search.php') {
        require __DIR__ . '/api/places-search.php';
        exit;
    }

    // ---- Auth Admin ----
    if ($route === '/admin/login') {
        $ctrl = new AdminAuthController();
        if ($method === 'POST') {
            $ctrl->login();
        }
        $ctrl->showLogin();
        exit;
    }
    if ($route === '/admin/logout' && $method === 'POST') {
        (new AdminAuthController())->logout();
        exit;
    }

    // ---- Area Admin (wajib login) ----
    if ($route === '/admin' || strpos($route, '/admin/') === 0) {
        if (!Session::isAdmin()) {
            Response::redirect('/admin/login');
        }

        // Pembersihan ringan data kedaluwarsa (probabilitas ~2% di dashboard admin)
        if ($route === '/admin' && random_int(1, 50) === 1) {
            Database::pruneExpired();
        }

        if ($route === '/admin') {
            (new AdminDashboardController())->index();
            exit;
        }

        // Batches / Stok & Export CSV & Print Sheet QR
        if ($route === '/admin/batches') {
            (new AdminBatchController())->index();
            exit;
        }
        if ($route === '/admin/batches/create' && $method === 'POST') {
            (new AdminBatchController())->create();
            exit;
        }
        if ($route === '/admin/batches/export-csv') {
            (new AdminBatchController())->exportCsv();
            exit;
        }
        if ($route === '/admin/batches/print') {
            (new AdminBatchController())->printSheet();
            exit;
        }
        if ($route === '/admin/batches/clear-pins' && $method === 'POST') {
            (new AdminBatchController())->clearTempPins();
            exit;
        }

        // Cards (door-to-door 1-by-1 & detail)
        if ($route === '/admin/cards') {
            (new AdminCardController())->index();
            exit;
        }
        if ($route === '/admin/cards/create') {
            $ctrl = new AdminCardController();
            if ($method === 'POST') {
                $ctrl->store();
            }
            $ctrl->create();
            exit;
        }
        if ($route === '/admin/cards/view') {
            (new AdminCardController())->show();
            exit;
        }
        if ($route === '/admin/cards/edit') {
            $ctrl = new AdminCardController();
            if ($method === 'POST') {
                $ctrl->update();
            }
            $ctrl->edit();
            exit;
        }
        if ($route === '/admin/cards/toggle-status' && $method === 'POST') {
            (new AdminCardController())->toggleStatus();
            exit;
        }
        if ($route === '/admin/cards/reset' && $method === 'POST') {
            (new AdminCardController())->reset();
            exit;
        }
        if ($route === '/admin/cards/qr') {
            (new AdminCardController())->qrSvg();
            exit;
        }
        if ($route === '/admin/cards/print') {
            (new AdminCardController())->printSingle();
            exit;
        }
        if ($route === '/admin/cards/print-a6') {
            (new AdminCardController())->printA6();
            exit;
        }
        if ($route === '/admin/cards/links/add' && $method === 'POST') {
            (new AdminCardController())->addLink();
            exit;
        }
        if ($route === '/admin/cards/links/toggle' && $method === 'POST') {
            (new AdminCardController())->toggleLink();
            exit;
        }
        if ($route === '/admin/cards/links/delete' && $method === 'POST') {
            (new AdminCardController())->deleteLink();
            exit;
        }
        if ($route === '/admin/cards/owner-password' && $method === 'POST') {
            (new AdminCardController())->setOwnerPassword();
            exit;
        }
        if ($route === '/admin/cards/feedback-attachment') {
            (new AdminCardController())->feedbackAttachment();
            exit;
        }

        // Reseller Management (Super Admin)
        if ($route === '/admin/resellers') {
            (new AdminResellerController())->index();
            exit;
        }
        if ($route === '/admin/resellers/create' && $method === 'POST') {
            (new AdminResellerController())->create();
            exit;
        }
        if ($route === '/admin/resellers/quota' && $method === 'POST') {
            (new AdminResellerController())->adjustQuota();
            exit;
        }
        if ($route === '/admin/resellers/toggle' && $method === 'POST') {
            (new AdminResellerController())->toggleStatus();
            exit;
        }
        if ($route === '/admin/resellers/password' && $method === 'POST') {
            (new AdminResellerController())->resetPassword();
            exit;
        }

        // Tiket Bantuan (Admin Inbox)
        if ($route === '/admin/tickets') {
            (new TicketController())->adminIndex();
            exit;
        }
        if ($route === '/admin/tickets/view') {
            (new TicketController())->adminShow();
            exit;
        }
        if ($route === '/admin/tickets/reply' && $method === 'POST') {
            (new TicketController())->adminReply();
            exit;
        }
        if ($route === '/admin/tickets/status' && $method === 'POST') {
            (new TicketController())->adminStatus();
            exit;
        }

        // Settings & Integrasi
        if ($route === '/admin/settings') {
            (new AdminSettingsController())->index();
            exit;
        }
        if ($route === '/admin/settings/clear-cache' && $method === 'POST') {
            (new AdminSettingsController())->clearCache();
            exit;
        }
        if ($route === '/admin/settings/test-gowa' && $method === 'POST') {
            (new AdminSettingsController())->testGowa();
            exit;
        }
        if ($route === '/admin/settings/password' && $method === 'POST') {
            (new AdminSettingsController())->changePassword();
            exit;
        }
        if ($route === '/admin/settings/admins' && $method === 'POST') {
            (new AdminSettingsController())->createAdmin();
            exit;
        }
        if ($route === '/admin/settings/test-places' && $method === 'POST') {
            if (!Security::verifyCsrf()) {
                Response::json(['ok' => false, 'message' => 'CSRF token tidak valid.'], 403);
            }
            $q = (string) ($_POST['q'] ?? '');
            Response::json(PlacesService::autocomplete($q, (string) ($_POST['session_token'] ?? '')));
        }
    }

    // ---- Portal Reseller (/reseller) — 100% terpisah dari /admin ----
    if ($route === '/reseller/login') {
        $ctrl = new ResellerController();
        if ($method === 'POST') {
            $ctrl->login();
        }
        $ctrl->showLogin();
        exit;
    }
    if ($route === '/reseller/logout' && $method === 'POST') {
        (new ResellerController())->logout();
        exit;
    }
    if ($route === '/reseller' || strpos($route, '/reseller/') === 0) {
        $ctrl = new ResellerController();
        if ($route === '/reseller') {
            $ctrl->dashboard();
            exit;
        }
        if ($route === '/reseller/cards') {
            $ctrl->cards();
            exit;
        }
        if ($route === '/reseller/cards/create') {
            if ($method === 'POST') {
                $ctrl->storeCard();
            }
            $ctrl->createForm();
            exit;
        }
        if ($route === '/reseller/cards/view') {
            $ctrl->showCard();
            exit;
        }
        if ($route === '/reseller/cards/edit') {
            if ($method === 'POST') {
                $ctrl->updateCard();
            }
            $ctrl->editCard();
            exit;
        }
        if ($route === '/reseller/cards/qr') {
            $ctrl->qrSvg();
            exit;
        }
        if ($route === '/reseller/cards/print') {
            $ctrl->printSingle();
            exit;
        }
        if ($route === '/reseller/cards/print-a6') {
            $ctrl->printA6();
            exit;
        }
        if ($route === '/reseller/cards/links/add' && $method === 'POST') {
            $ctrl->addLink();
            exit;
        }
        if ($route === '/reseller/cards/links/toggle' && $method === 'POST') {
            $ctrl->toggleLink();
            exit;
        }
        if ($route === '/reseller/cards/links/delete' && $method === 'POST') {
            $ctrl->deleteLink();
            exit;
        }
        if ($route === '/reseller/cards/owner-password' && $method === 'POST') {
            $ctrl->setOwnerPassword();
            exit;
        }
        if ($route === '/reseller/password') {
            if ($method === 'POST') {
                $ctrl->changePassword();
            }
            $ctrl->passwordForm();
            exit;
        }
        if ($route === '/reseller/tickets') {
            (new TicketController())->resellerIndex();
            exit;
        }
        if ($route === '/reseller/tickets/create' && $method === 'POST') {
            (new TicketController())->resellerCreate();
            exit;
        }
        if ($route === '/reseller/tickets/view') {
            (new TicketController())->resellerShow();
            exit;
        }
        if ($route === '/reseller/tickets/reply' && $method === 'POST') {
            (new TicketController())->resellerReply();
            exit;
        }
    }

    // ---- Portal Pemilik Toko (/manage) — terpisah penuh dari /admin ----
    if ($route === '/manage/login') {
        $ctrl = new OwnerController();
        if ($method === 'POST') {
            $ctrl->login();
        }
        $ctrl->showLogin();
        exit;
    }
    if ($route === '/manage/logout' && $method === 'POST') {
        (new OwnerController())->logout();
        exit;
    }
    if ($route === '/manage' || strpos($route, '/manage/') === 0) {
        $ctrl = new OwnerController();
        if ($route === '/manage') {
            $ctrl->dashboard();
            exit;
        }
        if ($route === '/manage/feedbacks') {
            $ctrl->feedbacks();
            exit;
        }
        if ($route === '/manage/feedbacks/attachment') {
            $ctrl->feedbackAttachment();
            exit;
        }
        if ($route === '/manage/hub') {
            $ctrl->hubSettings();
            exit;
        }
        if ($route === '/manage/security') {
            $ctrl->security();
            exit;
        }
        if ($route === '/manage/settings' && $method === 'POST') {
            $ctrl->updateSettings();
            exit;
        }
        if ($route === '/manage/links/add' && $method === 'POST') {
            $ctrl->addLink();
            exit;
        }
        if ($route === '/manage/links/toggle' && $method === 'POST') {
            $ctrl->toggleLink();
            exit;
        }
        if ($route === '/manage/links/delete' && $method === 'POST') {
            $ctrl->deleteLink();
            exit;
        }
        if ($route === '/manage/feedback/read' && $method === 'POST') {
            $ctrl->markFeedbackRead();
            exit;
        }
        if ($route === '/manage/feedback/delete' && $method === 'POST') {
            $ctrl->deleteFeedback();
            exit;
        }
        if ($route === '/manage/password' && $method === 'POST') {
            $ctrl->changePassword();
            exit;
        }
        if ($route === '/manage/tickets') {
            (new TicketController())->ownerIndex();
            exit;
        }
        if ($route === '/manage/tickets/create' && $method === 'POST') {
            (new TicketController())->ownerCreate();
            exit;
        }
        if ($route === '/manage/tickets/view') {
            (new TicketController())->ownerShow();
            exit;
        }
        if ($route === '/manage/tickets/reply' && $method === 'POST') {
            (new TicketController())->ownerReply();
            exit;
        }
    }

    if (preg_match('#^/activate/([A-Za-z0-9]+)$#', $route, $m)) {
        http_response_code(503);
        Response::view('public/status', [
            'title' => 'Aktivasi Mandiri',
            'heading' => 'Aktivasi Melalui Admin',
            'kind' => 'unclaimed',
            'code' => strtoupper($m[1]),
            'message' => 'Aktivasi kartu saat ini dilakukan langsung oleh admin.',
        ], null);
        exit;
    }

    // 404
    http_response_code(404);
    Response::view('public/status', [
        'title' => 'Halaman Tidak Ditemukan',
        'heading' => 'Halaman Tidak Ditemukan',
        'kind' => 'not_found',
        'code' => '',
        'message' => 'Alamat yang Anda buka tidak tersedia di sistem ini.',
    ], null);
} catch (\Throwable $e) {
    Logger::error('Unhandled exception', [
        'route' => $route,
        'type' => get_class($e),
        'msg' => $e->getMessage(),
    ]);
    $wantsJson = strpos(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json') !== false;
    $errMsg = Config::isDebug()
        ? $e->getMessage()
        : 'Terjadi gangguan teknis sementara. Silakan coba lagi beberapa saat lagi.';
    if ($wantsJson) {
        Response::json(['ok' => false, 'message' => $errMsg, 'ref' => 'REF-' . Logger::requestId()], 500);
    }
    http_response_code(500);
    Response::view('public/status', [
        'title' => 'Kendala Sistem',
        'heading' => 'Gangguan Sementara',
        'kind' => 'error',
        'code' => 'REF-' . Logger::requestId(),
        'message' => $errMsg,
    ], null);
}
