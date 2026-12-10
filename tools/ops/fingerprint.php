<?php

/*
 * A comparable summary of the data: row count and checksum of every table, SHA-256 of every private file, and how many
 * file paths stored in the database have no file. Prints no personal data except file paths.
 * Usage: php fingerprint.php [database] [storage/app directory]   (default: the application's own)
 * Sessions and cache tables are left out: they change by themselves. Checksums compare only within one server version.
 */

require __DIR__.'/bootstrap.php';

use Illuminate\Support\Facades\DB;

$connection = config('database.default');
if (($argv[1] ?? '') !== '') {
    config(["database.connections.$connection.database" => $argv[1]]);
    DB::purge($connection);
}
$files = rtrim(($argv[2] ?? '') !== '' ? $argv[2] : storage_path('app'), '/\\');

$tables = array_map(fn ($row) => $row->name, DB::select(
    "select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' order by table_name"
));
foreach (array_diff($tables, ['sessions', 'cache', 'cache_locks']) as $table) {
    $checksum = DB::selectOne("checksum table `$table`")->Checksum;
    echo "table $table ", DB::table($table)->count(), " $checksum\n";
}

$found = [];
if (is_dir($files)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($files, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($files) + 1));
        if ($file->isFile() && basename($path) !== '.gitignore' && ! str_starts_with($path, 'private/livewire-tmp/')) {
            $found[$path] = hash_file('sha256', $file->getPathname());
        }
    }
}
ksort($found);
foreach ($found as $path => $hash) {
    echo "file $hash $path\n";
}

foreach (['attachments.file_path', 'partners.logo_path', 'programs.logo_path', 'payout_list_items.signature_path'] as $reference) {
    [$table, $column] = explode('.', $reference);
    if (in_array($table, $tables, true)) {
        $paths = DB::table($table)->whereNotNull($column)->where($column, '!=', '')->pluck($column);
        echo "refs $reference ", $paths->count(), ' missing ', $paths->filter(fn ($path) => ! isset($found['private/'.$path]))->count(), "\n";
    }
}
