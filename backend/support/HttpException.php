<?php

declare(strict_types=1);

final class SaasHttpException extends RuntimeException
{
    private int $statusCode;
    private array $payload;

    public function __construct(int $statusCode, string $message, array $extraPayload = [])
    {
        parent::__construct($message);

        $this->statusCode = $statusCode;
        $this->payload = array_merge([
            'ok' => false,
            'message' => $message,
        ], $extraPayload);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}

