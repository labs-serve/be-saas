<?php

declare(strict_types=1);

final class SaasUserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function createRegisteredUser(array $data): int
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO users (
                    username, password, role, whatsapp_number, account_status
                 ) VALUES (
                    :username, :password, "user", :whatsapp_number, "aktif"
                 )'
            );
            $statement->execute([
                'username' => $data['username'],
                'password' => password_hash($data['password'], PASSWORD_DEFAULT),
                'whatsapp_number' => $data['whatsapp_number'],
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

    public function findByLogin(string $login): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, username, password, role, whatsapp_number, telegram_chat_id,
                    account_status, created_by, created_at, updated_at
             FROM users
             WHERE username = :login
             LIMIT 1'
        );
        $statement->execute([
            'login' => $login,
        ]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, username, password, role, whatsapp_number, telegram_chat_id,
                    account_status, created_by, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    public function safeUser(array $user): array
    {
        return [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'whatsapp_number' => $user['whatsapp_number'],
            'account_status' => $user['account_status'],
            'telegram_configured' => trim((string)($user['telegram_chat_id'] ?? '')) !== '',
            'created_at' => $user['created_at'],
            'updated_at' => $user['updated_at'],
        ];
    }

    public function updatePassword(int $id, string $password): void
    {
        $statement = $this->db->prepare(
            'UPDATE users
             SET password = :password
             WHERE id = :id'
        );
        $statement->execute([
            'id' => $id,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        if ($statement->rowCount() === 0) {
            throw new SaasHttpException(404, 'User tidak ditemukan.');
        }
    }

    private function generateGuestIdentifier(string $username): string
    {
        $prefix = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $username) ?: 'user');
        $prefix = trim(substr($prefix, 0, 32), '-');
        $prefix = $prefix !== '' ? $prefix : 'user';

        do {
            $identifier = $prefix . '-' . bin2hex(random_bytes(4));
            $statement = $this->db->prepare('SELECT COUNT(*) FROM guest_pages WHERE identifier = :identifier');
            $statement->execute(['identifier' => $identifier]);
        } while ((int)$statement->fetchColumn() > 0);

        return $identifier;
    }
}
