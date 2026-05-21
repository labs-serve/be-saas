<?php

declare(strict_types=1);

final class SaasFonnteService
{
    public function __construct(
        private readonly string $token,
        private readonly int $timeoutSeconds = 15
    ) {
    }

    public function sendMessage(string $target, string $message): void
    {
        $token = trim($this->token);

        if ($token === '') {
            throw new RuntimeException('Fonnte token is not configured.');
        }

        $normalizedTarget = $this->normalizeTarget($target);

        if ($normalizedTarget === '') {
            throw new RuntimeException('WhatsApp target is not configured.');
        }

        $response = $this->sendRequest([
            'target' => $normalizedTarget,
            'message' => $message,
            'countryCode' => '62',
        ]);

        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            throw new RuntimeException('Fonnte rejected the message.');
        }

        $status = $decoded['status'] ?? false;

        if (!($status === true || $status === 'true' || $status === 1 || $status === '1')) {
            throw new RuntimeException('Fonnte rejected the message.');
        }
    }

    private function normalizeTarget(string $target): string
    {
        $digits = preg_replace('/\D+/', '', $target) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }

    private function sendRequest(array $payload): string
    {
        $url = 'https://api.fonnte.com/send';

        if (function_exists('curl_init')) {
            $handle = curl_init();

            if ($handle === false) {
                throw new RuntimeException('Fonnte client could not be initialized.');
            }

            curl_setopt_array($handle, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . trim($this->token),
                ],
            ]);

            $response = curl_exec($handle);
            $statusCode = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            if (!is_string($response) || $response === '' || $statusCode < 200 || $statusCode >= 300) {
                throw new RuntimeException($error !== '' ? $error : 'Fonnte API request failed.');
            }

            return $response;
        }

        $headers = [
            'Authorization: ' . trim($this->token),
        ];

        $response = file_get_contents($url, false, stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => http_build_query($payload),
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]));

        if (!is_string($response) || $response === '') {
            throw new RuntimeException('Fonnte API request failed.');
        }

        return $response;
    }
}
