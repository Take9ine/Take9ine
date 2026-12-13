<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once dirname(__DIR__) . '/backend/referral_service.php';

$pdo = appDatabase();

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS referral_codes (
        referral_code_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        code VARCHAR(50) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (referral_code_id),
        UNIQUE KEY uq_referral_codes_user (user_id),
        UNIQUE KEY uq_referral_codes_code (code),
        CONSTRAINT fk_referral_codes_user
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB'
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS referrals (
        referral_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        referrer_user_id BIGINT UNSIGNED NOT NULL,
        referred_user_id BIGINT UNSIGNED NOT NULL,
        referral_code VARCHAR(50) NOT NULL,
        status ENUM(\'registered\', \'booked\') NOT NULL DEFAULT \'registered\',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        booked_at TIMESTAMP NULL,
        PRIMARY KEY (referral_id),
        UNIQUE KEY uq_referrals_referred_user (referred_user_id),
        KEY idx_referrals_referrer (referrer_user_id),
        CONSTRAINT fk_referrals_referrer
            FOREIGN KEY (referrer_user_id) REFERENCES users (id) ON DELETE CASCADE,
        CONSTRAINT fk_referrals_referred
            FOREIGN KEY (referred_user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB'
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS referral_rewards (
        reward_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        referral_id BIGINT UNSIGNED NULL,
        discount_code_id BIGINT UNSIGNED NOT NULL,
        reward_type ENUM(\'registration\', \'booking\') NOT NULL,
        status ENUM(\'available\', \'claimed\') NOT NULL DEFAULT \'available\',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (reward_id),
        UNIQUE KEY uq_referral_rewards_discount_code (discount_code_id),
        KEY idx_referral_rewards_user (user_id, reward_type),
        CONSTRAINT fk_referral_rewards_user
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
        CONSTRAINT fk_referral_rewards_referral
            FOREIGN KEY (referral_id) REFERENCES referrals (referral_id) ON DELETE SET NULL,
        CONSTRAINT fk_referral_rewards_discount_code
            FOREIGN KEY (discount_code_id) REFERENCES discount_codes (discount_code_id) ON DELETE CASCADE
    ) ENGINE=InnoDB'
);

$pdo->beginTransaction();
$userIds = $pdo->query('SELECT id FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
foreach ($userIds as $userId) {
    ensureReferralCode($pdo, (int) $userId);
}
$pdo->commit();

echo 'Referral tables created and referral codes assigned to all users.' . PHP_EOL;
