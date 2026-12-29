<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Helper response HTTP: render view, redirect, JSON, CSV.
 */
final class Response
{
    public static function redirect(string $path, int $code = 302): void
    {
        $url = (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0)
            ? $path
            : Config::url($path);

        header('Location: ' . $url, true, $code);
        exit;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Render view di dalam layout.
     *
     * @param array<string, mixed> $data
     */
    public static function view(string $view, array $data = [], ?string $layout = 'layouts/admin'): void
    {
        $viewFile = APP_ROOT . '/app/Views/' . ltrim($view, '/') . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            echo 'View tidak ditemukan: ' . Security::e($view);
            exit;
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout === null) {
            echo $content;
            return;
        }

        $layoutFile = APP_ROOT . '/app/Views/' . ltrim($layout, '/') . '.php';
        if (!is_file($layoutFile)) {
            echo $content;
            return;
        }

        require $layoutFile;
    }

    public static function csv(string $filename, array $headers, array $rows): void
    {
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'export.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            exit;
        }
        // UTF-8 BOM agar Microsoft Excel langsung membaca kolom & karakter Indonesia rapi
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            $safeRow = array_map(static function ($cell): string {
                return Security::csvSafe((string) $cell);
            }, $row);
            fputcsv($out, $safeRow);
        }
        fclose($out);
        exit;
    }
}
