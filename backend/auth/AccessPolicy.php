<?php

declare(strict_types=1);

final class SaasAccessPolicy
{
    public function __construct(
        private readonly SaasAuthService $auth,
        private readonly SaasUserRepository $users
    ) {
    }

    public function requireLogin(): array
    {
        $user = $this->auth->currentUser();

        if ($user === null) {
            throw new SaasHttpException(401, 'Anda harus login.');
        }

        return $user;
    }

    public function requireAdmin(): array
    {
        $user = $this->requireLogin();
        $this->requireActiveAccount($user);

        if ($user['role'] !== 'admin') {
            throw new SaasHttpException(403, 'Akses admin ditolak.');
        }

        return $user;
    }

    public function requireUser(): array
    {
        $user = $this->requireLogin();
        $this->requireActiveAccount($user);

        if ($user['role'] !== 'user') {
            throw new SaasHttpException(403, 'Akses user ditolak.');
        }

        return $user;
    }

    public function safeCurrentUser(array $user): array
    {
        return $this->users->safeUser($user);
    }

    private function requireActiveAccount(array $user): void
    {
        if ($user['account_status'] !== 'aktif') {
            throw new SaasHttpException(403, 'Akun tidak aktif.');
        }
    }
}
