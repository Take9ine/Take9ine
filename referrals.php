<?php

declare(strict_types=1);

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/backend/referral_service.php';

function escapeReferralHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$referralCode = '';
$rewards = [];
$successfulReferrals = 0;
$bookedReferrals = 0;
$errorMessage = '';

try {
    $pdo = appDatabase();
    $userId = (int) $_SESSION['user_id'];

    $pdo->beginTransaction();
    $referralCode = ensureReferralCode($pdo, $userId);
    $pdo->commit();

    $rewardStmt = $pdo->prepare(
        'SELECT rr.reward_type, rr.status, dc.code,
                dc.discount_value, dc.expires_at
         FROM referral_rewards rr
         JOIN discount_codes dc ON dc.discount_code_id = rr.discount_code_id
         WHERE rr.user_id = ?
         ORDER BY rr.created_at DESC'
    );
    $rewardStmt->execute([$userId]);
    $rewards = $rewardStmt->fetchAll();

    $successfulReferrals = (int) $pdo->query(
        'SELECT COUNT(*) FROM referrals WHERE referrer_user_id = ' . $userId
    )->fetchColumn();
    $bookedReferrals = (int) $pdo->query(
        "SELECT COUNT(*) FROM referrals
         WHERE referrer_user_id = {$userId} AND status = 'booked'"
    )->fetchColumn();
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Referral dashboard database error: ' . $exception->getMessage());
    $errorMessage = 'Referral rewards are temporarily unavailable.';
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Referral dashboard configuration error: ' . $exception->getMessage());
    $errorMessage = 'Referral rewards are temporarily unavailable.';
}

$isHttps = (
    isset($_SERVER['HTTPS']) &&
    $_SERVER['HTTPS'] !== '' &&
    strtolower((string) $_SERVER['HTTPS']) !== 'off'
);
$scheme = $isHttps ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDirectory = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
$basePath = $scriptDirectory === '/' ? '' : rtrim($scriptDirectory, '/');
$referralLink = $scheme . '://' . $host . $basePath . '/Login.html?ref=' . rawurlencode($referralCode);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Referral Rewards | T@ke9ine</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/referrals.css">
    <script src="js/global.js" defer></script>
    <script src="js/referrals.js" defer></script>
</head>
<body>
<header class="site-header">
    <div class="container navbar">
        <a href="index.php" class="brand" aria-label="T@ke9ine homepage">
            <span class="brand-text"><strong>T@ke9ine</strong><small>HOTEL &amp; SUITES</small></span>
        </a>
        <nav class="primary-navigation" aria-label="Main navigation">
            <a href="index.php" class="nav-link">Home</a>
            <a href="booking.php" class="nav-link">Book a Room</a>
            <a href="referrals.php" class="nav-link active" aria-current="page">Referrals</a>
            <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Switch to dark mode" aria-pressed="false">
                <span class="theme-icon" aria-hidden="true">☾</span>
            </button>
        </nav>
    </div>
</header>

<main class="container referrals-page">
    <section class="referrals-heading">
        <p class="section-eyebrow">Share a stay, earn a reward</p>
        <h1>Your referral rewards</h1>
        <p>Invite a friend to create a T@ke9ine account. They receive a 10% registration reward, and both of you receive a 10% booking reward after their first booking.</p>
    </section>

    <?php if ($errorMessage !== ''): ?>
        <p class="referral-error" role="alert"><?= escapeReferralHtml($errorMessage) ?></p>
    <?php else: ?>
        <section class="referral-share-panel">
            <div>
                <p class="referral-label">YOUR REFERRAL CODE</p>
                <div class="referral-code-row">
                    <code id="referral-code"><?= escapeReferralHtml($referralCode) ?></code>
                    <button type="button" class="copy-button" data-copy-target="referral-code">Copy code</button>
                </div>
            </div>
            <div>
                <p class="referral-label">YOUR REFERRAL LINK</p>
                <div class="referral-link-row">
                    <input id="referral-link" type="text" value="<?= escapeReferralHtml($referralLink) ?>" readonly aria-label="Your referral link">
                    <button type="button" class="copy-button" data-copy-target="referral-link">Copy link</button>
                </div>
            </div>
            <p class="copy-status" id="copy-status" aria-live="polite"></p>
        </section>

        <section class="referral-stats" aria-label="Referral activity">
            <article><strong><?= $successfulReferrals ?></strong><span>Successful referrals</span></article>
            <article><strong><?= $bookedReferrals ?></strong><span>Friends who booked</span></article>
            <article><strong><?= count($rewards) ?></strong><span>Rewards issued</span></article>
        </section>

        <section class="referral-rewards">
            <h2>Your discount codes</h2>
            <?php if ($rewards === []): ?>
                <p class="empty-rewards">No rewards yet. Share your referral link to earn your first discount code.</p>
            <?php else: ?>
                <div class="reward-grid">
                    <?php foreach ($rewards as $reward): ?>
                        <article class="reward-card">
                            <div>
                                <span class="reward-type"><?= escapeReferralHtml($reward['reward_type'] === 'booking' ? 'Booking reward' : 'Registration reward') ?></span>
                                <strong><?= (int) round((float) $reward['discount_value']) ?>% off</strong>
                            </div>
                            <code><?= escapeReferralHtml((string) $reward['code']) ?></code>
                            <p>Expires <?= escapeReferralHtml((string) $reward['expires_at']) ?>. Enter this code when booking.</p>
                            <span class="reward-status <?= escapeReferralHtml((string) $reward['status']) ?>">
                                <?= escapeReferralHtml(ucfirst((string) $reward['status'])) ?>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
