<?php

/*
 * The reverse national number check: who carries a number in Micro Projects. Read through the `micro` database connection
 * (a SELECT-only user is enough); the page says "not enabled" until a database name is given.
 */
return [
    'database' => env('MICRO_DB_DATABASE'),
];
