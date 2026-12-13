<?php

declare(strict_types=1);

const REFERRAL_REGISTRATION_DISCOUNT = 10;
const REFERRAL_BOOKING_DISCOUNT = 10;
const REFERRAL_REWARD_DAYS = 30;

function generateReferralCode(): string
{
    return 'TAKE9INE-' . strtoupper(bin2hex(random_bytes(4)));
}

function generateRewardCode(): string
{
    return 'REF-' . strtoupper(bin2hex(random_bytes(5)));
}

function ensureReferralCode(PDO $pdo, int $userId): string
{
    $stmt = $pdo->prepare(
        'SELECT code FROM referral_codes WHERE user_id = ? LIMIT 1 FOR UPDATE'
    );
    $stmt->execute([$userId]);
    $existingCode = $stmt->fetchColumn();

    if (is_string($existingCode) && $existingCode !== '') {
        return $existingCode;
    }

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = generateReferralCode();
        try {
            $pdo->prepare(
                'INSERT INTO referral_codes (user_id, code) VALUES (?, ?)'
            )->execute([$userId, $code]);
            return $code;
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }
        }
    }

    throw new RuntimeException('A referral code could not be generated.');
}

function findReferrerByCode(PDO $pdo, string $code): ?int
{
    $normalizedCode = strtoupper(trim($code));
    if ($normalizedCode === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT user_id FROM referral_codes WHERE code = ? LIMIT 1'
    );
    $stmt->execute([$normalizedCode]);
    $userId = $stmt->fetchColumn();

    return $userId === false ? null : (int) $userId;
}

function createReferralReward(
    PDO $pdo,
    int $ownerUserId,
    ?int $referralId,
    string $rewardType,
    int $discountPercentage
): void {
    $rewardCode = generateRewardCode();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO discount_codes (
                    code, discount_type, discount_value,
                    starts_at, expires_at, usage_limit,
                    minimum_booking_total, is_active
                 ) VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY), 1, 0, 1)'
            );
            $stmt->execute([
                $rewardCode,
                'percentage',
                $discountPercentage,
                REFERRAL_REWARD_DAYS,
            ]);
            $discountCodeId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO referral_rewards (
                    user_id, referral_id, discount_code_id,
                    reward_type, status
                 ) VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $ownerUserId,
                $referralId,
                $discountCodeId,
                $rewardType,
                'available',
            ]);
            return;
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }
            $rewardCode = generateRewardCode();
        }
    }

    throw new RuntimeException('A referral reward code could not be generated.');
}

function createRegistrationReferralRewards(
    PDO $pdo,
    int $referrerUserId,
    int $referredUserId,
    string $referralCode
): void {
    $pdo->prepare(
        'INSERT INTO referrals (
            referrer_user_id, referred_user_id, referral_code, status
         ) VALUES (?, ?, ?, ?)'
    )->execute([
        $referrerUserId,
        $referredUserId,
        strtoupper(trim($referralCode)),
        'registered',
    ]);

    $referralId = (int) $pdo->lastInsertId();

    createReferralReward(
        $pdo,
        $referredUserId,
        $referralId,
        'registration',
        REFERRAL_REGISTRATION_DISCOUNT
    );

    createReferralReward(
        $pdo,
        $referrerUserId,
        $referralId,
        'registration',
        REFERRAL_REGISTRATION_DISCOUNT
    );
}

function createBookingReferralRewards(PDO $pdo, int $referredUserId): void
{
    $stmt = $pdo->prepare(
        'SELECT referral_id, referrer_user_id, status
         FROM referrals
         WHERE referred_user_id = ?
         LIMIT 1 FOR UPDATE'
    );
    $stmt->execute([$referredUserId]);
    $referral = $stmt->fetch();

    if (!$referral || $referral['status'] !== 'registered') {
        return;
    }

    $referralId = (int) $referral['referral_id'];
    $referrerUserId = (int) $referral['referrer_user_id'];

    $pdo->prepare(
        'UPDATE referrals
         SET status = ?, booked_at = CURRENT_TIMESTAMP
         WHERE referral_id = ?'
    )->execute(['booked', $referralId]);

    createReferralReward(
        $pdo,
        $referredUserId,
        $referralId,
        'booking',
        REFERRAL_BOOKING_DISCOUNT
    );

    createReferralReward(
        $pdo,
        $referrerUserId,
        $referralId,
        'booking',
        REFERRAL_BOOKING_DISCOUNT
    );
}
