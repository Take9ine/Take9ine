<?php

declare(strict_types=1);

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/backend/promotion_service.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respondPromotion(int $statusCode, array $response): void
{
    http_response_code($statusCode);
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondPromotion(405, [
        'status' => 'error',
        'message' => 'Method not allowed.',
    ]);
}

if (
    empty($_SESSION['csrf_token']) ||
    !isset($_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    respondPromotion(403, [
        'status' => 'error',
        'message' => 'Your session expired. Refresh the booking page and try again.',
    ]);
}

$code = $_POST['code'] ?? '';
$roomType = $_POST['room_type'] ?? '';
$bookingTotalValue = $_POST['booking_total'] ?? null;

if (
    !is_string($code) ||
    !is_string($roomType) ||
    !in_array($roomType, ['single', 'double', 'executive', 'extra'], true)
) {
    respondPromotion(422, [
        'status' => 'error',
        'message' => 'Select a valid room type and enter a discount code.',
    ]);
}

$bookingTotal = filter_var(
    $bookingTotalValue,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);

if ($bookingTotal === false) {
    respondPromotion(422, [
        'status' => 'error',
        'message' => 'The booking total is invalid.',
    ]);
}

try {
    $promotion = getValidPromotion(
        appDatabase(),
        $code,
        $roomType,
        (int) $bookingTotal
    );
    $discountAmount = calculatePromotionDiscount(
        $promotion,
        (int) $bookingTotal
    );

    respondPromotion(200, [
        'status' => 'success',
        'code' => $promotion['code'],
        'discount_type' => $promotion['discount_type'],
        'discount_value' => $promotion['discount_value'],
        'discount_amount' => $discountAmount,
    ]);
} catch (InvalidArgumentException $exception) {
    respondPromotion(422, [
        'status' => 'error',
        'message' => $exception->getMessage(),
    ]);
} catch (PDOException $exception) {
    error_log('Promotion validation query failed: ' . $exception->getMessage());
    respondPromotion(503, [
        'status' => 'error',
        'message' => 'The discount code could not be checked right now.',
    ]);
} catch (RuntimeException $exception) {
    error_log('Promotion configuration failed: ' . $exception->getMessage());
    respondPromotion(503, [
        'status' => 'error',
        'message' => 'The discount code could not be checked right now.',
    ]);
}
