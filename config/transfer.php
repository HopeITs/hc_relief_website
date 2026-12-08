<?php

return [
    // Separate credentials can be restricted to SELECT by the database administrator.
    // The connection additionally enforces a READ ONLY consistent transaction.
    'source' => [
        'driver' => 'mysql',
        'host' => env('F2F_SOURCE_HOST', '127.0.0.1'),
        'port' => env('F2F_SOURCE_PORT', '3306'),
        'username' => env('F2F_SOURCE_USERNAME', 'root'),
        'password' => env('F2F_SOURCE_PASSWORD', ''),
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_bin',
        'prefix' => '',
        'strict' => false, // Read zero dates verbatim; Transforms records them.
        'options' => [PDO::ATTR_TIMEOUT => 5],
    ],
];
