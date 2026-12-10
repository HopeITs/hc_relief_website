<?php

use Illuminate\Contracts\Console\Kernel;

/* Boots the application in APP_DIR (default: this repository) so the ops scripts use its real configuration. */

$base = rtrim(getenv('APP_DIR') ?: dirname(__DIR__, 2), '/\\');
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

return $app;
