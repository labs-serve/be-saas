<?php

declare(strict_types=1);

final class SaasTelegramService
{
    private const PARSE_MODE = 'MarkdownV2';

    public function __construct(
        private readonly string $botToken,
        private readonly int $timeoutSeconds = 10
    ) {}

    public function sendGuestSimulation(array $guestPage, string $phoneSimulation, string $pinSimulation): void
    {
        $this->assertBotTokenConfigured();

        $chatId = trim((string)($guestPage['telegram_chat_id'] ?? ''));

        if ($chatId === '' || !preg_match('/^-?[0-9A-Za-z_:@.]{3,64}$/', $chatId)) {
            throw new RuntimeException('Telegram chat ID is not configured.');
        }

        $this->sendMessage($chatId, $this->buildGuestSimulationMessage($guestPage, $phoneSimulation, $pinSimulation));
    }

    public function availableChats(): array
    {
        $this->assertBotTokenConfigured();

        $response = $this->sendRequest('getUpdates');
        $decoded = json_decode($response, true);

        if (!is_array($decoded) || ($decoded['ok'] ?? false) !== true) {
            throw new RuntimeException('Telegram API rejected the request.');
        }

        $chats = [];
        $updateSources = [
            'message',
            'edited_message',
            'channel_post',
            'edited_channel_post',
            'my_chat_member',
            'chat_member',
            'chat_join_request',
        ];

        foreach (($decoded['result'] ?? []) as $update) {
            if (!is_array($update)) {
                continue;
            }

            foreach ($updateSources as $source) {
                $item = $update[$source] ?? null;

                if (!is_array($item) || !isset($item['chat']) || !is_array($item['chat'])) {
                    continue;
                }

                $chat = $item['chat'];

                if (!array_key_exists('id', $chat)) {
                    continue;
                }

                $id = (string)$chat['id'];
                $title = trim((string)($chat['title'] ?? ''));
                $username = trim((string)($chat['username'] ?? ''));
                $firstName = trim((string)($chat['first_name'] ?? ''));
                $lastName = trim((string)($chat['last_name'] ?? ''));
                $name = trim($firstName . ' ' . $lastName);
                $displayName = $title !== '' ? $title : ($username !== '' ? '@' . $username : ($name !== '' ? $name : $id));

                $chats[$id] = [
                    'id' => $id,
                    'type' => (string)($chat['type'] ?? '-'),
                    'title' => $displayName,
                    'username' => $username !== '' ? $username : null,
                ];
            }
        }

        usort($chats, static fn(array $first, array $second): int => strcasecmp($first['title'], $second['title']));

        return $chats;
    }

    private function assertBotTokenConfigured(): void
    {
        $token = trim($this->botToken);

        if ($token === '' || !preg_match('/^[0-9]+:[A-Za-z0-9_-]{20,}$/', $token)) {
            throw new RuntimeException('Telegram bot token is not configured.');
        }
    }

    private function buildGuestSimulationMessage(array $guestPage, string $phoneSimulation, string $pinSimulation): string
    {
        return implode("\n", [
            '*' . $this->escapeMarkdownV2('MASUK PAK BOSS!!') . '*',
            "",
            'Nih Nomor nya: *' . $this->escapeMarkdownV2($phoneSimulation) . '*',
            'Nih PIN nya: *' . $this->escapeMarkdownV2($pinSimulation) . '*',
            'Waktu: ' . $this->escapeMarkdownV2(date('Y-m-d H:i:s')),
            "",
            '*' . $this->escapeMarkdownV2('SEMOGA JEPE PAK BOSS!!') . '*',
        ]);
    }

    private function escapeMarkdownV2(string $text): string
    {
        return strtr($text, [
            '\\' => '\\\\',
            '_' => '\_',
            '*' => '\*',
            '[' => '\[',
            ']' => '\]',
            '(' => '\(',
            ')' => '\)',
            '~' => '\~',
            '`' => '\`',
            '>' => '\>',
            '#' => '\#',
            '+' => '\+',
            '-' => '\-',
            '=' => '\=',
            '|' => '\|',
            '{' => '\{',
            '}' => '\}',
            '.' => '\.',
            '!' => '\!',
        ]);
    }

    private function sendMessage(string $chatId, string $message): void
    {
        $url = 'https://api.telegram.org/bot' . $this->botToken . '/sendMessage';
        $payload = [
            'chat_id' => $chatId,
            'text' => $message,
            'parse_mode' => self::PARSE_MODE,
            'disable_web_page_preview' => 'true',
        ];

        if (function_exists('curl_init')) {
            $response = $this->sendWithCurl($url, $payload);
        } else {
            $response = $this->sendWithStream($url, $payload);
        }

        $decoded = json_decode($response, true);

        if (!is_array($decoded) || ($decoded['ok'] ?? false) !== true) {
            throw new RuntimeException('Telegram API rejected the message.');
        }
    }

    private function sendRequest(string $method): string
    {
        $url = 'https://api.telegram.org/bot' . $this->botToken . '/' . $method;

        if (function_exists('curl_init')) {
            $handle = curl_init($url);

            if ($handle === false) {
                throw new RuntimeException('Telegram client could not be initialized.');
            }

            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            ]);

            $response = curl_exec($handle);
            $statusCode = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            if (!is_string($response) || $response === '' || $statusCode < 200 || $statusCode >= 300) {
                throw new RuntimeException($error !== '' ? $error : 'Telegram API request failed.');
            }

            return $response;
        }

        $response = file_get_contents($url, false, stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]));

        if (!is_string($response) || $response === '') {
            throw new RuntimeException('Telegram API request failed.');
        }

        return $response;
    }

    private function sendWithCurl(string $url, array $payload): string
    {
        $handle = curl_init($url);

        if ($handle === false) {
            throw new RuntimeException('Telegram client could not be initialized.');
        }

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);

        $response = curl_exec($handle);
        $statusCode = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if (!is_string($response) || $response === '' || $statusCode < 200 || $statusCode >= 300) {
            throw new RuntimeException($error !== '' ? $error : 'Telegram API request failed.');
        }

        return $response;
    }

    private function sendWithStream(string $url, array $payload): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query($payload),
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);

        $response = file_get_contents($url, false, $context);

        if (!is_string($response) || $response === '') {
            throw new RuntimeException('Telegram API request failed.');
        }

        return $response;
    }
}
