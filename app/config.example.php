<?php
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'your_database',
        'user' => 'your_db_user',
        'pass' => 'your_db_password',
        'charset' => 'utf8mb4',
    ],

    // Generate a long random value and keep it private.
    // Example: php -r "echo bin2hex(random_bytes(32));"
    'app_key' => 'CHANGE_ME_TO_A_64_CHARACTER_RANDOM_HEX_STRING',

    'base_path' => '/tools/topic-generator', // for https://mlsforums.com/tools/topic-generator
];
