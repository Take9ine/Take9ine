<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

$schemaPath = __DIR__ . '/schema.sql';
$schema = file_get_contents($schemaPath);

if ($schema === false) {
    throw new RuntimeException('Could not read database/schema.sql.');
}

$schema = preg_replace(
    '/^\s*CREATE DATABASE IF NOT EXISTS `T@ke9ine`\s*'
    . 'CHARACTER SET utf8mb4\s*COLLATE utf8mb4_unicode_ci;\s*/i',
    '',
    $schema,
    1
);

if ($schema === null) {
    throw new RuntimeException('Could not prepare database/schema.sql.');
}

$schema = preg_replace(
    '/^\s*USE `T@ke9ine`;\s*/i',
    '',
    $schema,
    1
);

if ($schema === null) {
    throw new RuntimeException('Could not prepare database/schema.sql.');
}

$connection = null;
$lastConnectionError = null;

for ($attempt = 1; $attempt <= 30; $attempt++) {
    try {
        $connection = appDatabase(true);
        $connection->query('SELECT 1');
        break;
    } catch (PDOException $error) {
        $lastConnectionError = $error;

        if ($attempt === 30) {
            break;
        }

        sleep(2);
    }
}

if ($connection === null) {
    throw new RuntimeException(
        'Could not connect to the database after 30 attempts.',
        0,
        $lastConnectionError
    );
}

$connection->exec($schema);

echo "Database schema applied successfully.\n";
