<?php

declare(strict_types=1);

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config/bootstrap.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$completedBookings = [];
$approvedReviews = [];
$isVerified = false;
$flashMessage = '';
$flashType = 'success';
$requestedRating = filter_var(
    $_GET['rating'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 5]]
);
if ($requestedRating === false) {
    $requestedRating = null;
}

function escapeReviewHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

try {
    $pdo = appDatabase();
    $userId = (int) $_SESSION['user_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (
            !isset($_POST['csrf_token']) ||
            !is_string($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
        ) {
            throw new InvalidArgumentException(
                'Your review session expired. Refresh the page and try again.'
            );
        }

        $bookingId = filter_var(
            $_POST['booking_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $rating = filter_var(
            $_POST['rating'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 5]]
        );
        $comment = trim((string) ($_POST['comment'] ?? ''));

        if (
            $bookingId === false ||
            $rating === false ||
            $comment === '' ||
            strlen($comment) > 1000
        ) {
            throw new InvalidArgumentException(
                'Select a completed booking, choose a rating, and write your feedback.'
            );
        }

        $pdo->beginTransaction();
        $bookingStmt = $pdo->prepare(
            'SELECT b.room_id, b.status, u.is_verified
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             WHERE b.id = ? AND b.user_id = ?
             FOR UPDATE'
        );
        $bookingStmt->execute([$bookingId, $userId]);
        $booking = $bookingStmt->fetch();

        if (
            !$booking ||
            $booking['status'] !== 'completed' ||
            (int) $booking['is_verified'] !== 1
        ) {
            $pdo->rollBack();
            throw new InvalidArgumentException(
                'Only verified guests can review a completed booking.'
            );
        }

        $existingStmt = $pdo->prepare(
            'SELECT review_id FROM reviews WHERE booking_id = ? FOR UPDATE'
        );
        $existingStmt->execute([$bookingId]);
        if ($existingStmt->fetch()) {
            $pdo->rollBack();
            throw new InvalidArgumentException(
                'A review has already been submitted for this booking.'
            );
        }

        $pdo->prepare(
            'INSERT INTO reviews
             (booking_id, room_id, user_id, rating, comment, status)
             VALUES (?, ?, ?, ?, ?, \'approved\')'
        )->execute([
            $bookingId,
            (int) $booking['room_id'],
            $userId,
            $rating,
            $comment,
        ]);
        $pdo->commit();

        $flashMessage = 'Your review was submitted and published.';
        $flashType = 'success';
    }

    $userStmt = $pdo->prepare(
        'SELECT is_verified FROM users WHERE id = ?'
    );
    $userStmt->execute([$userId]);
    $isVerified = (int) $userStmt->fetchColumn() === 1;

    $completedBookings = $pdo->prepare(
        'SELECT b.id, b.booking_reference, b.check_in, b.check_out,
                r.room_number, r.room_type
         FROM bookings b
         JOIN rooms r ON r.room_id = b.room_id
         WHERE b.user_id = ?
           AND b.status = \'completed\'
           AND NOT EXISTS (
               SELECT 1 FROM reviews rv WHERE rv.booking_id = b.id
           )
         ORDER BY b.check_out DESC, b.id DESC'
    );
    $completedBookings->execute([$userId]);
    $completedBookings = $completedBookings->fetchAll();

    $approvedReviews = $pdo->query(
        'SELECT rv.rating, rv.comment, rv.created_at,
                u.full_name, r.room_number, r.room_type
         FROM reviews rv
         JOIN users u ON u.id = rv.user_id
         JOIN rooms r ON r.room_id = rv.room_id
         WHERE rv.status = \'approved\'
         ORDER BY rv.created_at DESC, rv.review_id DESC
         LIMIT 20'
    )->fetchAll();

    foreach ($approvedReviews as &$review) {
        $review['full_name'] = decryptSensitiveValue(
            (string) $review['full_name']
        );
    }
    unset($review);
} catch (InvalidArgumentException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $flashMessage = $exception->getMessage();
    $flashType = 'error';
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Review page database error: ' . $exception->getMessage());
    $flashMessage = 'Reviews are temporarily unavailable.';
    $flashType = 'error';
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Review page configuration error: ' . $exception->getMessage());
    $flashMessage = 'Reviews are temporarily unavailable.';
    $flashType = 'error';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Reviews | T@ke9ine</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/reviews.css">
    <script src="js/global.js" defer></script>
</head>
<body>
<header class="site-header">
    <div class="container navbar">
        <a href="index.php" class="brand" aria-label="T@ke9ine homepage">
            <span class="brand-text"><strong>T@ke9ine</strong><small>HOTEL & SUITES</small></span>
        </a>
        <nav class="primary-navigation" aria-label="Main navigation">
            <a href="index.php" class="nav-link">Home</a>
            <a href="booking.php" class="nav-link">Book a Room</a>
            <a href="reviews.php" class="nav-link active" aria-current="page">Reviews</a>
            <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Switch to dark mode">
                <span class="theme-icon" aria-hidden="true">☾</span>
            </button>
        </nav>
    </div>
</header>
<main class="container reviews-page">
    <section class="reviews-heading">
        <p class="section-eyebrow">Verified guest feedback</p>
        <h1>Share your stay</h1>
        <p>Verified guests can review a completed booking. Approved reviews are published immediately.</p>
    </section>

    <?php if ($flashMessage !== ''): ?>
        <p class="review-flash <?= $flashType ?>" role="alert"><?= escapeReviewHtml($flashMessage) ?></p>
    <?php endif; ?>

    <section class="review-form-panel">
        <h2>Leave a review</h2>
        <?php if (!$isVerified): ?>
            <p>Your account must be verified before you can submit a review.</p>
        <?php elseif ($completedBookings === []): ?>
            <p>You have no completed booking available for review.</p>
        <?php else: ?>
            <form method="post" class="review-form">
                <input type="hidden" name="csrf_token" value="<?= escapeReviewHtml($_SESSION['csrf_token']) ?>">
                <label>Completed booking
                    <select name="booking_id" required>
                        <?php foreach ($completedBookings as $booking): ?>
                            <option value="<?= (int) $booking['id'] ?>">
                                <?= escapeReviewHtml((string) $booking['booking_reference']) ?> -
                                <?= escapeReviewHtml((string) $booking['room_number']) ?>
                                (<?= escapeReviewHtml((string) $booking['check_in']) ?> to <?= escapeReviewHtml((string) $booking['check_out']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Rating
                    <select name="rating" required>
                        <option value="5" <?= $requestedRating === 5 ? 'selected' : '' ?>>5 - Excellent</option>
                        <option value="4" <?= $requestedRating === 4 ? 'selected' : '' ?>>4 - Very good</option>
                        <option value="3" <?= $requestedRating === 3 ? 'selected' : '' ?>>3 - Good</option>
                        <option value="2" <?= $requestedRating === 2 ? 'selected' : '' ?>>2 - Fair</option>
                        <option value="1" <?= $requestedRating === 1 ? 'selected' : '' ?>>1 - Poor</option>
                    </select>
                </label>
                <label class="wide">Feedback<textarea name="comment" maxlength="1000" rows="5" required></textarea></label>
                <button type="submit" class="btn btn-primary">Submit review</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="approved-reviews">
        <h2>Recent approved reviews</h2>
        <?php if ($approvedReviews === []): ?>
            <p>No approved reviews yet.</p>
        <?php else: ?>
            <div class="review-grid">
                <?php foreach ($approvedReviews as $review): ?>
                    <article class="review-card">
                        <div class="review-rating" aria-label="<?= (int) $review['rating'] ?> out of 5 stars">
                            <?= str_repeat('★', (int) $review['rating']) ?>
                        </div>
                        <p><?= escapeReviewHtml((string) $review['comment']) ?></p>
                        <strong><?= escapeReviewHtml((string) $review['full_name']) ?></strong>
                        <small><?= escapeReviewHtml((string) $review['room_type']) ?> room <?= escapeReviewHtml((string) $review['room_number']) ?></small>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
