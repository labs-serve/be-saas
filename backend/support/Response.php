<?php

declare(strict_types=1);

final class SaasResponse
{
    public static function json(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: no-store');

        echo json_encode($payload, JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function guestError(string $message = 'Terjadi kesalahan pada server', int $statusCode = 500): never
    {
        self::json([
            'ok' => false,
            'message' => $message,
        ], $statusCode);
    }

    public static function file(string $absolutePath, string $downloadName, string $contentType): never
    {
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . (string)filesize($absolutePath));
        header('Content-Disposition: inline; filename="' . addcslashes($downloadName, '"\\') . '"');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: private, no-store');

        readfile($absolutePath);
        exit;
    }

    public static function pdf(string $contents, string $downloadName): never
    {
        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . (string)strlen($contents));
        header('Content-Disposition: attachment; filename="' . addcslashes($downloadName, '"\\') . '"');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: private, no-store');

        echo $contents;
        exit;
    }
}
