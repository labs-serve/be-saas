<?php

declare(strict_types=1);

final class SaasAdminRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function summary(): array
    {
        $this->markExpiredSubscriptions();

        return [
            'total_users' => $this->count('SELECT COUNT(*) FROM users WHERE role = "user"'),
            'active_users' => $this->count('SELECT COUNT(*) FROM users WHERE role = "user" AND account_status = "aktif"'),
            'inactive_users' => $this->count('SELECT COUNT(*) FROM users WHERE role = "user" AND account_status = "tidak_aktif"'),
            'pending_payments' => $this->count('SELECT COUNT(*) FROM manual_payments WHERE status = "menunggu_konfirmasi"'),
            'approved_payments' => $this->count('SELECT COUNT(*) FROM manual_payments WHERE status = "disetujui"'),
            'active_plans' => $this->count('SELECT COUNT(*) FROM subscription_plans WHERE is_active = 1'),
            'active_bank_accounts' => $this->count('SELECT COUNT(*) FROM bank_accounts WHERE is_active = 1'),
        ];
    }

    public function latestPayments(int $limit = 5): array
    {
        $statement = $this->db->prepare(
            'SELECT
                manual_payments.id,
                manual_payments.payment_code,
                manual_payments.amount,
                manual_payments.status,
                manual_payments.submitted_at,
                manual_payments.created_at,
                users.username AS user_name,
                users.username,
                subscription_plans.name AS plan_name
             FROM manual_payments
             INNER JOIN users ON users.id = manual_payments.user_id
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             ORDER BY manual_payments.created_at DESC
             LIMIT :limit'
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function users(): array
    {
        $this->markExpiredSubscriptions();

        $statement = $this->db->query(
            'SELECT
                users.id,
                users.username,
                users.whatsapp_number,
                users.account_status,
                users.created_at,
                users.updated_at,
                guest_pages.identifier AS guest_identifier,
                CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM subscriptions AS active_guest_subscriptions
                        WHERE active_guest_subscriptions.user_id = users.id
                          AND active_guest_subscriptions.status = "aktif"
                          AND active_guest_subscriptions.started_at <= CURRENT_TIMESTAMP
                          AND active_guest_subscriptions.ended_at > CURRENT_TIMESTAMP
                        LIMIT 1
                    ) THEN 1
                    ELSE 0
                END AS guest_page_active,
                CASE
                    WHEN users.telegram_chat_id IS NULL OR TRIM(users.telegram_chat_id) = "" THEN 0
                    ELSE 1
                END AS telegram_configured,
                (
                    SELECT subscriptions.status
                    FROM subscriptions
                    WHERE subscriptions.user_id = users.id
                    ORDER BY subscriptions.ended_at DESC
                    LIMIT 1
                ) AS subscription_status,
                (
                    SELECT subscriptions.ended_at
                    FROM subscriptions
                    WHERE subscriptions.user_id = users.id
                    ORDER BY subscriptions.ended_at DESC
                    LIMIT 1
                ) AS subscription_ended_at
             FROM users
             LEFT JOIN guest_pages ON guest_pages.user_id = users.id
             WHERE users.role = "user"
             ORDER BY users.created_at DESC'
        );

        return $statement->fetchAll();
    }

    public function userDetail(int $id): ?array
    {
        $this->markExpiredSubscriptionsForUser($id);

        $statement = $this->db->prepare(
            'SELECT
                users.id,
                users.username,
                users.whatsapp_number,
                users.account_status,
                users.created_by,
                users.created_at,
                users.updated_at,
                guest_pages.identifier AS guest_identifier,
                CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM subscriptions AS active_guest_subscriptions
                        WHERE active_guest_subscriptions.user_id = users.id
                          AND active_guest_subscriptions.status = "aktif"
                          AND active_guest_subscriptions.started_at <= CURRENT_TIMESTAMP
                          AND active_guest_subscriptions.ended_at > CURRENT_TIMESTAMP
                        LIMIT 1
                    ) THEN 1
                    ELSE 0
                END AS guest_page_active,
                CASE
                    WHEN users.telegram_chat_id IS NULL OR TRIM(users.telegram_chat_id) = "" THEN 0
                    ELSE 1
                END AS telegram_configured
             FROM users
             LEFT JOIN guest_pages ON guest_pages.user_id = users.id
             WHERE users.id = :id AND users.role = "user"
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        if (!is_array($user)) {
            return null;
        }

        $user['subscriptions'] = $this->subscriptionsForUser($id);
        $user['payments'] = $this->paymentsForUser($id);

        return $user;
    }

    public function createUser(array $data, int $adminId): int
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO users (
                    username, password, role, whatsapp_number, created_by
                 ) VALUES (
                    :username, :password, "user", :whatsapp_number, :created_by
                 )'
            );
            $statement->execute([
                'username' => $data['username'],
                'password' => password_hash($data['password'], PASSWORD_DEFAULT),
                'whatsapp_number' => $data['whatsapp_number'],
                'created_by' => $adminId,
            ]);

            $userId = (int)$this->db->lastInsertId();

            $guestStatement = $this->db->prepare(
                'INSERT INTO guest_pages (user_id, identifier)
                 VALUES (:user_id, :identifier)'
            );
            $guestStatement->execute([
                'user_id' => $userId,
                'identifier' => $this->generateGuestIdentifier($data['username']),
            ]);

            $this->db->commit();

            return $userId;
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function updateUser(int $id, array $data): void
    {
        if (isset($data['password']) && $data['password'] !== null) {
            $statement = $this->db->prepare(
                'UPDATE users
                 SET username = :username,
                     password = :password,
                     whatsapp_number = :whatsapp_number
                 WHERE id = :id AND role = "user"'
            );
            $statement->execute([
                'id' => $id,
                'username' => $data['username'],
                'password' => password_hash($data['password'], PASSWORD_DEFAULT),
                'whatsapp_number' => $data['whatsapp_number'],
            ]);
        } else {
            $statement = $this->db->prepare(
                'UPDATE users
                 SET username = :username,
                     whatsapp_number = :whatsapp_number
                 WHERE id = :id AND role = "user"'
            );
            $statement->execute([
                'id' => $id,
                'username' => $data['username'],
                'whatsapp_number' => $data['whatsapp_number'],
            ]);
        }

        if ($statement->rowCount() === 0 && $this->userDetail($id) === null) {
            throw new SaasHttpException(404, 'User tidak ditemukan.');
        }
    }

    public function updateUserStatus(int $id, string $status): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET account_status = :account_status
             WHERE id = :id AND role = "user"'
        );
        $statement->execute([
            'id' => $id,
            'account_status' => $status,
        ]);

        if ($statement->rowCount() === 0 && $this->userDetail($id) === null) {
            throw new SaasHttpException(404, 'User tidak ditemukan.');
        }
    }

    public function deleteUser(int $id): void
    {
        $proofPaths = [];
        $this->db->beginTransaction();

        try {
            $user = $this->userDetail($id);

            if ($user === null) {
                throw new SaasHttpException(404, 'User tidak ditemukan.');
            }

            $proofStatement = $this->db->prepare(
                'SELECT proof_file_path
                 FROM manual_payments
                 WHERE user_id = :user_id
                   AND proof_file_path IS NOT NULL
                   AND TRIM(proof_file_path) <> ""'
            );
            $proofStatement->execute(['user_id' => $id]);
            $proofPaths = array_map('strval', $proofStatement->fetchAll(PDO::FETCH_COLUMN));

            $this->db->prepare('DELETE FROM guest_pages WHERE user_id = :user_id')->execute(['user_id' => $id]);
            $this->db->prepare('DELETE FROM subscriptions WHERE user_id = :user_id')->execute(['user_id' => $id]);
            $this->db->prepare('DELETE FROM manual_payments WHERE user_id = :user_id')->execute(['user_id' => $id]);

            $statement = $this->db->prepare('DELETE FROM users WHERE id = :id AND role = "user"');
            $statement->execute(['id' => $id]);

            if ($statement->rowCount() !== 1) {
                throw new SaasHttpException(404, 'User tidak ditemukan.');
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        $this->deletePaymentProofFiles($proofPaths);
    }

    public function resetAdminPassword(int $id, string $password): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET password = :password
             WHERE id = :id AND role = "admin"'
        );
        $statement->execute([
            'id' => $id,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        if ($statement->rowCount() === 0) {
            throw new SaasHttpException(404, 'Admin tidak ditemukan.');
        }
    }

    public function updateAdminProfile(int $id, array $data): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET username = :username,
                 whatsapp_number = :whatsapp_number
             WHERE id = :id AND role = "admin"'
        );
        $statement->execute([
            'id' => $id,
            'username' => $data['username'],
            'whatsapp_number' => $data['whatsapp_number'],
        ]);

        if ($statement->rowCount() === 0 && !$this->adminExists($id)) {
            throw new SaasHttpException(404, 'Admin tidak ditemukan.');
        }
    }

    public function adminWhatsappNumbers(): array
    {
        $statement = $this->db->query(
            'SELECT whatsapp_number
             FROM users
             WHERE role = "admin"
               AND account_status = "aktif"
               AND whatsapp_number IS NOT NULL
               AND TRIM(whatsapp_number) <> ""
             ORDER BY id ASC'
        );

        return array_values(array_unique(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN))));
    }

    public function plans(): array
    {
        return $this->db->query(
            'SELECT id, name, duration_type, duration_days, price, description, is_active, created_at, updated_at
             FROM subscription_plans
             ORDER BY duration_days ASC'
        )->fetchAll();
    }

    public function savePlan(?int $id, array $data): int
    {
        if ($id === null) {
            $this->assertPlanDuration((string)$data['duration_type'], (int)$data['duration_days']);

            $statement = $this->db->prepare(
                'INSERT INTO subscription_plans (name, duration_type, duration_days, price, description, is_active)
                 VALUES (:name, :duration_type, :duration_days, :price, :description, :is_active)'
            );
            $statement->execute($data);

            return (int)$this->db->lastInsertId();
        }

        $statement = $this->db->prepare(
            'UPDATE subscription_plans
             SET price = :price,
                 description = :description
             WHERE id = :id'
        );
        $statement->execute(array_merge($data, ['id' => $id]));

        if ($statement->rowCount() === 0 && !$this->planExists($id)) {
            throw new SaasHttpException(404, 'Paket tidak ditemukan.');
        }

        return $id;
    }

    public function bankAccounts(): array
    {
        return $this->db->query(
            'SELECT id, bank_name, account_number, account_holder_name, is_active, created_at, updated_at
             FROM bank_accounts
             ORDER BY is_active DESC, bank_name ASC, account_holder_name ASC'
        )->fetchAll();
    }

    public function saveBankAccount(?int $id, array $data): int
    {
        if ($id === null) {
            $statement = $this->db->prepare(
                'INSERT INTO bank_accounts (bank_name, account_number, account_holder_name, is_active)
                 VALUES (:bank_name, :account_number, :account_holder_name, :is_active)'
            );
            $statement->execute($data);

            return (int)$this->db->lastInsertId();
        }

        $statement = $this->db->prepare(
            'UPDATE bank_accounts
             SET bank_name = :bank_name,
                 account_number = :account_number,
                 account_holder_name = :account_holder_name,
                 is_active = :is_active
             WHERE id = :id'
        );
        $statement->execute(array_merge($data, ['id' => $id]));

        if ($statement->rowCount() === 0 && !$this->bankAccountExists($id)) {
            throw new SaasHttpException(404, 'Rekening pembayaran tidak ditemukan.');
        }

        return $id;
    }

    public function payments(): array
    {
        $statement = $this->db->query(
            'SELECT
                manual_payments.id,
                manual_payments.payment_code,
                manual_payments.amount,
                manual_payments.status,
                manual_payments.submitted_at,
                manual_payments.verified_at,
                manual_payments.created_at,
                users.username AS user_name,
                users.username,
                users.whatsapp_number,
                subscription_plans.name AS plan_name,
                bank_accounts.bank_name
             FROM manual_payments
             INNER JOIN users ON users.id = manual_payments.user_id
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             INNER JOIN bank_accounts ON bank_accounts.id = manual_payments.bank_account_id
             ORDER BY FIELD(manual_payments.status, "menunggu_konfirmasi", "disetujui", "ditolak"),
                      manual_payments.created_at DESC'
        );

        return $statement->fetchAll();
    }

    public function paymentDetail(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT
                manual_payments.id,
                manual_payments.payment_code,
                manual_payments.user_id,
                manual_payments.subscription_plan_id,
                manual_payments.bank_account_id,
                manual_payments.amount,
                manual_payments.status,
                manual_payments.proof_file_path,
                manual_payments.admin_note,
                manual_payments.submitted_at,
                manual_payments.verified_by,
                manual_payments.verified_at,
                manual_payments.created_at,
                manual_payments.updated_at,
                users.username AS user_name,
                users.username,
                users.whatsapp_number,
                subscription_plans.name AS plan_name,
                subscription_plans.duration_days,
                bank_accounts.bank_name,
                bank_accounts.account_number,
                bank_accounts.account_holder_name
             FROM manual_payments
             INNER JOIN users ON users.id = manual_payments.user_id
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             INNER JOIN bank_accounts ON bank_accounts.id = manual_payments.bank_account_id
             WHERE manual_payments.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $payment = $statement->fetch();

        return is_array($payment) ? $payment : null;
    }

    public function approvePayment(int $paymentId, int $adminId, ?string $adminNote): void
    {
        $this->db->beginTransaction();

        try {
            $payment = $this->lockedPayment($paymentId);

            if ($payment === null) {
                throw new SaasHttpException(404, 'Pembayaran tidak ditemukan.');
            }

            if ($payment['status'] === 'disetujui') {
                throw new SaasHttpException(409, 'Pembayaran sudah disetujui.');
            }

            if ($payment['status'] !== 'menunggu_konfirmasi') {
                throw new SaasHttpException(409, 'Pembayaran belum siap diverifikasi.');
            }

            $statement = $this->db->prepare(
                'UPDATE manual_payments
                 SET status = "disetujui",
                     admin_note = :admin_note,
                     verified_by = :verified_by,
                     verified_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = "menunggu_konfirmasi"'
            );
            $statement->execute([
                'id' => $paymentId,
                'admin_note' => $adminNote,
                'verified_by' => $adminId,
            ]);

            if ($statement->rowCount() !== 1) {
                throw new SaasHttpException(409, 'Status pembayaran sudah berubah.');
            }

            $this->createSubscriptionForApprovedPayment($payment);
            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function rejectPayment(int $paymentId, int $adminId, string $adminNote): void
    {
        $statement = $this->db->prepare(
            'UPDATE manual_payments
             SET status = "ditolak",
                 admin_note = :admin_note,
                 verified_by = :verified_by,
                 verified_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = "menunggu_konfirmasi"'
        );
        $statement->execute([
            'id' => $paymentId,
            'admin_note' => $adminNote,
            'verified_by' => $adminId,
        ]);

        if ($statement->rowCount() !== 1) {
            throw new SaasHttpException(409, 'Pembayaran tidak dapat ditolak karena status sudah berubah.');
        }
    }

    private function subscriptionsForUser(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT subscriptions.id, subscriptions.status, subscriptions.started_at, subscriptions.ended_at,
                    subscription_plans.name AS plan_name
             FROM subscriptions
             INNER JOIN subscription_plans ON subscription_plans.id = subscriptions.subscription_plan_id
             WHERE subscriptions.user_id = :user_id
             ORDER BY subscriptions.ended_at DESC'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    private function paymentsForUser(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT manual_payments.id, manual_payments.payment_code, manual_payments.amount,
                    manual_payments.status, manual_payments.created_at, subscription_plans.name AS plan_name
             FROM manual_payments
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             WHERE manual_payments.user_id = :user_id
             ORDER BY manual_payments.created_at DESC'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    private function count(string $sql): int
    {
        return (int)$this->db->query($sql)->fetchColumn();
    }

    private function assertPlanDuration(string $durationType, int $durationDays): void
    {
        $valid = [
            'weekly_1' => 7,
            'weekly_2' => 14,
            'monthly_1' => 30,
            'monthly_2' => 60,
            'monthly_3' => 90,
        ];

        if ($durationType === 'custom') {
            if ($durationDays < 1 || $durationDays > 365) {
                throw new SaasHttpException(422, 'Durasi custom harus antara 1 sampai 365 hari.');
            }

            return;
        }

        if (!isset($valid[$durationType]) || $valid[$durationType] !== $durationDays) {
            throw new SaasHttpException(422, 'Durasi paket tidak sesuai pilihan preset.');
        }
    }

    private function planExists(int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM subscription_plans WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return (bool)$statement->fetchColumn();
    }

    private function bankAccountExists(int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM bank_accounts WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return (bool)$statement->fetchColumn();
    }

    private function adminExists(int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM users WHERE id = :id AND role = "admin" LIMIT 1');
        $statement->execute(['id' => $id]);

        return (bool)$statement->fetchColumn();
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

    private function lockedPayment(int $paymentId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT
                manual_payments.id,
                manual_payments.user_id,
                manual_payments.subscription_plan_id,
                manual_payments.status,
                subscription_plans.duration_days
             FROM manual_payments
             INNER JOIN subscription_plans ON subscription_plans.id = manual_payments.subscription_plan_id
             WHERE manual_payments.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $paymentId]);
        $payment = $statement->fetch();

        return is_array($payment) ? $payment : null;
    }

    private function createSubscriptionForApprovedPayment(array $payment): void
    {
        $this->markExpiredSubscriptionsForUser((int)$payment['user_id']);

        $existing = $this->db->prepare('SELECT COUNT(*) FROM subscriptions WHERE manual_payment_id = :manual_payment_id');
        $existing->execute(['manual_payment_id' => $payment['id']]);

        if ((int)$existing->fetchColumn() > 0) {
            return;
        }

        $now = new DateTimeImmutable($this->databaseNow());

        $active = $this->db->prepare(
            'SELECT ended_at
             FROM subscriptions
             WHERE user_id = :user_id
               AND status = "aktif"
               AND ended_at > CURRENT_TIMESTAMP
             ORDER BY ended_at DESC
             LIMIT 1
             FOR UPDATE'
        );
        $active->execute(['user_id' => $payment['user_id']]);
        $activeEnd = $active->fetchColumn();

        $start = $activeEnd !== false
            ? new DateTimeImmutable((string)$activeEnd)
            : $now;
        $end = $start->modify('+' . (int)$payment['duration_days'] . ' days');

        $statement = $this->db->prepare(
            'INSERT INTO subscriptions (
                user_id, manual_payment_id, subscription_plan_id, status, started_at, ended_at
             ) VALUES (
                :user_id, :manual_payment_id, :subscription_plan_id, "aktif", :started_at, :ended_at
             )'
        );
        $statement->execute([
            'user_id' => $payment['user_id'],
            'manual_payment_id' => $payment['id'],
            'subscription_plan_id' => $payment['subscription_plan_id'],
            'started_at' => $start->format('Y-m-d H:i:s'),
            'ended_at' => $end->format('Y-m-d H:i:s'),
        ]);
    }

    private function databaseNow(): string
    {
        return (string)$this->db->query('SELECT CURRENT_TIMESTAMP')->fetchColumn();
    }

    private function markExpiredSubscriptions(): void
    {
        $this->db->exec(
            'UPDATE subscriptions
             SET status = "berakhir"
             WHERE status = "aktif"
               AND ended_at <= CURRENT_TIMESTAMP'
        );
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

    private function deletePaymentProofFiles(array $proofPaths): void
    {
        $root = dirname(__DIR__, 2);
        $baseDirectory = realpath($root . '/backend/storage/uploads/payment-proofs');

        if ($baseDirectory === false) {
            return;
        }

        foreach ($proofPaths as $proofPath) {
            $normalized = str_replace('\\', '/', trim((string)$proofPath));

            if (str_starts_with($normalized, 'storage/uploads/payment-proofs/')) {
                $normalized = 'backend/' . $normalized;
            }

            if (!str_starts_with($normalized, 'backend/storage/uploads/payment-proofs/')) {
                continue;
            }

            if (str_contains($normalized, '../') || str_contains($normalized, "\0")) {
                continue;
            }

            $absolutePath = realpath($root . '/' . $normalized);

            if ($absolutePath === false || !str_starts_with($absolutePath, $baseDirectory) || !is_file($absolutePath)) {
                continue;
            }

            @unlink($absolutePath);
        }
    }
}
