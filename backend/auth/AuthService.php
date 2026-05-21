<?php

declare(strict_types=1);

final class SaasAuthService
{
    public const SESSION_USER_ID = 'auth_user_id';

    public function __construct(private readonly SaasUserRepository $users)
    {
    }

    public function login(string $login, string $password, string $expectedRole): array
    {
        $this->assertLoginRole($expectedRole);

        $user = $this->users->findByLogin($login);

        if ($user === null || !password_verify($password, (string)$user['password'])) {
            throw new SaasHttpException(401, 'Login tidak valid.');
        }

        if ($user['account_status'] !== 'aktif') {
            throw new SaasHttpException(403, 'Akun tidak aktif.');
        }

        if ($user['role'] !== $expectedRole) {
            throw new SaasHttpException(403, 'Role tidak memiliki akses ke area ini.');
        }

        $this->regenerateSessionId();
        $_SESSION[self::SESSION_USER_ID] = (int)$user['id'];

        return $this->users->safeUser($user);
    }

    public function logout(): void
    {
        unset($_SESSION[self::SESSION_USER_ID]);

        $this->regenerateSessionId();
    }

    public function currentUser(): ?array
    {
        $userId = $_SESSION[self::SESSION_USER_ID] ?? null;

        if (!is_int($userId) && !ctype_digit((string)$userId)) {
            return null;
        }

        return $this->users->findById((int)$userId);
    }

    private function assertLoginRole(string $role): void
    {
        if (!in_array($role, ['admin', 'user'], true)) {
            throw new SaasHttpException(422, 'Role login tidak valid.');
        }
    }

    private function regenerateSessionId(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }
}
