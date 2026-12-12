<?php

declare(strict_types=1);

/**
 * Load and validate a discount code for a booking.
 *
 * @return array{
 *   discount_code_id:int,
 *   code:string,
 *   discount_type:string,
 *   discount_value:float,
 *   usage_limit:?int,
 *   times_used:int
 * }
 */
function getValidPromotion(
    PDO $pdo,
    string $code,
    string $roomType,
    int $bookingTotal,
    bool $lockRow = false
): array {
    $normalizedCode = strtoupper(trim($code));

    if ($normalizedCode === '') {
        throw new InvalidArgumentException('Enter a discount code.');
    }

    $lockClause = $lockRow ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        'SELECT discount_code_id, code, discount_type, discount_value,
                usage_limit, times_used, minimum_booking_total,
                applicable_room_types
         FROM discount_codes
         WHERE code = ?
           AND is_active = 1
           AND starts_at <= CURDATE()
           AND expires_at >= CURDATE()' . $lockClause
    );
    $stmt->execute([$normalizedCode]);
    $promotion = $stmt->fetch();

    if (!$promotion) {
        throw new InvalidArgumentException(
            'This discount code is invalid or has expired.'
        );
    }

    $usageLimit = $promotion['usage_limit'] === null
        ? null
        : (int) $promotion['usage_limit'];
    $timesUsed = (int) $promotion['times_used'];

    if ($usageLimit !== null && $timesUsed >= $usageLimit) {
        throw new InvalidArgumentException(
            'This discount code has reached its usage limit.'
        );
    }

    if ($bookingTotal < (int) round((float) $promotion['minimum_booking_total'])) {
        throw new InvalidArgumentException(
            'Your booking total does not meet this discount code minimum.'
        );
    }

    $roomTypes = trim((string) ($promotion['applicable_room_types'] ?? ''));
    if ($roomTypes !== '') {
        $allowedTypes = array_filter(
            array_map('trim', explode(',', $roomTypes)),
            static fn(string $type): bool => $type !== ''
        );

        if (!in_array($roomType, $allowedTypes, true)) {
            throw new InvalidArgumentException(
                'This discount code does not apply to the selected room type.'
            );
        }
    }

    return [
        'discount_code_id' => (int) $promotion['discount_code_id'],
        'code' => (string) $promotion['code'],
        'discount_type' => (string) $promotion['discount_type'],
        'discount_value' => (float) $promotion['discount_value'],
        'usage_limit' => $usageLimit,
        'times_used' => $timesUsed,
    ];
}

function calculatePromotionDiscount(array $promotion, int $bookingTotal): int
{
    if ($promotion['discount_type'] === 'percentage') {
        $discount = (int) round(
            $bookingTotal * $promotion['discount_value'] / 100
        );
    } else {
        $discount = (int) round($promotion['discount_value']);
    }

    return max(0, min($bookingTotal, $discount));
}
