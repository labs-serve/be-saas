<?php

declare(strict_types=1);

final class SaasUserDashboardRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function profile(int $userId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, username, whatsapp_number, telegram_chat_id,
                    account_status, created_at, updated_at
             FROM users
             WHERE id = :id AND role = "user"
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $profile = $statement->fetch();

        return is_array($profile) ? $profile : null;
    }

    public function updateProfile(int $userId, array $data): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET whatsapp_number = :whatsapp_number,
                 telegram_chat_id = :telegram_chat_id
             WHERE id = :id AND role = "user"'
        );
        $statement->execute([
            'id' => $userId,
            'whatsapp_number' => $data['whatsapp_number'],
            'telegram_chat_id' => $data['telegram_chat_id'],
        ]);
    }

    public function availablePlans(): array
    {
        return $this->db->query(
            'SELECT id, name, duration_type, duration_days, price, description
             FROM subscription_plans
             WHERE is_active = 1
             ORDER BY duration_days ASC'
        )->fetchAll();
    }

    public function activeBankAccounts(): array
    {
        return $this->db->query(
            'SELECT id, bank_name, account_number, account_holder_name
             FROM bank_accounts
             WHERE is_active = 1
             ORDER BY bank_name ASC, account_holder_name ASC'
        )->fetchAll();
    }

    public function paymentsForUser(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT
                manual_payments.id,
                manual_payments.payment_code,
                manual_payments.amount,
                manual_payments.status,
                manual_payments.proof_file_path,
                manual_payments.admin_note,
                manual_payments.submitted_at,
                manual_payments.verified_at,
                manual_payments.created_at,
                subscription_plans.name AS plan_name,
                subscription_plans.duration_days,
                bank_accounts.bank_name,
                bank_accounts.account_number,
                bank_accounts.account_holder_name
             FROM manual_payments
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             INNER JOIN bank_accounts ON bank_accounts.id = manual_payments.bank_account_id
             WHERE manual_payments.user_id = :user_id
             ORDER BY manual_payments.created_at DESC'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function createPaymentWithConfirmation(
        int $userId,
        int $planId,
        int $bankAccountId,
        ?string $proofFilePath
    ): array {
        if ($proofFilePath === null) {
            throw new SaasHttpException(422, 'Bukti transfer wajib diunggah.');
        }

        $plan = $this->activePlan($planId);

        if ($plan === null) {
            throw new SaasHttpException(422, 'Paket tidak tersedia.');
        }

        $bankAccount = $this->activeBankAccount($bankAccountId);

        if ($bankAccount === null) {
            throw new SaasHttpException(422, 'Rekening pembayaran tidak tersedia.');
        }

        $statement = $this->db->prepare(
            'INSERT INTO manual_payments (
                payment_code, user_id, subscription_plan_id, bank_account_id, amount,
                status, proof_file_path, submitted_at
             ) VALUES (
                :payment_code, :user_id, :subscription_plan_id, :bank_account_id, :amount,
                "menunggu_konfirmasi", :proof_file_path, CURRENT_TIMESTAMP
             )'
        );
        $statement->execute([
            'payment_code' => $this->generatePaymentCode(),
            'user_id' => $userId,
            'subscription_plan_id' => $planId,
            'bank_account_id' => $bankAccountId,
            'amount' => $plan['price'],
            'proof_file_path' => $proofFilePath,
        ]);

        $paymentId = (int)$this->db->lastInsertId();

        return $this->paymentForUser($userId, $paymentId);
    }

    public function paymentForUser(int $userId, int $paymentId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT
                manual_payments.id,
                manual_payments.payment_code,
                manual_payments.amount,
                manual_payments.status,
                manual_payments.proof_file_path,
                manual_payments.admin_note,
                manual_payments.submitted_at,
                manual_payments.verified_at,
                manual_payments.created_at,
                subscription_plans.name AS plan_name,
                subscription_plans.duration_days,
                bank_accounts.bank_name,
                bank_accounts.account_number,
                bank_accounts.account_holder_name
             FROM manual_payments
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             INNER JOIN bank_accounts ON bank_accounts.id = manual_payments.bank_account_id
             WHERE manual_payments.id = :id AND manual_payments.user_id = :user_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => $paymentId,
            'user_id' => $userId,
        ]);
        $payment = $statement->fetch();

        return is_array($payment) ? $payment : null;
    }

    public function subscriptionsForUser(int $userId): array
    {
        $this->markExpiredSubscriptionsForUser($userId);

        $statement = $this->db->prepare(
            'SELECT subscriptions.id, subscriptions.status, subscriptions.started_at, subscriptions.ended_at,
                    subscription_plans.name AS plan_name, subscription_plans.duration_days
             FROM subscriptions
             INNER JOIN subscription_plans ON subscription_plans.id = subscriptions.subscription_plan_id
             WHERE subscriptions.user_id = :user_id
             ORDER BY subscriptions.ended_at DESC'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function guestPageForUser(int $userId): array
    {
        $this->ensureGuestPage($userId);

        $statement = $this->db->prepare(
            'SELECT id, user_id, identifier, created_at, updated_at
             FROM guest_pages
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetch();
    }

    private function activePlan(int $planId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, duration_days, price
             FROM subscription_plans
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $planId]);
        $plan = $statement->fetch();

        return is_array($plan) ? $plan : null;
    }

    private function markExpiredSubscriptionsForUser(int $userId): void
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

    private function activeBankAccount(int $bankAccountId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, bank_name, account_number, account_holder_name
             FROM bank_accounts
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId]);
        $bankAccount = $statement->fetch();

        return is_array($bankAccount) ? $bankAccount : null;
    }

    private function generatePaymentCode(): string
    {
        do {
            $code = 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $statement = $this->db->prepare('SELECT COUNT(*) FROM manual_payments WHERE payment_code = :payment_code');
            $statement->execute(['payment_code' => $code]);
        } while ((int)$statement->fetchColumn() > 0);

        return $code;
    }

    private function ensureGuestPage(int $userId): void
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM guest_pages WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        if ((int)$statement->fetchColumn() > 0) {
            return;
        }

        $profile = $this->profile($userId);
        $username = is_array($profile) ? (string)$profile['username'] : 'user';

        $insert = $this->db->prepare(
            'INSERT INTO guest_pages (user_id, identifier)
             VALUES (:user_id, :identifier)'
        );
        $insert->execute([
            'user_id' => $userId,
            'identifier' => $this->generateGuestIdentifier($username),
        ]);
    }

    private function generateGuestIdentifier(string $username): string
    {
        $prefix = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $username) ?: 'user');
        $prefix = trim(substr($prefix, 0, 32), '-');

        do {
            $identifier = $prefix . '-' . bin2hex(random_bytes(4));
            $statement = $this->db->prepare('SELECT COUNT(*) FROM guest_pages WHERE identifier = :identifier');
            $statement->execute(['identifier' => $identifier]);
        } while ((int)$statement->fetchColumn() > 0);

        return $identifier;
    }
}
