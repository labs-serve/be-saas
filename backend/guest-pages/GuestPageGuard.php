<?php

declare(strict_types=1);

final class SaasGuestPageGuard
{
    public const INACTIVE_SUBSCRIPTION_MESSAGE = 'Kamu belum berlangganan atau masa berlangganan berakhir.';
    public const INVALID_TELEGRAM_MESSAGE = 'Chat ID Telegram belum diatur atau tidak valid.';

    public function __construct(
        private readonly PDO $db,
        private readonly SaasSubscriptionRepository $subscriptions
    ) {
    }

    public function processableGuestPage(string $identifier): ?array
    {
        if ($identifier === '' || strlen($identifier) > 100) {
            return null;
        }

        $statement = $this->db->prepare(
            'SELECT
                guest_pages.id AS guest_page_id,
                guest_pages.user_id,
                guest_pages.identifier,
                users.username,
                users.whatsapp_number,
                users.account_status,
                users.telegram_chat_id
             FROM guest_pages
             INNER JOIN users ON users.id = guest_pages.user_id
             WHERE guest_pages.identifier = :identifier
             LIMIT 1'
        );
        $statement->execute(['identifier' => $identifier]);
        $guestPage = $statement->fetch();

        if (!is_array($guestPage)) {
            return null;
        }

        if ($guestPage['account_status'] !== 'aktif') {
            return null;
        }

        if (!$this->subscriptions->hasActiveSubscription((int)$guestPage['user_id'])) {
            throw new SaasHttpException(403, self::INACTIVE_SUBSCRIPTION_MESSAGE);
        }

        $telegramChatId = trim((string)$guestPage['telegram_chat_id']);

        if ($telegramChatId === '' || !preg_match('/^-?[0-9A-Za-z_:@.]{3,64}$/', $telegramChatId)) {
            throw new SaasHttpException(422, self::INVALID_TELEGRAM_MESSAGE);
        }

        return $guestPage;
    }
}
