<?php

declare(strict_types=1);

$backendRoot = __DIR__;
$composerAutoload = dirname($backendRoot) . '/vendor/autoload.php';

require_once $backendRoot . '/config/env.php';

if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

saas_configure_error_reporting();
saas_send_cors_headers();
saas_handle_preflight();
saas_start_session();

require_once $backendRoot . '/config/database.php';
require_once $backendRoot . '/support/HttpException.php';
require_once $backendRoot . '/support/Request.php';
require_once $backendRoot . '/support/Response.php';
require_once $backendRoot . '/data/Database.php';
require_once $backendRoot . '/data/UserRepository.php';
require_once $backendRoot . '/subscriptions/SubscriptionRepository.php';
require_once $backendRoot . '/auth/AuthService.php';
require_once $backendRoot . '/auth/AccessPolicy.php';
require_once $backendRoot . '/guest-pages/GuestPageGuard.php';
require_once $backendRoot . '/telegram/TelegramService.php';
require_once $backendRoot . '/whatsapp/FonnteService.php';
require_once $backendRoot . '/admin/AdminRepository.php';
require_once $backendRoot . '/user/UserDashboardRepository.php';
require_once $backendRoot . '/pdf/GuestRecoveryPdf.php';

function saas_configure_error_reporting(): void
{
    error_reporting(E_ALL);

    $environment = strtolower((string)saas_env('APP_ENV', 'production'));
    ini_set('display_errors', in_array($environment, ['local', 'development'], true) ? '1' : '0');
}

function saas_send_cors_headers(): void
{
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));

    if ($origin === '') {
        return;
    }

    if (!in_array($origin, saas_allowed_origins(), true)) {
        return;
    }

    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: ' . saas_requested_cors_headers());
    header('Access-Control-Max-Age: 86400');
    header('Vary: Origin', false);
}

function saas_handle_preflight(): void
{
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'OPTIONS') {
        return;
    }

    http_response_code(204);
    header('Content-Length: 0');
    exit;
}

function saas_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    $sameSite = saas_session_same_site();
    $secure = saas_env_bool('SESSION_COOKIE_SECURE', saas_request_is_https());
    $lifetime = saas_session_lifetime_seconds();

    ini_set('session.gc_maxlifetime', (string)$lifetime);
    ini_set('session.cookie_lifetime', (string)$lifetime);

    if ($sameSite === 'None') {
        $secure = true;
    }

    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);

    session_start();
}

function saas_allowed_origins(): array
{
    $origins = [];
    $configured = (string)saas_env('CORS_ALLOWED_ORIGINS', '');

    foreach (explode(',', $configured) as $origin) {
        $normalized = saas_normalize_origin($origin);

        if ($normalized !== null) {
            $origins[] = $normalized;
        }
    }

    foreach (['FRONTEND_URL', 'APP_URL'] as $key) {
        $normalized = saas_normalize_origin((string)saas_env($key, ''));

        if ($normalized !== null) {
            $origins[] = $normalized;
        }
    }

    return array_values(array_unique($origins));
}

function saas_requested_cors_headers(): string
{
    $requestedHeaders = trim((string)($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? ''));

    return $requestedHeaders !== '' ? $requestedHeaders : 'Content-Type, X-Requested-With';
}

function saas_normalize_origin(string $value): ?string
{
    $value = trim($value);

    if ($value === '' || $value === '*') {
        return null;
    }

    $parts = parse_url($value);

    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return rtrim($value, '/');
    }

    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower((string)$parts['host']);
    $port = isset($parts['port']) ? ':' . (string)$parts['port'] : '';

    return $scheme . '://' . $host . $port;
}

function saas_session_same_site(): string
{
    $value = strtolower(trim((string)saas_env('SESSION_SAME_SITE', 'Lax')));

    return match ($value) {
        'none' => 'None',
        'strict' => 'Strict',
        default => 'Lax',
    };
}

function saas_session_lifetime_seconds(): int
{
    $days = (int)saas_env('SESSION_LIFETIME_DAYS', '30');

    if ($days < 1) {
        $days = 30;
    }

    if ($days > 365) {
        $days = 365;
    }

    return $days * 86400;
}

function saas_env_bool(string $key, bool $default): bool
{
    $value = saas_env($key);

    if ($value === null) {
        return $default;
    }

    return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
}

function saas_request_is_https(): bool
{
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));

    if ($https !== '' && $https !== 'off') {
        return true;
    }

    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}
