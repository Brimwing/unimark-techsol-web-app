<?php
declare(strict_types=1);

/*
 * Copy this file to config.php on the PHP host.
 * Keep config.php private. Never commit production credentials.
 */
return [
    'db' => [
        // MySQL / MariaDB. Create the database and run ../schema.sql first.
        'dsn' => 'mysql:host=localhost;dbname=unimark_leadfinder;charset=utf8mb4',
        'username' => 'YOUR_DATABASE_USER',
        'password' => 'YOUR_DATABASE_PASSWORD',
    ],

    // Generate each as a separate random 32-byte key:
    // php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    'app_secret' => 'REPLACE_WITH_64_HEX_CHARACTERS',
    'encryption_key' => 'REPLACE_WITH_A_DIFFERENT_64_HEX_CHARACTER_KEY',

    // Keep this set to the public path where the folder is installed.
    // Example: /lead-finder
    'base_path' => '/lead-finder',

    // Requests are automatically deleted after this many days.
    'request_retention_days' => 90,

    // Maximum records returned to a visitor per request.
    'public_result_limit' => 10,

    // Maximum successful requests from one IP hash in 24 hours.
    'daily_request_limit' => 3,
];
