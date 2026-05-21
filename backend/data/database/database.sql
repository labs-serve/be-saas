SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS manual_payments;
DROP TABLE IF EXISTS guest_pages;
DROP TABLE IF EXISTS bank_accounts;
DROP TABLE IF EXISTS subscription_plans;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(80) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL,
    whatsapp_number VARCHAR(32) NULL,
    telegram_chat_id VARCHAR(64) NULL,
    account_status ENUM('aktif', 'tidak_aktif') NOT NULL DEFAULT 'aktif',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role (role),
    KEY idx_users_account_status (account_status),
    KEY idx_users_created_by (created_by),
    CONSTRAINT fk_users_created_by
        FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscription_plans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    duration_type VARCHAR(32) NOT NULL,
    duration_days INT UNSIGNED NOT NULL,
    price DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_subscription_plans_duration (duration_type, duration_days),
    KEY idx_subscription_plans_is_active (is_active),
    CONSTRAINT chk_subscription_plans_duration_days
        CHECK (duration_days BETWEEN 1 AND 365),
    CONSTRAINT chk_subscription_plans_duration_mapping
        CHECK (
            (duration_type = 'weekly_1' AND duration_days = 7)
            OR (duration_type = 'weekly_2' AND duration_days = 14)
            OR (duration_type = 'monthly_1' AND duration_days = 30)
            OR (duration_type = 'monthly_2' AND duration_days = 60)
            OR (duration_type = 'monthly_3' AND duration_days = 90)
            OR (duration_type = 'custom' AND duration_days BETWEEN 1 AND 365)
        ),
    CONSTRAINT chk_subscription_plans_price
        CHECK (price >= 0),
    CONSTRAINT chk_subscription_plans_is_active
        CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bank_name VARCHAR(120) NOT NULL,
    account_number VARCHAR(64) NOT NULL,
    account_holder_name VARCHAR(150) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_accounts_bank_number (bank_name, account_number),
    KEY idx_bank_accounts_is_active (is_active),
    CONSTRAINT chk_bank_accounts_is_active
        CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE manual_payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_code VARCHAR(50) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    subscription_plan_id BIGINT UNSIGNED NOT NULL,
    bank_account_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    status ENUM(
        'menunggu_pembayaran',
        'menunggu_konfirmasi',
        'disetujui',
        'ditolak',
        'dibatalkan',
        'kedaluwarsa'
    ) NOT NULL DEFAULT 'menunggu_pembayaran',
    proof_file_path VARCHAR(255) NULL,
    admin_note TEXT NULL,
    submitted_at TIMESTAMP NULL DEFAULT NULL,
    verified_by BIGINT UNSIGNED NULL,
    verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_manual_payments_payment_code (payment_code),
    KEY idx_manual_payments_user_id (user_id),
    KEY idx_manual_payments_subscription_plan_id (subscription_plan_id),
    KEY idx_manual_payments_bank_account_id (bank_account_id),
    KEY idx_manual_payments_status (status),
    KEY idx_manual_payments_verified_by (verified_by),
    CONSTRAINT fk_manual_payments_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_manual_payments_subscription_plan
        FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plans (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_manual_payments_bank_account
        FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_manual_payments_verified_by
        FOREIGN KEY (verified_by) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT chk_manual_payments_amount
        CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    manual_payment_id BIGINT UNSIGNED NULL,
    subscription_plan_id BIGINT UNSIGNED NOT NULL,
    status ENUM('belum_aktif', 'aktif', 'berakhir') NOT NULL DEFAULT 'belum_aktif',
    started_at TIMESTAMP NOT NULL,
    ended_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subscriptions_manual_payment_id (manual_payment_id),
    KEY idx_subscriptions_user_id (user_id),
    KEY idx_subscriptions_subscription_plan_id (subscription_plan_id),
    KEY idx_subscriptions_status (status),
    KEY idx_subscriptions_ended_at (ended_at),
    CONSTRAINT fk_subscriptions_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_subscriptions_manual_payment
        FOREIGN KEY (manual_payment_id) REFERENCES manual_payments (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_subscriptions_subscription_plan
        FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plans (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_subscriptions_period
        CHECK (ended_at > started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE guest_pages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    identifier VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_pages_user_id (user_id),
    UNIQUE KEY uq_guest_pages_identifier (identifier),
    CONSTRAINT fk_guest_pages_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (
    username,
    password,
    role,
    whatsapp_number,
    telegram_chat_id,
    account_status
) VALUES
    (
        'admin',
        '$2y$10$XbTBnTw/FwU2a6n19mReV.KnDksvgRD2uRwjbyqaMem5fkE8YycQu',
        'admin',
        '082217549755',
        NULL,
        'aktif'
    ),
    (
        'wakyo04',
        '$2y$10$sX5zoFr1Yg4esc7oWiOsOeHGPa8JL/6W0MYva.rl53xErzDqG0fW2',
        'user',
        '081385735364',
        '5862120046',
        'aktif'
    );

INSERT INTO subscription_plans (
    name,
    duration_type,
    duration_days,
    price,
    description,
    is_active
) VALUES
    (
        'Paket 1 Minggu',
        'weekly_1',
        7,
        100000.00,
        'Paket langganan 7 hari. Website online tanpa gangguan selama 7 hari',
        1
    ),
    (
        'Paket 2 Minggu',
        'weekly_2',
        14,
        200000.00,
        'Paket langganan 14 hari. Website online tanpa gangguan selama 14 hari',
        1
    ),
    (
        'Paket 1 bulan',
        'monthly_1',
        30,
        400000.00,
        'Paket langganan 30 hari. Website online tanpa gangguan selama 30 hari',
        1
    );

INSERT INTO bank_accounts (
    bank_name,
    account_number,
    account_holder_name,
    is_active
) VALUES
    ('BNI', '1340480774', 'DAMSIK', 1),
    ('DANA', '082217549755', 'DAMSIK', 1);

INSERT INTO guest_pages (
    user_id,
    identifier
)
SELECT
    users.id,
    'wakyo04'
FROM users
WHERE users.username = 'wakyo04';

INSERT INTO manual_payments (
    payment_code,
    user_id,
    subscription_plan_id,
    bank_account_id,
    amount,
    status,
    proof_file_path,
    admin_note,
    submitted_at,
    verified_by,
    verified_at
)
SELECT
    'PAY-20260520-DUMMY01',
    user_account.id,
    plan.id,
    bank.id,
    plan.price,
    'disetujui',
    'backend/storage/uploads/payment-proofs/2/proof-20260520144637-e00906f07e67.jpg',
    'Data dummy disetujui.',
    '2026-05-20 14:46:37',
    admin_account.id,
    '2026-05-20 14:46:37'
FROM users AS user_account
INNER JOIN subscription_plans AS plan ON plan.duration_type = 'weekly_2'
INNER JOIN bank_accounts AS bank ON bank.bank_name = 'BNI' AND bank.account_number = '1340480774'
LEFT JOIN users AS admin_account ON admin_account.username = 'admin'
WHERE user_account.username = 'wakyo04';

INSERT INTO subscriptions (
    user_id,
    manual_payment_id,
    subscription_plan_id,
    status,
    started_at,
    ended_at
)
SELECT
    payment.user_id,
    payment.id,
    payment.subscription_plan_id,
    'aktif',
    '2026-05-20 14:46:37',
    DATE_ADD('2026-05-20 14:46:37', INTERVAL plan.duration_days DAY)
FROM manual_payments AS payment
INNER JOIN subscription_plans AS plan ON plan.id = payment.subscription_plan_id
WHERE payment.payment_code = 'PAY-20260520-DUMMY01';
