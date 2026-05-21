<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

$db = SaasDatabase::connection();
$users = new SaasUserRepository($db);
$subscriptions = new SaasSubscriptionRepository($db);
$auth = new SaasAuthService($users);
$access = new SaasAccessPolicy($auth, $users);
$guestGuard = new SaasGuestPageGuard($db, $subscriptions);
$telegram = new SaasTelegramService((string)saas_env('TELEGRAM_BOT_TOKEN', ''));
$fonnte = new SaasFonnteService((string)saas_env('FONNTE_TOKEN', ''));
$adminRepository = new SaasAdminRepository($db);
$userDashboardRepository = new SaasUserDashboardRepository($db);

$action = (string)($_GET['action'] ?? '');

try {
    match ($action) {
        'login' => handle_login($auth),
        'register' => handle_register($auth, $users),
        'logout' => handle_logout($auth),
        'me' => handle_me($access, $subscriptions),
        'guest-info' => handle_guest_info($guestGuard),
        'guest-submit',
        'guest-submit-guard' => handle_guest_submit_guard($guestGuard, $telegram),
        'admin-dashboard' => handle_admin_dashboard($access, $adminRepository),
        'admin-users' => handle_admin_users($access, $adminRepository),
        'admin-user-save' => handle_admin_user_save($access, $adminRepository),
        'admin-profile-save' => handle_admin_profile_save($access, $adminRepository, $users),
        'admin-password-reset' => handle_admin_password_reset($access, $adminRepository),
        'admin-user-status' => handle_admin_user_status($access, $adminRepository),
        'admin-user-delete' => handle_admin_user_delete($access, $adminRepository),
        'admin-plans' => handle_admin_plans($access, $adminRepository),
        'admin-plan-save' => handle_admin_plan_save($access, $adminRepository),
        'admin-bank-accounts' => handle_admin_bank_accounts($access, $adminRepository),
        'admin-bank-account-save' => handle_admin_bank_account_save($access, $adminRepository),
        'admin-payments' => handle_admin_payments($access, $adminRepository),
        'admin-payment-detail' => handle_admin_payment_detail($access, $adminRepository),
        'payment-proof' => handle_payment_proof($access, $adminRepository, $userDashboardRepository),
        'admin-payment-approve' => handle_admin_payment_approve($access, $adminRepository, $fonnte),
        'admin-payment-reject' => handle_admin_payment_reject($access, $adminRepository, $fonnte),
        'user-dashboard' => handle_user_dashboard($access, $subscriptions, $userDashboardRepository),
        'user-profile-save' => handle_user_profile_save($access, $userDashboardRepository),
        'user-password-reset' => handle_user_password_reset($access, $users),
        'user-telegram-chats' => handle_user_telegram_chats($access, $telegram),
        'user-guest-pdf' => handle_user_guest_pdf($access, $subscriptions, $userDashboardRepository),
        'user-payment-create' => handle_user_payment_create($access, $adminRepository, $userDashboardRepository, $fonnte),
        default => throw new SaasHttpException(404, 'Endpoint tidak ditemukan.'),
    };
} catch (SaasHttpException $exception) {
    if (is_guest_submit_action($action)) {
        if (in_array($exception->statusCode(), [403, 422], true)) {
            SaasResponse::guestError((string)$exception->payload()['message'], 403);
        }

        SaasResponse::guestError();
    }

    SaasResponse::json($exception->payload(), $exception->statusCode());
} catch (PDOException $exception) {
    if (is_guest_submit_action($action)) {
        SaasResponse::guestError();
    }

    if ($exception->getCode() === '23000') {
        SaasResponse::json([
            'ok' => false,
            'message' => 'Data tidak dapat disimpan karena nilai unik sudah digunakan.',
        ], 422);
    }

    SaasResponse::json([
        'ok' => false,
        'message' => 'Terjadi kesalahan pada server.',
    ], 500);
} catch (Throwable) {
    if (is_guest_submit_action($action)) {
        SaasResponse::guestError();
    }

    SaasResponse::json([
        'ok' => false,
        'message' => 'Terjadi kesalahan pada server.',
    ], 500);
}

function is_guest_submit_action(string $action): bool
{
    return in_array($action, ['guest-submit', 'guest-submit-guard'], true);
}

function handle_login(SaasAuthService $auth): never
{
    SaasRequest::requireMethod('POST');

    $body = SaasRequest::body();
    $login = SaasRequest::string($body, 'login', 191);
    $password = SaasRequest::string($body, 'password', 255);
    $role = SaasRequest::string($body, 'role', 10);

    if (!in_array($role, ['admin', 'user'], true)) {
        throw new SaasHttpException(422, 'Role login tidak valid.');
    }

    $user = $auth->login($login, $password, $role);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Login berhasil.',
        'user' => $user,
    ]);
}

function handle_register(SaasAuthService $auth, SaasUserRepository $users): never
{
    SaasRequest::requireMethod('POST');

    $body = SaasRequest::body();
    $username = SaasRequest::string($body, 'username', 80);
    $password = SaasRequest::string($body, 'password', 255);
    $passwordConfirmation = SaasRequest::string($body, 'password_confirmation', 255);
    $whatsapp = SaasRequest::optionalString($body, 'whatsapp_number', 32);

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,80}$/', $username)) {
        throw new SaasHttpException(422, 'Username hanya boleh huruf, angka, titik, garis bawah, dan garis hubung.');
    }

    if (strlen($password) < 8) {
        throw new SaasHttpException(422, 'Password minimal 8 karakter.');
    }

    if ($password !== $passwordConfirmation) {
        throw new SaasHttpException(422, 'Konfirmasi password tidak sama.');
    }

    if ($whatsapp !== null && !preg_match('/^[0-9+()\-\s]{7,32}$/', $whatsapp)) {
        throw new SaasHttpException(422, 'Format nomor WhatsApp tidak valid.');
    }

    $users->createRegisteredUser([
        'username' => $username,
        'password' => $password,
        'whatsapp_number' => $whatsapp,
    ]);

    $user = $auth->login($username, $password, 'user');

    SaasResponse::json([
        'ok' => true,
        'message' => 'Registrasi berhasil.',
        'user' => $user,
    ]);
}

function handle_logout(SaasAuthService $auth): never
{
    SaasRequest::requireMethod('POST');
    $auth->logout();

    SaasResponse::json([
        'ok' => true,
        'message' => 'Logout berhasil.',
    ]);
}

function handle_me(SaasAccessPolicy $access, SaasSubscriptionRepository $subscriptions): never
{
    SaasRequest::requireMethod('GET');
    $user = $access->requireLogin();
    $safeUser = $access->safeCurrentUser($user);

    SaasResponse::json([
        'ok' => true,
        'user' => $safeUser,
        'subscription' => $user['role'] === 'user'
            ? $subscriptions->statusSummaryForUser((int)$user['id'])
            : null,
    ]);
}

function handle_guest_submit_guard(SaasGuestPageGuard $guestGuard, SaasTelegramService $telegram): never
{
    SaasRequest::requireMethod('POST');
    $body = SaasRequest::body();

    $identifier = SaasRequest::string($body, 'identifier', 100);
    $guestPage = $guestGuard->processableGuestPage($identifier);

    if ($guestPage === null) {
        SaasResponse::guestError();
    }

    $phone = SaasRequest::string($body, 'phone_simulation', 32);
    $pin = SaasRequest::string($body, 'pin_simulation', 32);

    if (!preg_match('/^[0-9+()\-\s]{6,32}$/', $phone)) {
        SaasResponse::guestError();
    }

    if (!preg_match('/^[A-Za-z0-9._\- ]{3,32}$/', $pin)) {
        SaasResponse::guestError();
    }

    $telegram->sendGuestSimulation($guestPage, $phone, $pin);

    SaasResponse::json(['ok' => true]);
}

function handle_guest_info(SaasGuestPageGuard $guestGuard): never
{
    SaasRequest::requireMethod('GET');
    $identifier = SaasRequest::string($_GET, 'identifier', 100);
    $guestPage = $guestGuard->processableGuestPage($identifier);

    if ($guestPage === null) {
        SaasResponse::guestError();
    }

    SaasResponse::json([
        'ok' => true,
        'guest' => [
            'identifier' => $guestPage['identifier'],
            'support_whatsapp' => $guestPage['whatsapp_number'] ?? null,
        ],
    ]);
}

function handle_admin_dashboard(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();

    SaasResponse::json([
        'ok' => true,
        'summary' => $adminRepository->summary(),
        'latest_payments' => $adminRepository->latestPayments(),
    ]);
}

function handle_admin_users(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();

    SaasResponse::json([
        'ok' => true,
        'users' => $adminRepository->users(),
    ]);
}

function handle_admin_user_save(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $admin = $access->requireAdmin();
    $body = SaasRequest::body();
    $id = SaasRequest::optionalInt($body, 'id');

    $password = SaasRequest::optionalString($body, 'password', 255);

    if ($id === null && $password === null) {
        throw new SaasHttpException(422, 'Password awal wajib diisi.');
    }

    if ($password !== null && strlen($password) < 8) {
        throw new SaasHttpException(422, 'Password minimal 8 karakter.');
    }

    $data = [
        'username' => SaasRequest::string($body, 'username', 80),
        'password' => $password,
        'whatsapp_number' => SaasRequest::optionalString($body, 'whatsapp_number', 32),
    ];

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,80}$/', $data['username'])) {
        throw new SaasHttpException(422, 'Username hanya boleh huruf, angka, titik, garis bawah, dan garis hubung.');
    }

    if ($data['whatsapp_number'] !== null && !preg_match('/^[0-9+()\-\s]{7,32}$/', $data['whatsapp_number'])) {
        throw new SaasHttpException(422, 'Format nomor WhatsApp tidak valid.');
    }

    if ($id === null) {
        $id = $adminRepository->createUser($data, (int)$admin['id']);
        $message = 'User berhasil dibuat.';
    } else {
        $adminRepository->updateUser($id, $data);
        $message = 'User berhasil diperbarui.';
    }

    SaasResponse::json([
        'ok' => true,
        'message' => $message,
        'id' => $id,
    ]);
}

function handle_admin_user_status(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $access->requireAdmin();
    $body = SaasRequest::body();
    $id = SaasRequest::int($body, 'id');
    $status = SaasRequest::string($body, 'account_status', 20);

    if (!in_array($status, ['aktif', 'tidak_aktif'], true)) {
        throw new SaasHttpException(422, 'Status akun tidak valid.');
    }

    $user = $adminRepository->userDetail($id);

    if ($user === null) {
        throw new SaasHttpException(404, 'User tidak ditemukan.');
    }

    $adminRepository->updateUserStatus($id, $status);

    SaasResponse::json([
        'ok' => true,
        'message' => $status === 'aktif' ? 'User berhasil diaktifkan.' : 'User berhasil dinonaktifkan.',
    ]);
}

function handle_admin_user_delete(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $access->requireAdmin();
    $body = SaasRequest::body();

    $adminRepository->deleteUser(SaasRequest::int($body, 'id'));

    SaasResponse::json([
        'ok' => true,
        'message' => 'User berhasil dihapus.',
    ]);
}

function handle_admin_profile_save(
    SaasAccessPolicy $access,
    SaasAdminRepository $adminRepository,
    SaasUserRepository $users
): never {
    SaasRequest::requireMethod('POST');
    $admin = $access->requireAdmin();
    $body = SaasRequest::body();

    $data = [
        'username' => SaasRequest::string($body, 'username', 80),
        'whatsapp_number' => SaasRequest::optionalString($body, 'whatsapp_number', 32),
    ];

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,80}$/', $data['username'])) {
        throw new SaasHttpException(422, 'Username hanya boleh huruf, angka, titik, garis bawah, dan garis hubung.');
    }

    if ($data['whatsapp_number'] !== null && !preg_match('/^[0-9+()\-\s]{7,32}$/', $data['whatsapp_number'])) {
        throw new SaasHttpException(422, 'Format nomor WhatsApp tidak valid.');
    }

    $adminRepository->updateAdminProfile((int)$admin['id'], $data);
    $updatedAdmin = $users->findById((int)$admin['id']);

    if ($updatedAdmin === null) {
        throw new SaasHttpException(404, 'Admin tidak ditemukan.');
    }

    SaasResponse::json([
        'ok' => true,
        'message' => 'Profil admin berhasil diperbarui.',
        'user' => $users->safeUser($updatedAdmin),
    ]);
}

function handle_admin_password_reset(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $admin = $access->requireAdmin();
    $body = SaasRequest::body();
    $currentPassword = SaasRequest::string($body, 'current_password', 255);
    $password = SaasRequest::string($body, 'password', 255);

    if (!password_verify($currentPassword, (string)$admin['password'])) {
        throw new SaasHttpException(422, 'Password lama tidak sesuai.');
    }

    if (strlen($password) < 8) {
        throw new SaasHttpException(422, 'Password minimal 8 karakter.');
    }

    $adminRepository->resetAdminPassword((int)$admin['id'], $password);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Password admin berhasil diubah.',
    ]);
}

function handle_admin_plans(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();

    SaasResponse::json([
        'ok' => true,
        'plans' => $adminRepository->plans(),
    ]);
}

function handle_admin_plan_save(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $access->requireAdmin();
    $body = SaasRequest::body();
    $id = SaasRequest::optionalInt($body, 'id');
    $price = SaasRequest::decimal($body, 'price');

    if ($price <= 0) {
        throw new SaasHttpException(422, 'Harga paket harus lebih dari 0.');
    }

    $data = [
        'price' => $price,
        'description' => SaasRequest::optionalString($body, 'description', 1000),
    ];

    if ($id === null) {
        $data = array_merge($data, [
            'name' => SaasRequest::string($body, 'name', 120),
            'duration_type' => SaasRequest::string($body, 'duration_type', 32),
            'duration_days' => SaasRequest::int($body, 'duration_days'),
            'is_active' => SaasRequest::bool($body, 'is_active') ? 1 : 0,
        ]);
    }

    $planId = $adminRepository->savePlan($id, $data);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Paket berhasil disimpan.',
        'id' => $planId,
    ]);
}

function handle_admin_bank_accounts(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();

    SaasResponse::json([
        'ok' => true,
        'bank_accounts' => $adminRepository->bankAccounts(),
    ]);
}

function handle_admin_bank_account_save(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('POST');
    $access->requireAdmin();
    $body = SaasRequest::body();
    $id = SaasRequest::optionalInt($body, 'id');
    $accountNumber = SaasRequest::string($body, 'account_number', 64);

    if (!preg_match('/^[0-9 .-]{4,64}$/', $accountNumber)) {
        throw new SaasHttpException(422, 'Format nomor rekening tidak valid.');
    }

    $bankAccountId = $adminRepository->saveBankAccount($id, [
        'bank_name' => SaasRequest::string($body, 'bank_name', 120),
        'account_number' => $accountNumber,
        'account_holder_name' => SaasRequest::string($body, 'account_holder_name', 150),
        'is_active' => SaasRequest::bool($body, 'is_active') ? 1 : 0,
    ]);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Rekening berhasil disimpan.',
        'id' => $bankAccountId,
    ]);
}

function handle_admin_payments(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();

    SaasResponse::json([
        'ok' => true,
        'payments' => $adminRepository->payments(),
    ]);
}

function handle_admin_payment_detail(SaasAccessPolicy $access, SaasAdminRepository $adminRepository): never
{
    SaasRequest::requireMethod('GET');
    $access->requireAdmin();
    $id = SaasRequest::int($_GET, 'id');
    $payment = $adminRepository->paymentDetail($id);

    if ($payment === null) {
        throw new SaasHttpException(404, 'Pembayaran tidak ditemukan.');
    }

    SaasResponse::json([
        'ok' => true,
        'payment' => payment_payload($payment),
    ]);
}

function handle_payment_proof(
    SaasAccessPolicy $access,
    SaasAdminRepository $adminRepository,
    SaasUserDashboardRepository $userRepository
): never {
    SaasRequest::requireMethod('GET');
    $currentUser = $access->requireLogin();
    $paymentId = SaasRequest::int($_GET, 'id');

    if ($currentUser['role'] === 'admin') {
        $access->requireAdmin();
        $payment = $adminRepository->paymentDetail($paymentId);
    } else {
        $user = $access->requireUser();
        $payment = $userRepository->paymentForUser((int)$user['id'], $paymentId);
    }

    if (!is_array($payment) || trim((string)($payment['proof_file_path'] ?? '')) === '') {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    serve_payment_proof((string)$payment['proof_file_path']);
}

function handle_admin_payment_approve(
    SaasAccessPolicy $access,
    SaasAdminRepository $adminRepository,
    SaasFonnteService $fonnte
): never
{
    SaasRequest::requireMethod('POST');
    $admin = $access->requireAdmin();
    $body = SaasRequest::body();
    $paymentId = SaasRequest::int($body, 'id');

    $adminRepository->approvePayment(
        $paymentId,
        (int)$admin['id'],
        SaasRequest::optionalString($body, 'admin_note', 1000)
    );

    $warning = notify_payment_approved_whatsapp($adminRepository, $fonnte, $paymentId);

    SaasResponse::json([
        'ok' => true,
        'message' => $warning ?? 'Pembayaran berhasil disetujui dan notifikasi WhatsApp terkirim.',
    ]);
}

function handle_admin_payment_reject(
    SaasAccessPolicy $access,
    SaasAdminRepository $adminRepository,
    SaasFonnteService $fonnte
): never
{
    SaasRequest::requireMethod('POST');
    $admin = $access->requireAdmin();
    $body = SaasRequest::body();
    $paymentId = SaasRequest::int($body, 'id');
    $adminNote = SaasRequest::string($body, 'admin_note', 1000);

    $adminRepository->rejectPayment(
        $paymentId,
        (int)$admin['id'],
        $adminNote
    );

    $warning = notify_payment_rejected_whatsapp($adminRepository, $fonnte, $paymentId, $adminNote);

    SaasResponse::json([
        'ok' => true,
        'message' => $warning ?? 'Pembayaran berhasil ditolak dan notifikasi WhatsApp terkirim.',
    ]);
}

function notify_payment_approved_whatsapp(
    SaasAdminRepository $adminRepository,
    SaasFonnteService $fonnte,
    int $paymentId
): ?string {
    $payment = $adminRepository->paymentDetail($paymentId);

    if (!is_array($payment)) {
        return 'Pembayaran berhasil disetujui, tetapi data pembayaran tidak ditemukan untuk notifikasi WhatsApp.';
    }

    $whatsappNumber = trim((string)($payment['whatsapp_number'] ?? ''));

    if ($whatsappNumber === '') {
        return 'Pembayaran berhasil disetujui, tetapi nomor WhatsApp user belum diisi.';
    }

    $link = user_subscription_link();
    $message = implode("\n", [
        'Pembayaran langganan kamu sudah disetujui.',
        '',
        'Kode pembayaran: ' . ($payment['payment_code'] ?? '-'),
        'Paket: ' . ($payment['plan_name'] ?? '-'),
        'Berlaku: ' . (int)($payment['duration_days'] ?? 0) . ' hari',
        '',
        'Buka halaman langganan:',
        $link,
    ]);

    try {
        $fonnte->sendMessage($whatsappNumber, $message);
    } catch (Throwable) {
        return 'Pembayaran berhasil disetujui, tetapi notifikasi WhatsApp gagal dikirim.';
    }

    return null;
}

function notify_payment_rejected_whatsapp(
    SaasAdminRepository $adminRepository,
    SaasFonnteService $fonnte,
    int $paymentId,
    string $adminNote
): ?string {
    $payment = $adminRepository->paymentDetail($paymentId);

    if (!is_array($payment)) {
        return 'Pembayaran berhasil ditolak, tetapi data pembayaran tidak ditemukan untuk notifikasi WhatsApp.';
    }

    $whatsappNumber = trim((string)($payment['whatsapp_number'] ?? ''));

    if ($whatsappNumber === '') {
        return 'Pembayaran berhasil ditolak, tetapi nomor WhatsApp user belum diisi.';
    }

    $link = user_subscription_link();
    $message = implode("\n", [
        'Pembayaran langganan kamu ditolak.',
        '',
        'Kode pembayaran: ' . ($payment['payment_code'] ?? '-'),
        'Paket: ' . ($payment['plan_name'] ?? '-'),
        'Catatan admin: ' . ($adminNote !== '' ? $adminNote : '-'),
        '',
        'Buka halaman langganan:',
        $link,
    ]);

    try {
        $fonnte->sendMessage($whatsappNumber, $message);
    } catch (Throwable) {
        return 'Pembayaran berhasil ditolak, tetapi notifikasi WhatsApp gagal dikirim.';
    }

    return null;
}

function handle_user_dashboard(
    SaasAccessPolicy $access,
    SaasSubscriptionRepository $subscriptions,
    SaasUserDashboardRepository $userRepository
): never {
    SaasRequest::requireMethod('GET');
    $user = $access->requireUser();
    $userId = (int)$user['id'];
    $guestPage = $userRepository->guestPageForUser($userId);
    $subscription = $subscriptions->statusSummaryForUser($userId);

    SaasResponse::json([
        'ok' => true,
        'profile' => $userRepository->profile($userId),
        'subscription' => $subscription,
        'subscriptions' => $userRepository->subscriptionsForUser($userId),
        'plans' => $userRepository->availablePlans(),
        'bank_accounts' => $userRepository->activeBankAccounts(),
        'payments' => payments_payload($userRepository->paymentsForUser($userId)),
        'guest_page' => user_guest_payload($guestPage, (bool)$subscription['has_active_subscription']),
    ]);
}

function handle_user_profile_save(SaasAccessPolicy $access, SaasUserDashboardRepository $userRepository): never
{
    SaasRequest::requireMethod('POST');
    $user = $access->requireUser();
    $body = SaasRequest::body();
    $whatsapp = SaasRequest::optionalString($body, 'whatsapp_number', 32);
    $telegramChatId = SaasRequest::optionalString($body, 'telegram_chat_id', 64);

    if ($whatsapp !== null && !preg_match('/^[0-9+()\-\s]{7,32}$/', $whatsapp)) {
        throw new SaasHttpException(422, 'Format nomor WhatsApp tidak valid.');
    }

    if ($telegramChatId !== null && !preg_match('/^-?[0-9A-Za-z_:@.]{3,64}$/', $telegramChatId)) {
        throw new SaasHttpException(422, 'Format chat ID Telegram tidak valid.');
    }

    $userRepository->updateProfile((int)$user['id'], [
        'whatsapp_number' => $whatsapp,
        'telegram_chat_id' => $telegramChatId,
    ]);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Profil berhasil diperbarui.',
        'profile' => $userRepository->profile((int)$user['id']),
    ]);
}

function handle_user_password_reset(SaasAccessPolicy $access, SaasUserRepository $users): never
{
    SaasRequest::requireMethod('POST');
    $user = $access->requireUser();
    $body = SaasRequest::body();
    $currentPassword = SaasRequest::string($body, 'current_password', 255);
    $password = SaasRequest::string($body, 'password', 255);
    $passwordConfirmation = SaasRequest::string($body, 'password_confirmation', 255);

    if (!password_verify($currentPassword, (string)$user['password'])) {
        throw new SaasHttpException(422, 'Password lama tidak sesuai.');
    }

    if (strlen($password) < 8) {
        throw new SaasHttpException(422, 'Password minimal 8 karakter.');
    }

    if ($password !== $passwordConfirmation) {
        throw new SaasHttpException(422, 'Konfirmasi password tidak sama.');
    }

    $users->updatePassword((int)$user['id'], $password);

    SaasResponse::json([
        'ok' => true,
        'message' => 'Password berhasil diubah.',
    ]);
}

function handle_user_telegram_chats(SaasAccessPolicy $access, SaasTelegramService $telegram): never
{
    SaasRequest::requireMethod('GET');
    $access->requireUser();

    try {
        $chats = $telegram->availableChats();
    } catch (Throwable) {
        throw new SaasHttpException(502, 'Daftar Chat ID Telegram belum bisa dimuat. Pastikan bot aktif dan akun Telegram sudah mengirim /start.');
    }

    SaasResponse::json([
        'ok' => true,
        'chats' => $chats,
    ]);
}

function handle_user_guest_pdf(
    SaasAccessPolicy $access,
    SaasSubscriptionRepository $subscriptions,
    SaasUserDashboardRepository $userRepository
): never {
    SaasRequest::requireMethod('GET');
    $user = $access->requireUser();
    $userId = (int)$user['id'];
    $guestPage = $userRepository->guestPageForUser($userId);
    $subscription = $subscriptions->statusSummaryForUser($userId);
    $payload = user_guest_payload($guestPage, (bool)$subscription['has_active_subscription']);
    $identifier = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string)$payload['identifier']) ?: 'guest';
    $pdf = SaasGuestRecoveryPdf::make((string)$payload['link'], dirname(__DIR__, 2));

    SaasResponse::pdf($pdf, 'pemulihan-akun-' . $identifier . '.pdf');
}

function handle_user_payment_create(
    SaasAccessPolicy $access,
    SaasAdminRepository $adminRepository,
    SaasUserDashboardRepository $userRepository,
    SaasFonnteService $fonnte
): never
{
    SaasRequest::requireMethod('POST');
    $user = $access->requireUser();
    $userId = (int)$user['id'];
    $body = SaasRequest::body();
    $planId = SaasRequest::int($body, 'subscription_plan_id');
    $bankAccountId = SaasRequest::int($body, 'bank_account_id');

    if (!has_uploaded_payment_proof()) {
        throw new SaasHttpException(422, 'Bukti transfer wajib diunggah.');
    }

    $payment = $userRepository->createPaymentWithConfirmation(
        $userId,
        $planId,
        $bankAccountId,
        save_user_payment_proof($userId)
    );

    notify_user_payment_whatsapp($adminRepository, $fonnte, $user, $payment, 'Pembayaran baru dikirim.');

    SaasResponse::json([
        'ok' => true,
        'message' => 'Pembayaran dan bukti transfer berhasil dikirim.',
        'payment' => payment_payload($payment),
    ]);
}

function user_guest_payload(array $guestPage, bool $hasActiveSubscription): array
{
    $configuredFrontendUrl = rtrim((string)saas_env('FRONTEND_URL', ''), '/');
    $configuredAppUrl = rtrim((string)saas_env('APP_URL', ''), '/');
    $appUrl = $configuredFrontendUrl !== ''
        ? $configuredFrontendUrl
        : ($configuredAppUrl !== '' ? $configuredAppUrl : request_app_base_url());
    $guestPath = '/' . ltrim((string)saas_env('FRONTEND_GUEST_PATH', '/guest.html'), '/');
    $path = $guestPath . '?identifier=' . rawurlencode((string)$guestPage['identifier']);

    return [
        'id' => (int)$guestPage['id'],
        'identifier' => $guestPage['identifier'],
        'is_active' => $hasActiveSubscription ? 1 : 0,
        'link' => $appUrl !== '' ? $appUrl . $path : $path,
        'created_at' => $guestPage['created_at'],
        'updated_at' => $guestPage['updated_at'],
    ];
}

function user_subscription_link(): string
{
    return frontend_link('user.html?tab=subscriptions');
}

function admin_payment_link(int $paymentId): string
{
    return frontend_link('admin.html?tab=payments&payment_id=' . rawurlencode((string)$paymentId));
}

function notify_user_payment_whatsapp(
    SaasAdminRepository $adminRepository,
    SaasFonnteService $fonnte,
    array $user,
    array $payment,
    string $title
): void {
    $targets = $adminRepository->adminWhatsappNumbers();

    if ($targets === []) {
        return;
    }

    $link = admin_payment_link((int)$payment['id']);
    $message = implode("\n", [
        $title,
        '',
        'Kode pembayaran: ' . ($payment['payment_code'] ?? '-'),
        'User: @' . ($user['username'] ?? '-'),
        'Paket: ' . ($payment['plan_name'] ?? '-'),
        'Nominal: Rp ' . number_format((float)($payment['amount'] ?? 0), 0, ',', '.'),
        '',
        'Buka halaman pembayaran:',
        $link,
    ]);

    foreach ($targets as $target) {
        try {
            $fonnte->sendMessage((string)$target, $message);
        } catch (Throwable) {
            continue;
        }
    }
}

function frontend_link(string $path): string
{
    $configuredFrontendUrl = rtrim((string)saas_env('FRONTEND_URL', ''), '/');
    $configuredAppUrl = rtrim((string)saas_env('APP_URL', ''), '/');
    $baseUrl = $configuredFrontendUrl !== ''
        ? $configuredFrontendUrl
        : ($configuredAppUrl !== '' ? $configuredAppUrl . '/frontend' : request_app_base_url() . '/frontend');

    return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
}

function payments_payload(array $payments): array
{
    return array_map(static fn (array $payment): array => payment_payload($payment), $payments);
}

function payment_payload(array $payment): array
{
    $payment['has_proof_file'] = trim((string)($payment['proof_file_path'] ?? '')) !== '';
    unset($payment['proof_file_path']);

    return $payment;
}

function request_app_base_url(): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');

    if ($host === '') {
        return '';
    }

    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    $scheme = (string)($_SERVER['REQUEST_SCHEME'] ?? ($https ? 'https' : 'http'));
    $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    $rootPath = preg_replace('#/backend/api$#', '', $scriptDir) ?? '';
    $rootPath = $rootPath === '/' ? '' : rtrim($rootPath, '/');

    return $scheme . '://' . $host . $rootPath;
}

function save_user_payment_proof(int $userId): ?string
{
    if (!isset($_FILES['proof_file']) || !is_array($_FILES['proof_file'])) {
        return null;
    }

    $file = $_FILES['proof_file'];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new SaasHttpException(422, 'File bukti pembayaran gagal diunggah.');
    }

    if ((int)$file['size'] > 5 * 1024 * 1024) {
        throw new SaasHttpException(422, 'Ukuran file bukti pembayaran terlalu besar.');
    }

    $tmpName = (string)($file['tmp_name'] ?? '');

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new SaasHttpException(422, 'File bukti pembayaran tidak valid.');
    }

    $originalName = (string)($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'];

    if (!in_array($extension, $allowedExtensions, true)) {
        throw new SaasHttpException(422, 'Tipe file bukti pembayaran tidak didukung.');
    }

    $detectedMime = mime_content_type($tmpName) ?: '';
    $allowedMimes = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'pdf' => ['application/pdf'],
    ];

    if (!in_array($detectedMime, $allowedMimes[$extension], true)) {
        throw new SaasHttpException(422, 'Isi file bukti pembayaran tidak sesuai tipe file.');
    }

    $root = dirname(__DIR__, 2);
    $relativeDirectory = 'backend/storage/uploads/payment-proofs/' . $userId;
    $absoluteDirectory = $root . '/' . $relativeDirectory;

    if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0775, true) && !is_dir($absoluteDirectory)) {
        throw new SaasHttpException(500, 'Folder upload tidak dapat disiapkan.');
    }

    $filename = 'proof-' . date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
    $absolutePath = $absoluteDirectory . '/' . $filename;

    if (!move_uploaded_file($tmpName, $absolutePath)) {
        throw new SaasHttpException(500, 'File bukti pembayaran tidak dapat disimpan.');
    }

    return $relativeDirectory . '/' . $filename;
}

function has_uploaded_payment_proof(): bool
{
    if (!isset($_FILES['proof_file']) || !is_array($_FILES['proof_file'])) {
        return false;
    }

    return ($_FILES['proof_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

function serve_payment_proof(string $relativePath): never
{
    $normalized = str_replace('\\', '/', trim($relativePath));

    if (str_starts_with($normalized, 'storage/uploads/payment-proofs/')) {
        $normalized = 'backend/' . $normalized;
    }

    if (!str_starts_with($normalized, 'backend/storage/uploads/payment-proofs/')) {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    if (str_contains($normalized, '../') || str_contains($normalized, "\0")) {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    $root = dirname(__DIR__, 2);
    $baseDirectory = realpath($root . '/backend/storage/uploads/payment-proofs');
    $absolutePath = realpath($root . '/' . $normalized);

    if ($baseDirectory === false || $absolutePath === false || !str_starts_with($absolutePath, $baseDirectory)) {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    if (!is_file($absolutePath)) {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
    $contentTypes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
    ];

    if (!isset($contentTypes[$extension])) {
        throw new SaasHttpException(404, 'Bukti pembayaran tidak ditemukan.');
    }

    SaasResponse::file($absolutePath, basename($absolutePath), $contentTypes[$extension]);
}
