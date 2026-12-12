<?php

declare(strict_types=1);

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/backend/room_availability_service.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respondRoomAvailability(int $statusCode, array $response): void
{
    http_response_code($statusCode);
    echo json_encode($response);
    exit;
}

function parseAvailabilityDate(string $value): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value,
        new DateTimeZone('Africa/Nairobi')
    );
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        $date === false ||
        (
            $dateErrors !== false &&
            ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)
        ) ||
        $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $date;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respondRoomAvailability(405, [
        'status' => 'error',
        'message' => 'Method not allowed.',
    ]);
}

$roomType = $_GET['room_type'] ?? null;
$guestsValue = $_GET['guests'] ?? null;
$checkInValue = $_GET['check_in'] ?? null;
$checkOutValue = $_GET['check_out'] ?? null;

if (
    !is_string($roomType) ||
    !in_array($roomType, ['single', 'double', 'executive', 'extra'], true) ||
    !is_string($guestsValue) ||
    !is_string($checkInValue) ||
    !is_string($checkOutValue)
) {
    respondRoomAvailability(400, [
        'status' => 'error',
        'message' => 'Select a valid room, guest count, and date range.',
    ]);
}

$guests = filter_var(
    $guestsValue,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 4]]
);
$checkIn = parseAvailabilityDate($checkInValue);
$checkOut = parseAvailabilityDate($checkOutValue);
$today = new DateTimeImmutable('today', new DateTimeZone('Africa/Nairobi'));

if (
    $guests === false ||
    $checkIn === null ||
    $checkOut === null ||
    $checkIn < $today ||
    $checkOut <= $checkIn
) {
    respondRoomAvailability(422, [
        'status' => 'error',
        'message' => 'Choose a valid future check-in date and a later check-out date.',
    ]);
}

$roomNames = [
    'single' => 'Single Room',
    'double' => 'Double Room',
    'executive' => 'Executive Room',
    'extra' => 'Extra Bed',
];
$dateRange = $checkIn->format('F j, Y') . ' to ' . $checkOut->format('F j, Y');

try {
    $availability = getRoomAvailability(
        appDatabase(),
        $roomType,
        $guests,
        $checkIn->format('Y-m-d'),
        $checkOut->format('Y-m-d')
    );
} catch (PDOException $exception) {
    error_log('Live room availability query failed: ' . $exception->getMessage());
    respondRoomAvailability(503, [
        'status' => 'error',
        'message' => 'Live availability could not be checked right now.',
    ]);
} catch (RuntimeException $exception) {
    error_log('Live room availability configuration failed: ' . $exception->getMessage());
    respondRoomAvailability(503, [
        'status' => 'error',
        'message' => 'Live availability could not be checked right now.',
    ]);
}

$availableCount = count($availability['available_room_ids']);

if ($availability['total'] === 0) {
    respondRoomAvailability(200, [
        'status' => 'unavailable',
        'message' => 'No ' . $roomNames[$roomType] . ' can accommodate ' .
            $guests . ' guest(s). Choose another room type or guest count.',
    ]);
}

if ($availableCount > 0) {
    respondRoomAvailability(200, [
        'status' => 'available',
        'message' => 'Available for ' . $dateRange . ': ' . $availableCount .
            ' suitable room(s) are currently free. Availability is checked again when you submit.',
    ]);
}

if ($availability['maintenance'] === $availability['total']) {
    respondRoomAvailability(200, [
        'status' => 'maintenance',
        'message' => 'Under maintenance: all suitable ' . $roomNames[$roomType] .
            ' rooms are currently unavailable.',
    ]);
}

$unavailableParts = [];
if ($availability['booked'] > 0) {
    $unavailableParts[] = $availability['booked'] . ' booked';
}
if ($availability['blocked'] > 0) {
    $unavailableParts[] = $availability['blocked'] . ' blocked for maintenance or other dates';
}
if ($availability['maintenance'] > 0) {
    $unavailableParts[] = $availability['maintenance'] . ' under maintenance';
}

respondRoomAvailability(200, [
    'status' => 'booked',
    'message' => 'Not available for ' . $dateRange . ': ' .
        implode(' and ', $unavailableParts) .
        '. Choose different dates or another room type.',
]);
