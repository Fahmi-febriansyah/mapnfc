<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Integrasi GoWA (go-whatsapp-web-multidevice) sesuai format VPS Desadroid:
 *  - HTTP Basic Auth (TANPA Authorization: Bearer) + header X-Device-Id opsional
 *  - Endpoint: POST {GOWA_URL}/send/message JSON {"phone": "...", "message": "..."}
 *  - Mendukung nomor pribadi (08... -> 628...), Group JID (@g.us), & multi-nomor dipisah koma
 *  - Membaca kredensial dari .env proyek atau fallback /home/desq9421/apikey/.env
 *  - Timeout cURL ketat (connect 5s, total 12s) — gagal kirim TIDAK pernah memicu error 500
 */
final class GowaService
{
    /** @var array<string, string>|null */
    private static ?array $fallbackEnv = null;

    /**
     * @return array{base_url: string, username: string, password: string, device_id: string, wa_admin: string, ready: bool}
     */
    public static function config(): array
    {
        $baseUrl = rtrim(self::pick('GOWA_URL', ''), '/');
        $username = self::pick('GOWA_USER', 'admin');
        $password = self::pick('GOWA_PASS', '');
        $deviceId = trim(self::pick('GOWA_DEVICE_ID', ''));
        $waAdmin = self::pick('WA_ADMIN', '');

        return [
            'base_url' => $baseUrl,
            'username' => $username,
            'password' => $password,
            'device_id' => $deviceId,
            'wa_admin' => $waAdmin,
            'ready' => ($baseUrl !== '' && $password !== '' && $waAdmin !== ''),
        ];
    }

    public static function isReady(): bool
    {
        return self::config()['ready'];
    }

    /**
     * Normalisasi satu target WA (pribadi atau Group JID @g.us).
     */
    public static function formatTarget(string $target): string
    {
        $target = trim($target);
        if ($target === '') {
            return '';
        }
        if (preg_match('/^([0-9\-]+)@g\.us$/i', $target, $m)) {
            return $m[1] . '@g.us';
        }
        $target = (string) preg_replace('/@s\.whatsapp\.net$/i', '', $target);
        $digits = (string) preg_replace('/\D+/', '', $target);
        if (strlen($digits) < 8) {
            return '';
        }
        if (strpos($digits, '0') === 0) {
            return '62' . substr($digits, 1);
        }
        if (strpos($digits, '8') === 0) {
            return '62' . $digits;
        }
        return $digits;
    }

    /**
     * @return array<int, string>
     */
    public static function parseTargets(string $raw): array
    {
        $parts = preg_split('/[,;\r\n]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $f = self::formatTarget($p);
            if ($f !== '' && !in_array($f, $out, true)) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /**
     * Kirim pesan teks ke satu atau beberapa target via GoWA (/send/message).
     *
     * @return array{ok: bool, message: string, sent: int, total: int}
     */
    public static function sendText(string $rawTargets, string $message): array
    {
        $cfg = self::config();
        $message = trim($message);

        if ($message === '') {
            return ['ok' => false, 'message' => 'Pesan kosong.', 'sent' => 0, 'total' => 0];
        }
        if ($cfg['base_url'] === '' || $cfg['password'] === '') {
            return ['ok' => false, 'message' => 'GOWA_URL atau GOWA_PASS belum diisi di .env.', 'sent' => 0, 'total' => 0];
        }
        if (!function_exists('curl_init')) {
            Logger::warning('GoWA dilewati: ekstensi cURL tidak aktif');
            return ['ok' => false, 'message' => 'Ekstensi PHP cURL tidak aktif.', 'sent' => 0, 'total' => 0];
        }

        $targets = self::parseTargets($rawTargets);
        if (empty($targets)) {
            return ['ok' => false, 'message' => 'Nomor tujuan WA_ADMIN tidak valid.', 'sent' => 0, 'total' => 0];
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($cfg['username'] . ':' . $cfg['password']),
        ];
        if ($cfg['device_id'] !== '') {
            $headers[] = 'X-Device-Id: ' . $cfg['device_id'];
        }

        $endpoint = $cfg['base_url'] . '/send/message';
        $sent = 0;
        $lastErr = '';

        foreach ($targets as $idx => $phone) {
            if ($idx > 0) {
                usleep(200000);
            }

            $ch = curl_init($endpoint);
            if ($ch === false) {
                $lastErr = 'curl_init gagal';
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode([
                    'phone' => $phone,
                    'message' => $message,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $resp = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($curlErr !== '') {
                $lastErr = $curlErr;
                Logger::warning('GoWA cURL error', ['target' => $phone, 'err' => $curlErr]);
                continue;
            }

            $decoded = json_decode((string) $resp, true);
            $codeOk = is_array($decoded) && strtoupper((string) ($decoded['code'] ?? '')) === 'SUCCESS';
            $msgId = is_array($decoded) ? (string) ($decoded['results']['message_id'] ?? '') : '';

            if ($httpCode >= 200 && $httpCode < 300 && ($codeOk || $msgId !== '')) {
                $sent++;
            } else {
                $errMsg = is_array($decoded) ? (string) ($decoded['message'] ?? ('HTTP ' . $httpCode)) : ('HTTP ' . $httpCode);
                $lastErr = $errMsg;
                Logger::warning('GoWA kirim gagal', ['target' => $phone, 'http' => $httpCode, 'err' => $errMsg]);
            }
        }

        if ($sent > 0) {
            return ['ok' => true, 'message' => "Terkirim ke {$sent}/" . count($targets) . ' nomor.', 'sent' => $sent, 'total' => count($targets)];
        }
        return ['ok' => false, 'message' => $lastErr !== '' ? $lastErr : 'Gagal mengirim pesan GoWA.', 'sent' => 0, 'total' => count($targets)];
    }

    /**
     * Kirim notifikasi tiket baru / balasan ke nomor WA Admin.
     * Tidak pernah melempar exception agar tidak mengganggu alur simpan tiket.
     *
     * @param array<string, mixed> $info
     */
    public static function notifyAdminTicket(array $info): void
    {
        try {
            $cfg = self::config();
            if (!$cfg['ready']) {
                return;
            }

            $event = !empty($info['is_reply']) ? 'Balasan Tiket' : 'Tiket Baru';
            $ticketCode = (string) ($info['ticket_code'] ?? '-');
            $senderType = (($info['sender_type'] ?? '') === 'reseller') ? 'Reseller' : 'Pemilik Toko';
            $senderName = (string) ($info['sender_name'] ?? '-');
            $category = (string) ($info['category_label'] ?? 'Teknis');
            $subject = (string) ($info['subject'] ?? '-');
            $excerpt = mb_substr(trim((string) ($info['message'] ?? '')), 0, 260, 'UTF-8');
            $ticketId = (int) ($info['ticket_id'] ?? 0);
            $link = $ticketId > 0 ? Config::fullUrl('/admin/tickets/view?id=' . $ticketId) : Config::fullUrl('/admin/tickets');

            $text = "[{$event}] {$ticketCode}\n"
                . "Pengirim: {$senderType} · {$senderName}\n"
                . "Kategori: {$category}\n"
                . "Judul: {$subject}\n\n"
                . "{$excerpt}\n\n"
                . "Buka: {$link}";

            self::sendText($cfg['wa_admin'], $text);
        } catch (\Throwable $e) {
            Logger::warning('notifyAdminTicket gagal', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Kirim notifikasi WA otomatis ke pemilik toko saat ada kritik/saran baru (rating 1–3, khusus Pro).
     * Tidak pernah melempar exception agar simpan masukan pelanggan tetap sukses dan cepat.
     *
     * @param array<string, mixed> $info
     */
    public static function notifyOwnerFeedback(array $info): void
    {
        try {
            $cfg = self::config();
            if ($cfg['base_url'] === '' || $cfg['password'] === '') {
                return;
            }
            $ownerWa = self::formatTarget((string) ($info['owner_wa'] ?? ''));
            if ($ownerWa === '') {
                return;
            }

            $biz = (string) ($info['business_name'] ?? 'Toko Anda');
            $rating = max(1, min(3, (int) ($info['rating'] ?? 1)));
            $stars = str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
            $custName = trim((string) ($info['customer_name'] ?? '')) ?: 'Anonim';
            $custContact = trim((string) ($info['customer_contact'] ?? ''));
            $excerpt = mb_substr(trim((string) ($info['message'] ?? '')), 0, 350, 'UTF-8');
            $hasPhoto = !empty($info['has_photo']);
            $manageUrl = Config::fullUrl('/manage/feedbacks');

            $lines = [
                "[Masukan Pelanggan] {$biz}",
                "Rating: {$stars} ({$rating}/5)",
                "Dari: {$custName}" . ($custContact !== '' ? " ({$custContact})" : ''),
                '',
                $excerpt,
            ];
            if ($hasPhoto) {
                $lines[] = '';
                $lines[] = 'Lampiran: 1 foto bukti (lihat di dashboard).';
            }
            $lines[] = '';
            $lines[] = 'Buka kotak masuk: ' . $manageUrl;

            self::sendText($ownerWa, implode("\n", $lines));
        } catch (\Throwable $e) {
            Logger::warning('notifyOwnerFeedback gagal', ['msg' => $e->getMessage()]);
        }
    }

    private static function pick(string $key, string $default = ''): string
    {
        $val = Env::get($key);
        if ($val !== null && $val !== '') {
            return $val;
        }
        $fb = self::loadFallbackEnv();
        if (isset($fb[$key]) && $fb[$key] !== '') {
            return $fb[$key];
        }
        return $default;
    }

    /**
     * Fallback kredensial terpusat di cPanel (/home/desq9421/apikey/.env), sama seperti portofolio perusahaan.
     *
     * @return array<string, string>
     */
    private static function loadFallbackEnv(): array
    {
        if (self::$fallbackEnv !== null) {
            return self::$fallbackEnv;
        }
        self::$fallbackEnv = [];
        $candidates = [
            '/home/desq9421/apikey/.env',
            '/home/desadroi/apikey/.env',
            dirname(APP_ROOT) . '/apikey/.env',
        ];
        foreach ($candidates as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                continue;
            }
            foreach ($lines as $line) {
                $t = trim($line);
                if ($t === '' || strpos($t, '#') === 0 || strpos($t, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $t, 2);
                $k = trim($k);
                $v = trim($v, " \t\n\r\0\x0B\"'");
                if ($k !== '' && !isset(self::$fallbackEnv[$k])) {
                    self::$fallbackEnv[$k] = $v;
                }
            }
        }
        return self::$fallbackEnv;
    }
}
