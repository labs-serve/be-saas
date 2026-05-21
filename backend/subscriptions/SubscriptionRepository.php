<?php

declare(strict_types=1);

final class SaasSubscriptionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function activeSubscriptionForUser(int $userId): ?array
    {
        $this->markExpiredSubscriptionsForUser($userId);

        $statement = $this->db->prepare(
            'SELECT id, user_id, manual_payment_id, subscription_plan_id, status, started_at, ended_at
             FROM subscriptions
             WHERE user_id = :user_id
               AND status = "aktif"
               AND started_at <= CURRENT_TIMESTAMP
               AND ended_at > CURRENT_TIMESTAMP
             ORDER BY ended_at DESC
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);

        $subscription = $statement->fetch();

        return is_array($subscription) ? $subscription : null;
    }

    public function hasActiveSubscription(int $userId): bool
    {
        return $this->activeSubscriptionForUser($userId) !== null;
    }

    public function statusSummaryForUser(int $userId): array
    {
        $this->markExpiredSubscriptionsForUser($userId);

        $active = $this->activeSubscriptionForUser($userId);

        if ($active !== null) {
            return [
                'status' => 'aktif',
                'has_active_subscription' => true,
                'active_until' => $this->entitlementEndForActiveUser($userId) ?? $active['ended_at'],
            ];
        }

        $statement = $this->db->prepare(
            'SELECT status, ended_at
             FROM subscriptions
             WHERE user_id = :user_id
             ORDER BY ended_at DESC
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $latest = $statement->fetch();

        return [
            'status' => is_array($latest) ? $latest['status'] : 'belum_aktif',
            'has_active_subscription' => false,
            'active_until' => is_array($latest) ? $latest['ended_at'] : null,
        ];
    }

    private function entitlementEndForActiveUser(int $userId): ?string
    {
        $statement = $this->db->prepare(
            'SELECT ended_at
             FROM subscriptions
             WHERE user_id = :user_id
               AND status = "aktif"
               AND ended_at > CURRENT_TIMESTAMP
             ORDER BY ended_at DESC
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);

        $endedAt = $statement->fetchColumn();

        return $endedAt !== false ? (string)$endedAt : null;
    }

    public function markExpiredSubscriptionsForUser(int $userId): void
    {
        $statement = $this->db->prepare(
            'UPDATE subscriptions
             SET status = "berakhir"
             WHERE user_id = :user_id
               AND status = "aktif"
               AND ended_at <= CURRENT_TIMESTAMP'
        );
        $statement->execute(['user_id' => $userId]);
    }
}
