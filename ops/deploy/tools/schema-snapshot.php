<?php
// Read-only SHOW CREATE TABLE snapshot of the whole database, AUTO_INCREMENT removed.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e): void { fwrite(STDERR, $e::class."\n"); exit(1); });
use Illuminate\Support\Facades\DB;
$tables = [];
foreach (DB::select('SHOW TABLES') as $row) {
    $table = array_values((array) $row)[0];
    if (! preg_match('/^[a-zA-Z0-9_]+$/D', $table)) throw new RuntimeException('Identifier');
    $create = array_values((array) DB::select("SHOW CREATE TABLE `$table`")[0])[1];
    $tables[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
}
ksort($tables);
echo json_encode($tables, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
