<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Penanganan upload lampiran foto masukan pelanggan yang diperketat (public unauthenticated upload):
 *  - Hanya gambar JPG, PNG, WebP (cek ekstensi, tolak double-ext berbahaya, finfo bytes, & getimagesize).
 *  - Batas ketat: ukuran maks 2 MB, dimensi maks 6000x6000px, total piksel maks 25 MP (cegah image bomb).
 *  - Re-encode otomatis lewat GD bila tersedia di server untuk membersihkan EXIF & payload polyglot.
 *  - Nama file acak CSPRNG 32-hex; disimpan di storage/feedback_uploads/ yang terblokir .htaccess.
 *  - Disajikan HANYA lewat proxy PHP terautentikasi dengan header nosniff & CSP ketat.
 */
final class FeedbackUpload
{
    public const MAX_BYTES = 2097152; // 2 MB
    public const MAX_DIM = 6000;
    public const MAX_PIXELS = 25000000; // 25 MP

    /** @var array<string, string> */
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var array<int, string> */
    private const ALLOWED_IMAGETYPES = [
        IMAGETYPE_JPEG,
        IMAGETYPE_PNG,
        IMAGETYPE_WEBP,
    ];

    public static function dir(): string
    {
        return APP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'feedback_uploads';
    }

    /**
     * @param array<string, mixed> $file Entri dari $_FILES
     * @return array{ok: bool, filename?: string, mime?: string, error?: string}
     */
    public static function save(array $file): array
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Ukuran foto terlalu besar. Maksimal 2 MB.'];
        }
        if ($err === UPLOAD_ERR_PARTIAL || $err === UPLOAD_ERR_NO_TMP_DIR || $err === UPLOAD_ERR_CANT_WRITE) {
            return ['ok' => false, 'error' => 'Foto gagal diunggah. Silakan coba lagi.'];
        }
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File foto tidak valid.'];
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $origName = strtolower(trim((string) ($file['name'] ?? '')));
        $size = (int) ($file['size'] ?? 0);

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Sumber file upload tidak valid.'];
        }
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'Ukuran foto wajib di bawah 2 MB.'];
        }

        // Cek ekstensi & blokir double-extension skrip (mis. shell.php.jpg)
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['ok' => false, 'error' => 'Format foto hanya mendukung JPG, PNG, atau WebP.'];
        }
        if (preg_match('/\.(php\d?|phtml|phar|cgi|pl|py|sh|js|html?|svg|xml)\./i', $origName)) {
            return ['ok' => false, 'error' => 'Nama file tidak diizinkan.'];
        }

        // Cek magic bytes asli dengan finfo (JANGAN percaya $_FILES['type']!)
        if (!function_exists('finfo_open')) {
            return ['ok' => false, 'error' => 'Server belum mendukung validasi MIME upload (fileinfo).'];
        }
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $fi ? (string) finfo_file($fi, $tmp) : '';
        if ($fi) {
            finfo_close($fi);
        }
        if (!isset(self::ALLOWED_MIMES[$detectedMime])) {
            return ['ok' => false, 'error' => 'Isi file bukan gambar JPG, PNG, atau WebP yang valid.'];
        }

        // Validasi struktur & dimensi gambar (anti image bomb / polyglot)
        $info = @getimagesize($tmp);
        if ($info === false) {
            return ['ok' => false, 'error' => 'File gambar rusak atau tidak dikenali.'];
        }
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $imgType = (int) ($info[2] ?? 0);
        if (!in_array($imgType, self::ALLOWED_IMAGETYPES, true)) {
            return ['ok' => false, 'error' => 'Tipe gambar tidak didukung.'];
        }
        if ($width < 1 || $height < 1 || $width > self::MAX_DIM || $height > self::MAX_DIM || ($width * $height) > self::MAX_PIXELS) {
            return ['ok' => false, 'error' => 'Dimensi gambar terlalu besar (maks. 6000×6000 px).'];
        }

        $safeExt = self::ALLOWED_MIMES[$detectedMime];
        $filename = bin2hex(random_bytes(16)) . '.' . $safeExt;
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            Logger::error('Gagal membuat folder storage/feedback_uploads');
            return ['ok' => false, 'error' => 'Penyimpanan foto sedang bermasalah.'];
        }
        $dest = $dir . DIRECTORY_SEPARATOR . $filename;

        // Re-encode via GD jika tersedia (strips EXIF & trailing bytes sepenuhnya)
        $saved = false;
        if (function_exists('imagecreatetruecolor')) {
            $saved = self::reencodeWithGd($tmp, $dest, $imgType);
        }
        if (!$saved) {
            $saved = @move_uploaded_file($tmp, $dest);
        }
        if (!$saved || !is_file($dest)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan foto. Silakan coba lagi.'];
        }

        @chmod($dest, 0640);
        return ['ok' => true, 'filename' => $filename, 'mime' => $detectedMime];
    }

    public static function isSafeFilename(?string $filename): bool
    {
        return is_string($filename) && (bool) preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename);
    }

    public static function serve(string $filename, string $mime): void
    {
        if (!self::isSafeFilename($filename) || !isset(self::ALLOWED_MIMES[$mime])) {
            http_response_code(404);
            exit;
        }
        $baseDir = realpath(self::dir());
        $filePath = realpath(self::dir() . DIRECTORY_SEPARATOR . basename($filename));
        if ($baseDir === false || $filePath === false || strpos($filePath, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($filePath)) {
            http_response_code(404);
            exit;
        }

        $ext = self::ALLOWED_MIMES[$mime];
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($filePath));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'");
        header('Content-Disposition: inline; filename="lampiran.' . $ext . '"');
        header('Cache-Control: private, max-age=3600');
        readfile($filePath);
        exit;
    }

    public static function delete(?string $filename): void
    {
        if (!self::isSafeFilename($filename)) {
            return;
        }
        $baseDir = realpath(self::dir());
        $filePath = realpath(self::dir() . DIRECTORY_SEPARATOR . basename((string) $filename));
        if ($baseDir !== false && $filePath !== false && strpos($filePath, $baseDir . DIRECTORY_SEPARATOR) === 0 && is_file($filePath)) {
            @unlink($filePath);
        }
    }

    private static function reencodeWithGd(string $src, string $dest, int $imgType): bool
    {
        try {
            $img = null;
            if ($imgType === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
                $img = @imagecreatefromjpeg($src);
            } elseif ($imgType === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
                $img = @imagecreatefrompng($src);
            } elseif ($imgType === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
                $img = @imagecreatefromwebp($src);
            }
            if (!$img) {
                return false;
            }
            $ok = false;
            if ($imgType === IMAGETYPE_JPEG && function_exists('imagejpeg')) {
                $ok = @imagejpeg($img, $dest, 86);
            } elseif ($imgType === IMAGETYPE_PNG && function_exists('imagepng')) {
                imagesavealpha($img, true);
                $ok = @imagepng($img, $dest, 6);
            } elseif ($imgType === IMAGETYPE_WEBP && function_exists('imagewebp')) {
                $ok = @imagewebp($img, $dest, 84);
            }
            imagedestroy($img);
            return $ok;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
