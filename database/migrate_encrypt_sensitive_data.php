<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

function indexExists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM information_schema.statistics
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND index_name = ?
         LIMIT 1'
    );
    $stmt->execute([$table, $index]);

    return $stmt->fetchColumn() !== false;
}

function dropIndexIfExists(PDO $pdo, string $table, string $index): void
{
    if (!indexExists($pdo, $table, $index)) {
        return;
    }

    $pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
}

function plaintextSensitiveValue(string $value): string
{
    return isEncryptedSensitiveValue($value)
        ? decryptSensitiveValue($value)
        : $value;
}

function encryptedSensitiveValue(string $value): string
{
    return isEncryptedSensitiveValue($value)
        ? $value
        : encryptSensitiveValue($value);
}

try {
    $pdo = appDatabase();
    appEncryptionKey();

    $pdo->exec(
        'ALTER TABLE users
         ADD COLUMN IF NOT EXISTS email_hash CHAR(64) NULL AFTER email'
    );
    $pdo->exec(
        'ALTER TABLE admins
         ADD COLUMN IF NOT EXISTS email_hash CHAR(64) NULL AFTER email'
    );

    dropIndexIfExists($pdo, 'users', 'uq_users_email');
    dropIndexIfExists($pdo, 'admins', 'uq_admins_email');

    $pdo->exec(
        'ALTER TABLE users
         MODIFY full_name TEXT NOT NULL,
         MODIFY email TEXT NOT NULL,
         MODIFY phone TEXT NOT NULL'
    );
    $pdo->exec(
        'ALTER TABLE admins
         MODIFY email TEXT NOT NULL'
    );
    $pdo->exec(
        'ALTER TABLE bookings
         MODIFY full_name TEXT NOT NULL,
         MODIFY email TEXT NOT NULL,
         MODIFY phone TEXT NOT NULL,
         MODIFY special_requests TEXT NULL'
    );

    $pdo->beginTransaction();

    $users = $pdo->query(
        'SELECT id, full_name, email, phone FROM users'
    )->fetchAll();
    $userUpdate = $pdo->prepare(
        'UPDATE users
         SET full_name = ?, email = ?, email_hash = ?, phone = ?
         WHERE id = ?'
    );

    foreach ($users as $user) {
        $email = plaintextSensitiveValue((string) $user['email']);
        $userUpdate->execute([
            encryptedSensitiveValue((string) $user['full_name']),
            encryptSensitiveValue($email),
            emailLookupHash($email),
            encryptedSensitiveValue((string) $user['phone']),
            (int) $user['id'],
        ]);
    }

    $admins = $pdo->query('SELECT id, email FROM admins')->fetchAll();
    $adminUpdate = $pdo->prepare(
        'UPDATE admins SET email = ?, email_hash = ? WHERE id = ?'
    );

    foreach ($admins as $admin) {
        $email = plaintextSensitiveValue((string) $admin['email']);
        $adminUpdate->execute([
            encryptSensitiveValue($email),
            emailLookupHash($email),
            (int) $admin['id'],
        ]);
    }

    $bookings = $pdo->query(
        'SELECT id, full_name, email, phone, special_requests FROM bookings'
    )->fetchAll();
    $bookingUpdate = $pdo->prepare(
        'UPDATE bookings
         SET full_name = ?, email = ?, phone = ?, special_requests = ?
         WHERE id = ?'
    );

    foreach ($bookings as $booking) {
        $specialRequests = $booking['special_requests'];
        $bookingUpdate->execute([
            encryptedSensitiveValue((string) $booking['full_name']),
            encryptSensitiveValue(
                plaintextSensitiveValue((string) $booking['email'])
            ),
            encryptedSensitiveValue((string) $booking['phone']),
            $specialRequests === null
                ? null
                : encryptedSensitiveValue((string) $specialRequests),
            (int) $booking['id'],
        ]);
    }

    $pdo->commit();

    $pdo->exec('ALTER TABLE users MODIFY email_hash CHAR(64) NOT NULL');
    $pdo->exec('ALTER TABLE admins MODIFY email_hash CHAR(64) NOT NULL');

    if (!indexExists($pdo, 'users', 'uq_users_email_hash')) {
        $pdo->exec(
            'ALTER TABLE users
             ADD UNIQUE INDEX uq_users_email_hash (email_hash)'
        );
    }

    if (!indexExists($pdo, 'admins', 'uq_admins_email_hash')) {
        $pdo->exec(
            'ALTER TABLE admins
             ADD UNIQUE INDEX uq_admins_email_hash (email_hash)'
        );
    }

    fwrite(STDOUT, "Sensitive data encrypted successfully.\n");
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Sensitive data migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Sensitive data migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
