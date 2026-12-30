<?php

namespace App\Providers;

use Aws\Middleware;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Inovector\Mixpost\Facades\WorkspaceManager;
use Inovector\Mixpost\Http\Base\Controllers\Workspace\SwitchWorkspaceController;
use Inovector\Mixpost\Mixpost;
use Sentry\Laravel\Integration;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register application services.
     */
    public function register(): void
    {
        if (config('filesystems.disks.s3.endpoint') === 'https://storage.googleapis.com') {
            // Cloud Storage uses bucket IAM. The Flysystem S3 adapter normally sends
            // an object ACL on uploads and copies, and reads ACLs before copying.
            config(['filesystems.disks.s3.retain_visibility' => false]);
            $this->app->booting(static function (): void {
                // Extend the driver, not only the s3 disk: Storage::build() disks, such as
                // the Story capture's bounded client, need the same treatment.
                Storage::extend('s3', static function ($app, array $config) {
                    $disk = $app['filesystem']->createS3Driver($config);
                    if (($config['endpoint'] ?? null) !== 'https://storage.googleapis.com') {
                        return $disk;
                    }
                    $client = $disk->getClient();
                    $client->getHandlerList()->prependInit(
                        Middleware::mapCommand(static function ($command) {
                            if (in_array($command->getName(), ['PutObject', 'CreateMultipartUpload', 'CopyObject'], true)) {
                                unset($command['ACL']);
                            }

                            return $command;
                        }),
                        'google_cloud_bucket_iam',
                    );

                    // Browser previews and publishing providers fetch the URL outside Laravel.
                    return new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig(), $client) extends AwsS3V3Adapter {
                        public function url($path)
                        {
                            return $this->temporaryUrl($path, now()->addHours(6));
                        }
                    };
                });
                // Rebuild the disk if another provider resolved it first.
                Storage::forgetDisk('s3');
            });
        }

        // Give media work its own worker lease. The existing 90-second Redis
        // retry-after is shorter than conversion jobs and can redeliver active work.
        $mediaQueue = config('mixpost.queue.media', 'mixpost-media');
        config(['queue.connections.peachy-media' => array_replace(config('queue.connections.redis'), ['retry_after' => 1900])]);
        foreach (['horizon.defaults', 'horizon.environments.production', 'horizon.environments.local'] as $key) {
            $supervisors = config($key, []);
            foreach ($supervisors as &$supervisor) {
                if (isset($supervisor['queue'])) {
                    $supervisor['queue'] = array_values(array_diff((array) $supervisor['queue'], [$mediaQueue]));
                }
            }
            unset($supervisor);
            $supervisors['peachy-media'] = ['connection' => 'peachy-media', 'queue' => [$mediaQueue],
                'balance' => 'auto', 'minProcesses' => 1, 'maxProcesses' => 1, 'tries' => 1,
                'timeout' => 1800, 'memory' => 512, 'nice' => 0];
            config([$key => $supervisors]);
        }

        Mixpost::report(function (Throwable $exception): void {
            Log::error('mixpost.reported_exception', [
                'exception_class' => $exception::class,
                'message' => $this->redactSecrets($exception->getMessage()),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'request_method' => app()->bound('request') ? request()->method() : null,
                // Intentionally omit the query string because OAuth callbacks contain one-time codes.
                'request_path' => app()->bound('request') ? request()->path() : null,
                'trace' => $this->redactSecrets($exception->getTraceAsString()),
            ]);

            if (config('sentry.dsn')) {
                Integration::captureUnhandledException($exception);
            }
        });
    }

    /**
     * Bootstrap application services.
     */
    public function boot(): void
    {
        // An empty Inertia response redirects back, sometimes to the editor's
        // JSON activity feed. Keep the menu's full page load across workspaces.
        $this->app->bind(SwitchWorkspaceController::class, static fn () => new class extends SwitchWorkspaceController {
            public function __invoke(Request $request)
            {
                $response = parent::__invoke($request);
                if ($response !== null || ! $request->inertia()) {
                    return $response;
                }

                return Inertia::location(route('mixpost.dashboard', [
                    'workspace' => WorkspaceManager::current()->uuid,
                ]));
            }
        });

        $this->commands([\App\Console\Commands\CaptureInstagramStories::class]);
        $this->app->afterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('peachy:capture-instagram-stories')->hourly()->withoutOverlapping(65)->runInBackground();
        });

        // Liveness only: avoid sessions, database queries, and external providers.
        if (! $this->app->routesAreCached()) {
            Route::get('/api/health', static fn () => new JsonResponse([
                'ok' => true,
                'service' => 'mixpost',
            ], 200, ['Cache-Control' => 'no-store']))->name('peachy.health');
        }

        // X Social: Sign in with Apple (docs/customizations/xsocial-auth.md). The class is baked into
        // the frozen image; this mounted provider must still boot on an image that predates it.
        if (class_exists(\App\Http\Controllers\XSocialAppleSignIn::class)) {
            // Paused in every Backlot app (Dan, 2026-12-30). Without a client ID there is no button and
            // the start route refuses; the routes stay registered. Set APPLE_SIGN_IN_ENABLED=true to resume.
            if (env('APPLE_SIGN_IN_ENABLED') !== true) {
                config(['peachy-xsocial-apple.client_id' => null]);
            }
            \App\Http\Controllers\XSocialAppleSignIn::boot($this->app);
        }

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return route('mixpost.password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });
    }

    private function redactSecrets(string $value): string
    {
        return preg_replace(
            [
                '/((?:access_token|refresh_token|client_secret|app_secret)=)[^&\\s]+/i',
                '/(Authorization:\\s*Bearer\\s+)[^\\s]+/i',
                '/("(?:access_token|refresh_token|client_secret|app_secret)"\\s*:\\s*")[^"]+/i',
                '/((?:X-Amz|X-Goog)-(?:Credential|Signature|Security-Token)=)[^&\\s"<>]+/i',
            ],
            '$1[REDACTED]',
            $value,
        ) ?? '[unable to render exception detail]';
    }
}
