<?php

declare(strict_types=1);

/**
 * Summarize rooms that can fit the guest count for a requested date range.
 * The optional row lock is used by the booking transaction before assignment.
 *
 * @return array{total:int,maintenance:int,booked:int,blocked:int,available_room_ids:list<int>}
 */
function getRoomAvailability(
    PDO $pdo,
    string $roomType,
    int $guests,
    string $checkIn,
    string $checkOut,
    bool $lockRows = false
): array {
    $lockClause = $lockRows ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        'SELECT r.room_id, r.status,
                CASE WHEN EXISTS (
                    SELECT 1
                    FROM bookings b
                    WHERE b.room_id = r.room_id
                      AND b.status NOT IN (\'cancelled\', \'completed\')
                      AND b.check_in < ?
                      AND b.check_out > ?
                ) THEN 1 ELSE 0 END AS has_overlap,
                CASE WHEN EXISTS (
                    SELECT 1
                    FROM room_blocks rb
                    WHERE rb.room_id = r.room_id
                      AND rb.start_date < ?
                      AND rb.end_date >= ?
                ) THEN 1 ELSE 0 END AS has_block
         FROM rooms r
         WHERE r.room_type = ?
           AND r.capacity >= ?
         ORDER BY r.room_number' . $lockClause
    );
    $stmt->execute([
        $checkOut,
        $checkIn,
        $checkOut,
        $checkIn,
        $roomType,
        $guests,
    ]);

    $availability = [
        'total' => 0,
        'maintenance' => 0,
        'booked' => 0,
        'blocked' => 0,
        'available_room_ids' => [],
    ];

    foreach ($stmt->fetchAll() as $room) {
        $availability['total']++;

        if ($room['status'] === 'maintenance') {
            $availability['maintenance']++;
        } elseif ((int) $room['has_block'] > 0) {
            $availability['blocked']++;
        } elseif ((int) $room['has_overlap'] > 0) {
            $availability['booked']++;
        } else {
            $availability['available_room_ids'][] = (int) $room['room_id'];
        }
    }

    return $availability;
}
