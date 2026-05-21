<?php

declare(strict_types=1);

final class SaasRequest
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function requireMethod(string $method): void
    {
        if (self::method() !== strtoupper($method)) {
            throw new SaasHttpException(405, 'Metode request tidak diizinkan.');
        }
    }

    public static function body(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (str_contains($contentType, 'application/json')) {
            $rawBody = file_get_contents('php://input') ?: '';
            $decoded = json_decode($rawBody, true);

            if ($rawBody !== '' && !is_array($decoded)) {
                throw new SaasHttpException(400, 'Format JSON tidak valid.');
            }

            return is_array($decoded) ? $decoded : [];
        }

        return $_POST;
    }

    public static function string(array $source, string $key, int $maxLength): string
    {
        $value = trim((string)($source[$key] ?? ''));

        if ($value === '') {
            throw new SaasHttpException(422, 'Data wajib belum lengkap.');
        }

        if (strlen($value) > $maxLength) {
            throw new SaasHttpException(422, 'Data melebihi batas panjang.');
        }

        return $value;
    }

    public static function optionalString(array $source, string $key, int $maxLength): ?string
    {
        if (!isset($source[$key])) {
            return null;
        }

        $value = trim((string)$source[$key]);

        if ($value === '') {
            return null;
        }

        if (strlen($value) > $maxLength) {
            throw new SaasHttpException(422, 'Data melebihi batas panjang.');
        }

        return $value;
    }

    public static function optionalInt(array $source, string $key): ?int
    {
        if (!isset($source[$key]) || $source[$key] === '') {
            return null;
        }

        if (filter_var($source[$key], FILTER_VALIDATE_INT) === false) {
            throw new SaasHttpException(422, 'Format data tidak valid.');
        }

        return (int)$source[$key];
    }

    public static function int(array $source, string $key): int
    {
        $value = self::optionalInt($source, $key);

        if ($value === null) {
            throw new SaasHttpException(422, 'ID data wajib diisi.');
        }

        return $value;
    }

    public static function bool(array $source, string $key): bool
    {
        if (!array_key_exists($key, $source)) {
            throw new SaasHttpException(422, 'Data wajib belum lengkap.');
        }

        $value = $source[$key];

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['1', 'true', 'aktif', 'active', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($normalized, ['0', 'false', 'tidak_aktif', 'inactive', 'no', 'off'], true)) {
                return false;
            }
        }

        throw new SaasHttpException(422, 'Format data tidak valid.');
    }

    public static function decimal(array $source, string $key): float
    {
        $value = trim((string)($source[$key] ?? ''));

        if ($value === '' || !is_numeric($value)) {
            throw new SaasHttpException(422, 'Format nominal tidak valid.');
        }

        $decimal = (float)$value;

        if ($decimal < 0) {
            throw new SaasHttpException(422, 'Nominal tidak boleh negatif.');
        }

        return $decimal;
    }
}
