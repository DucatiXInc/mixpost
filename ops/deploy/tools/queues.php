<?php
// Read-only queue depth, publications due within 15 minutes and forced Horizon workers.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e): void { fwrite(STDERR, $e::class."\n"); exit(1); });
$redis = Illuminate\Support\Facades\Queue::connection('mixpost-redis')->getRedis();
$queues = [];
foreach (['publish-post', 'mixpost-broadcast', 'mixpost-inbox', 'mixpost-analytics', 'mixpost-media', 'mixpost-default'] as $queue) {
    $queues[$queue] = ['waiting' => $redis->llen('queues:'.$queue), 'reserved' => $redis->zcard('queues:'.$queue.':reserved'),
        'delayed' => $redis->zcard('queues:'.$queue.':delayed')];
}
$due = Illuminate\Support\Facades\DB::table('mixpost_post_accounts as a')
    ->join('mixpost_posts as p', 'a.post_id', '=', 'p.id')
    ->where('p.status', 1)->whereNull('p.deleted_at')->where('a.status', 0)
    ->whereRaw('COALESCE(a.scheduled_at,p.scheduled_at) between ? and ?', [now()->subMinutes(5), now()->addMinutes(15)])
    ->count();
$forced = [];
foreach (config('horizon.environments.'.app()->environment(), []) as $name => $options) {
    if ($options['force'] ?? false) $forced[] = $name;
}
echo json_encode(['queues' => $queues, 'dueWithin15Minutes' => $due, 'forcedWorkers' => $forced, 'utc' => now()->toIso8601String()])."\n";
