<?php
// Read-only count of chunked upload sessions; an active session blocks maintenance.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e): never { fwrite(STDERR, $e::class.PHP_EOL); exit(1); });
$active = 0; $accepted = 0; $stale = 0;
foreach (['app/peachy-upload-state/chunked/', 'mixpost-media/temp/chunked/'] as $parent) {
    foreach (glob(storage_path($parent).'*/session.json') as $path) {
        $session = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! empty($session['accepted_media_id'])) { $accepted++; continue; }
        if (filemtime($path) >= time() - 900) { $active++; } else { $stale++; }
    }
}
echo json_encode(['activeUploadSessions' => $active, 'acceptedSessionsPreserved' => $accepted,
    'staleSessionsPreserved' => $stale, 'observedUtc' => now()->toIso8601String()], JSON_THROW_ON_ERROR).PHP_EOL;
