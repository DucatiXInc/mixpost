<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Inovector\Mixpost\Models\Account;
use Inovector\Mixpost\Models\Inbox\Message;
use Inovector\Mixpost\SocialProviders\Twitter\Jobs\ImportTwitterNotificationsJob;
use Inovector\Mixpost\SocialProviders\Twitter\TwitterProvider;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('queue.default') !== 'redis') {
    file_put_contents('php://stderr', "Expected the Redis queue connection.\n");
    exit(1);
}

$check = getenv('MIXPOST_X_REPLY_SYNC_CHECK') === '1';
$now = now('America/Los_Angeles');
$failed = false;

$accounts = Account::withoutWorkspace()->where('provider', 'twitter')->with('workspace')->lazyById();
foreach ($accounts as $account) {
    $handle = $account->username;

    try {
        if (! $account->workspace?->valid()) {
            echo "Skipped @$handle because the workspace is inactive.\n";
            continue;
        }

        $account->workspace->execute(function () use ($account, $handle, $check, $now): void {
            if (! $account->isAuthorized() || ! $account->isServiceActive()
                || ! TwitterProvider::supportEngagement() || TwitterProvider::getTier() === 'free') {
                echo "Skipped @$handle because X engagement is unavailable.\n";
                return;
            }

            $job = new ImportTwitterNotificationsJob($account);
            if ($job->queue !== 'mixpost-inbox') {
                throw new RuntimeException('Expected the mixpost-inbox queue.');
            }

            $lastPoll = data_get($account->data, 'inbox_polled_at');
            if ($lastPoll && Carbon::parse($lastPoll)->setTimezone($now->timezone)->isSameDay($now)) {
                echo "Skipped @$handle because it already synced today.\n";
                return;
            }

            if ($check) {
                echo "Verified @$handle and the mixpost-inbox queue.\n";
                return;
            }

            // X rejects a since_id outside the seven-day window. Allow time for
            // Horizon to start the job and let the native importer save the new cursor.
            $cursor = data_get($account->data, 'inbox_mentions_cursor');
            if ($cursor && ! Message::query()
                ->where('account_id', $account->id)
                ->where('provider', 'twitter')
                ->where('provider_message_id', $cursor)
                ->where('platform_created_at', '>=', $now->copy()->utc()->subDays(7)->addMinutes(10))
                ->exists()) {
                DB::table($account->getTable())
                    ->where('id', $account->id)
                    ->where('workspace_id', $account->workspace_id)
                    ->where('data->inbox_mentions_cursor', $cursor)
                    ->update(['data' => DB::raw("JSON_REMOVE(data, '$.inbox_mentions_cursor')")]);
            }

            Bus::dispatch($job);
            echo "Queued the X engagement import for @$handle.\n";
        });
    } catch (Throwable $error) {
        $failed = true;
        file_put_contents('php://stderr', "Could not queue the X engagement import for @$handle (".$error::class.").\n");
    }
}

exit($failed ? 1 : 0);
