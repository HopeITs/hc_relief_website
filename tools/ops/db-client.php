<?php

/*
 * Writes a MySQL client option file from the application's database settings, so the password is never on a command line,
 * and prints the database name. Usage: php db-client.php <option-file>
 */

require __DIR__.'/bootstrap.php';

$db = config('database.connections.'.config('database.default'));
$quote = fn ($value) => '"'.addcslashes((string) $value, '"\\').'"';
$lines = ['[client]', 'user='.$quote($db['username']), 'password='.$quote($db['password']), 'default-character-set=utf8mb4'];
if (($db['unix_socket'] ?? '') !== '') {
    $lines[] = 'socket='.$quote($db['unix_socket']);
} else {
    array_push($lines, 'host='.$quote($db['host']), 'port='.(int) $db['port'], 'protocol=tcp');
}
if (file_put_contents($argv[1], implode("\n", $lines)."\n") === false) {
    exit(1);
}
echo $db['database'];
