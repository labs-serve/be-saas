<?php

declare(strict_types=1);

final class SaasDatabaseConfig
{
    public static function fromEnv(): array
    {
        return [
            'host' => saas_env('DB_HOST', '127.0.0.1'),
            'port' => saas_env('DB_PORT', '3306'),
            'database' => saas_env('DB_DATABASE', 'my-saas'),
            'username' => saas_env('DB_USERNAME', 'root'),
            'password' => saas_env('DB_PASSWORD', ''),
        ];
    }
}

