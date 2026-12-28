<?php

/**
 * Lets a second checkout run its tests on a database of its own: F2F_TEST_DATABASE in its .env replaces the name in phpunit.xml.
 * Without it nothing changes. The tests empty their database, so any name that is not a test database is refused.
 */
require __DIR__.'/../vendor/autoload.php';

(static function (): void {
    $file = __DIR__.'/../.env';
    $own = is_file($file) ? (Dotenv\Dotenv::parse((string) file_get_contents($file))['F2F_TEST_DATABASE'] ?? '') : '';
    $given = (string) getenv('DB_DATABASE');
    // A name given for this run only (DB_DATABASE=… php artisan test) still wins over both files.
    $name = $own !== '' && in_array($given, ['', 'f2f_web_test'], true) ? $own : $given;
    if (preg_match('/_test(_?[a-z0-9]+)*\z/', $name) !== 1) {
        fwrite(STDERR, "Refusing to run: \"{$name}\" is not a test database.\n");
        exit(1);
    }
    putenv('DB_DATABASE='.$name);
    $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $name;
})();
