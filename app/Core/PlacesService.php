<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * Proxy Google Places API (New) Autocomplete dengan proteksi anti-boros berlapis:
 *  - Wajib auth & CSRF (bukan endpoint publik)
 *  - Rate-limit per IP per menit & per jam
 *  - Hard daily cap global (PLACES_DAILY_LIMIT)
 *  - Cache lokal DB (default 24 jam) untuk query yang sama
 *  - Filter wilayah (includedRegionCodes) & languageCode
 *  - Field mask ketat (hanya placeId + structuredFormat/text, TANPA field Pro/Photos/Atmosphere)
 *  - Session token UUID & timeout cURL ketat
 *  - Fallback mulus ke input manual jika API key kosong / error / kuota habis
 */
final class PlacesService
{
    public const SERVICE_NAME = 'google_places_autocomplete';

    public static function isConfigured(): bool
    {
        return trim((string) Env::get('GOOGLE_PLACES_API_KEY', '')) !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function usageStats(): array
    {
        $pdo = Database::pdo();
        $today = date('Y-m-d');
        $dailyLimit = max(1, Env::int('PLACES_DAILY_LIMIT', 250));
        $monthPrefix = date('Y-m-') . '%';

        $stats = [
            'configured' => self::isConfigured(),
            'daily_limit' => $dailyLimit,
            'today_calls' => 0,
            'today_cache_hits' => 0,
            'today_blocked' => 0,
            'month_calls' => 0,
            'month_cache_hits' => 0,
            'cache_entries' => 0,
            'cache_ttl_hours' => max(1, Env::int('PLACES_CACHE_TTL_HOURS', 24)),
            'rate_per_min' => max(1, Env::int('PLACES_RATE_LIMIT_PER_MIN', 15)),
            'rate_per_hour' => max(1, Env::int('PLACES_RATE_LIMIT_PER_HOUR', 60)),
            'region_codes' => self::regionCodes(),
        ];

        try {
            $stmt = $pdo->prepare('SELECT `calls`, `cache_hits`, `blocked_hits` FROM `api_usage_daily` WHERE `usage_date` = :d AND `service` = :s LIMIT 1');
            $stmt->execute([':d' => $today, ':s' => self::SERVICE_NAME]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['today_calls'] = (int) $row['calls'];
                $stats['today_cache_hits'] = (int) $row['cache_hits'];
                $stats['today_blocked'] = (int) $row['blocked_hits'];
            }

            $mStmt = $pdo->prepare('SELECT COALESCE(SUM(`calls`), 0) AS c, COALESCE(SUM(`cache_hits`), 0) AS h FROM `api_usage_daily` WHERE `usage_date` LIKE :m AND `service` = :s');
            $mStmt->execute([':m' => $monthPrefix, ':s' => self::SERVICE_NAME]);
            if ($mRow = $mStmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['month_calls'] = (int) $mRow['c'];
                $stats['month_cache_hits'] = (int) $mRow['h'];
            }

            $cStmt = $pdo->query('SELECT COUNT(*) FROM `places_cache` WHERE `expires_at` > NOW()');
            $stats['cache_entries'] = $cStmt ? (int) $cStmt->fetchColumn() : 0;
        } catch (PDOException $e) {
            Logger::warning('usageStats places gagal', ['msg' => $e->getMessage()]);
        }

        return $stats;
    }

    /**
     * Cari tempat via Google Places API (New) Autocomplete.
     *
     * @return array{ok: bool, fallback_manual: bool, cached: bool, message: string, results: array<int, array<string, string>>, remaining_today: int}
     */
    public static function autocomplete(string $rawQuery, string $sessionToken = '', string $actorKey = ''): array
    {
        $dailyLimit = max(1, Env::int('PLACES_DAILY_LIMIT', 250));
        $regions = self::regionCodes();
        $regionStr = implode(',', $regions);
        $lang = Env::get('PLACES_LANGUAGE_CODE', 'id') ?: 'id';
        $maxResults = max(1, min(10, Env::int('PLACES_MAX_RESULTS', 5)));

        // Bersihkan & filter query anti-spam
        $query = trim(preg_replace('/\s+/u', ' ', $rawQuery) ?? '');
        $queryLen = mb_strlen($query, 'UTF-8');

        if ($queryLen < 3) {
            return self::reply(true, false, false, 'Minimal 3 karakter untuk mencari lokasi.', [], self::remainingToday($dailyLimit));
        }
        if ($queryLen > 120) {
            $query = mb_substr($query, 0, 120, 'UTF-8');
        }
        // Tolak query yang hanya berisi simbol/tanda baca atau karakter berulang spam (mis. "aaaaaa" / "......")
        if (!preg_match('/[\p{L}\p{N}]{2,}/u', $query) || preg_match('/(.)\1{5,}/u', $query)) {
            self::bumpUsage('blocked_hits');
            return self::reply(false, false, false, 'Kata kunci tidak valid.', [], self::remainingToday($dailyLimit));
        }

        if (!self::isConfigured()) {
            return self::reply(false, true, false, 'Google Places API Key belum diisi di .env. Gunakan input link manual.', [], 0);
        }

        // Cek cache lokal terlebih dahulu (hemat kuota & gratis!)
        $normalized = mb_strtolower($query, 'UTF-8');
        $queryHash = hash('sha256', $regionStr . '|' . $lang . '|' . $maxResults . '|' . $normalized);

        $cached = self::readCache($queryHash);
        if ($cached !== null) {
            self::bumpUsage('cache_hits');
            return self::reply(true, false, true, 'OK (cache)', $cached, self::remainingToday($dailyLimit));
        }

        // Rate-limit per IP / akun aktor (menit & jam) — hanya dihitung saat akan menembak Google API!
        $ipHash = Security::dailyIpHash();
        $scope = $actorKey !== '' ? hash('sha256', $actorKey . '|' . date('Y-m-d')) : $ipHash;
        $perMin = max(1, Env::int('PLACES_RATE_LIMIT_PER_MIN', 15));
        $perHour = max(1, Env::int('PLACES_RATE_LIMIT_PER_HOUR', 60));

        $minKey = 'places:min:' . $scope;
        $hourKey = 'places:hr:' . $scope;

        $checkMin = Security::rateLimitCheck($minKey, $perMin, 60);
        if (!$checkMin['allowed']) {
            self::bumpUsage('blocked_hits');
            return self::reply(false, true, false, 'Terlalu banyak pencarian dalam 1 menit. Tunggu ' . $checkMin['retry_after'] . ' detik atau tempel link manual.', [], self::remainingToday($dailyLimit));
        }
        $checkHour = Security::rateLimitCheck($hourKey, $perHour, 3600);
        if (!$checkHour['allowed']) {
            self::bumpUsage('blocked_hits');
            return self::reply(false, true, false, 'Batas pencarian per jam tercapai. Gunakan input link Google Review manual.', [], self::remainingToday($dailyLimit));
        }

        // Hard daily cap global anti-jebol tagihan
        $todayCalls = self::todayCalls();
        if ($todayCalls >= $dailyLimit) {
            self::bumpUsage('blocked_hits');
            Logger::warning('PLACES_DAILY_LIMIT tercapai', ['limit' => $dailyLimit]);
            return self::reply(false, true, false, 'Batas kuota pencarian harian tercapai (' . $dailyLimit . '/hari). Silakan tempel link Google Review manual.', [], 0);
        }

        Security::rateLimitHit($minKey, $perMin, 60, 60);
        Security::rateLimitHit($hourKey, $perHour, 3600, 300);

        // Siapkan payload Google Places API (New) Autocomplete
        $payload = [
            'input' => $query,
            'languageCode' => $lang,
        ];
        if (!empty($regions)) {
            $payload['includedRegionCodes'] = $regions;
        }
        // Validasi session token UUID sederhana bila dikirim frontend
        if ($sessionToken !== '' && preg_match('/^[A-Za-z0-9_-]{12,64}$/', $sessionToken)) {
            $payload['sessionToken'] = $sessionToken;
        }

        $apiKey = trim((string) Env::get('GOOGLE_PLACES_API_KEY', ''));
        $endpoint = 'https://places.googleapis.com/v1/places:autocomplete';

        $ch = curl_init($endpoint);
        if ($ch === false) {
            Logger::error('curl_init gagal untuk Places API');
            return self::reply(false, true, false, 'Gagal menghubungi layanan pencarian. Gunakan link manual.', [], self::remainingToday($dailyLimit));
        }

        // FieldMask ketat: HANYA ambil placeId + teks nama & alamat dari suggestion (tanpa field Pro!)
        $headers = [
            'Content-Type: application/json',
            'X-Goog-Api-Key: ' . $apiKey,
            'X-Goog-FieldMask: suggestions.placePrediction.placeId,suggestions.placePrediction.text,suggestions.placePrediction.structuredFormat',
        ];

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        self::bumpUsage('calls');
        $rawBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($rawBody === false || $curlErr !== '') {
            Logger::error('Places API cURL error', ['err' => $curlErr]);
            return self::reply(false, true, false, 'Koneksi ke Google Places timeout/gagal. Silakan tempel link manual.', [], self::remainingToday($dailyLimit));
        }

        $decoded = json_decode((string) $rawBody, true);
        if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
            $errMsg = is_array($decoded) && isset($decoded['error']['message']) ? (string) $decoded['error']['message'] : ('HTTP ' . $httpCode);
            Logger::warning('Places API non-200', ['http' => $httpCode, 'err' => $errMsg]);
            return self::reply(false, true, false, 'Pencarian Google sementara tidak tersedia. Gunakan input link manual.', [], self::remainingToday($dailyLimit));
        }

        $results = [];
        $suggestions = $decoded['suggestions'] ?? [];
        if (is_array($suggestions)) {
            foreach ($suggestions as $item) {
                $pred = $item['placePrediction'] ?? null;
                if (!is_array($pred) || empty($pred['placeId'])) {
                    continue;
                }
                $placeId = (string) $pred['placeId'];
                $reviewUrl = Security::buildGoogleReviewUrl($placeId);
                if ($reviewUrl === null) {
                    continue;
                }
                $name = (string) ($pred['structuredFormat']['mainText']['text'] ?? $pred['text']['text'] ?? '');
                $address = (string) ($pred['structuredFormat']['secondaryText']['text'] ?? '');
                $results[] = [
                    'place_id' => $placeId,
                    'name' => $name,
                    'address' => $address,
                    'review_url' => $reviewUrl,
                ];
                if (count($results) >= $maxResults) {
                    break;
                }
            }
        }

        self::writeCache($queryHash, $query, $regionStr, $results);

        return self::reply(true, false, false, 'OK', $results, self::remainingToday($dailyLimit));
    }

    public static function clearCache(bool $expiredOnly = false): int
    {
        $pdo = Database::pdo();
        try {
            if ($expiredOnly) {
                return (int) $pdo->exec('DELETE FROM `places_cache` WHERE `expires_at` <= NOW()');
            }
            return (int) $pdo->exec('DELETE FROM `places_cache`');
        } catch (PDOException $e) {
            Logger::warning('clearCache gagal', ['msg' => $e->getMessage()]);
            return 0;
        }
    }

    /**
     * @return array<int, string>
     */
    private static function regionCodes(): array
    {
        $raw = (string) Env::get('PLACES_REGION_CODES', 'id');
        $parts = array_filter(array_map(static function ($s): string {
            return strtolower(trim($s));
        }, explode(',', $raw)));
        $valid = [];
        foreach ($parts as $code) {
            if (preg_match('/^[a-z]{2}$/', $code)) {
                $valid[] = $code;
            }
        }
        return array_values(array_unique($valid));
    }

    /**
     * @return array<int, array<string, string>>|null
     */
    private static function readCache(string $queryHash): ?array
    {
        try {
            $pdo = Database::pdo();
            $stmt = $pdo->prepare('SELECT `id`, `results_json` FROM `places_cache` WHERE `query_hash` = :h AND `expires_at` > NOW() LIMIT 1');
            $stmt->execute([':h' => $queryHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $data = json_decode((string) $row['results_json'], true);
            if (!is_array($data)) {
                return null;
            }
            $pdo->prepare('UPDATE `places_cache` SET `hit_count` = `hit_count` + 1 WHERE `id` = :id')->execute([':id' => $row['id']]);
            return $data;
        } catch (PDOException $e) {
            return null;
        }
    }

    /**
     * @param array<int, array<string, string>> $results
     */
    private static function writeCache(string $queryHash, string $queryText, string $regionCodes, array $results): void
    {
        $ttlHours = max(1, Env::int('PLACES_CACHE_TTL_HOURS', 24));
        $expiresAt = date('Y-m-d H:i:s', time() + ($ttlHours * 3600));
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO `places_cache` (`query_hash`, `query_text`, `region_codes`, `results_json`, `hit_count`, `expires_at`)
                 VALUES (:h, :q, :r, :j, 0, :e)
                 ON DUPLICATE KEY UPDATE `results_json` = VALUES(`results_json`), `expires_at` = VALUES(`expires_at`)'
            );
            $stmt->execute([
                ':h' => $queryHash,
                ':q' => mb_substr($queryText, 0, 160, 'UTF-8'),
                ':r' => substr($regionCodes, 0, 40),
                ':j' => json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':e' => $expiresAt,
            ]);
        } catch (PDOException $e) {
            Logger::warning('writeCache places gagal', ['msg' => $e->getMessage()]);
        }
    }

    private static function todayCalls(): int
    {
        try {
            $stmt = Database::pdo()->prepare('SELECT `calls` FROM `api_usage_daily` WHERE `usage_date` = :d AND `service` = :s LIMIT 1');
            $stmt->execute([':d' => date('Y-m-d'), ':s' => self::SERVICE_NAME]);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (PDOException $e) {
            return 0;
        }
    }

    private static function remainingToday(int $dailyLimit): int
    {
        return max(0, $dailyLimit - self::todayCalls());
    }

    private static function bumpUsage(string $column): void
    {
        if (!in_array($column, ['calls', 'cache_hits', 'blocked_hits'], true)) {
            return;
        }
        try {
            $sql = "INSERT INTO `api_usage_daily` (`usage_date`, `service`, `{$column}`)
                    VALUES (:d, :s, 1)
                    ON DUPLICATE KEY UPDATE `{$column}` = `{$column}` + 1";
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute([':d' => date('Y-m-d'), ':s' => self::SERVICE_NAME]);
        } catch (PDOException $e) {
            Logger::warning('bumpUsage gagal', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * @param array<int, array<string, string>> $results
     * @return array{ok: bool, fallback_manual: bool, cached: bool, message: string, results: array<int, array<string, string>>, remaining_today: int}
     */
    private static function reply(bool $ok, bool $fallbackManual, bool $cached, string $message, array $results, int $remaining): array
    {
        return [
            'ok' => $ok,
            'fallback_manual' => $fallbackManual,
            'cached' => $cached,
            'message' => $message,
            'results' => $results,
            'remaining_today' => $remaining,
        ];
    }
}
