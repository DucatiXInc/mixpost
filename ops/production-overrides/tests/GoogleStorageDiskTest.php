<?php

// Run separately with the frozen application's Composer autoloader. The S3
// client's handler is replaced, so nothing reaches a bucket.
use App\Providers\AppServiceProvider;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;

require $argv[1] ?? '/var/www/html/vendor/autoload.php';
require_once $argv[2] ?? __DIR__.'/../AppServiceProvider.php';
if (! class_exists(Inovector\Mixpost\Mixpost::class)) {
    eval('namespace Inovector\Mixpost; class Mixpost { public static function report($callback): void {} }');
}

function diskCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
}

function bootWith(string $endpoint): array
{
    $commands = new ArrayObject;
    $disk = ['driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'auto',
        'bucket' => 'test-bucket', 'endpoint' => $endpoint, 'visibility' => 'public', 'throw' => true,
        'handler' => static function ($command) use ($commands) {
            $commands[] = $command->toArray() + ['name' => $command->getName()];

            return Create::promiseFor(new Result([]));
        }];
    $app = new Application(sys_get_temp_dir());
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    $app->instance('config', new Repository(['filesystems' => ['default' => 's3', 'disks' => ['s3' => $disk]],
        'queue' => ['connections' => ['redis' => []]]]));
    $app->register(FilesystemServiceProvider::class);
    (new AppServiceProvider($app))->register();
    $app->boot();

    return [$commands, $app];
}

/** The same disk the Story capture builds, and the same write. */
function captureWrite(): bool
{
    $settings = config('filesystems.disks.s3');
    $settings['http'] = ['connect_timeout' => 10, 'timeout' => 60];
    $settings['retries'] = 0;
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, 'story');
    rewind($stream);

    return (bool) Storage::build($settings)->put('peachy/stories/a.jpg', $stream,
        ['visibility' => 'public', 'ContentType' => 'image/jpeg']);
}

[$commands] = bootWith('https://storage.googleapis.com');
diskCheck(Storage::disk('s3')->put('media/a.jpg', 'media', ['visibility' => 'public']), 'Google Storage disk writes');
diskCheck($commands[0]['name'] === 'PutObject' && ! isset($commands[0]['ACL']), 'Google Storage disk sends no object ACL');
diskCheck(captureWrite(), 'on-demand Google Storage disk writes');
diskCheck($commands[1]['name'] === 'PutObject' && ! isset($commands[1]['ACL']), 'on-demand Google Storage disk sends no object ACL');
diskCheck($commands[1]['ContentType'] === 'image/jpeg' && $commands[1]['Key'] === 'peachy/stories/a.jpg', 'on-demand write keeps its key and content type');
diskCheck(str_contains(Storage::disk('s3')->url('media/a.jpg'), 'X-Amz-Signature='), 'Google Storage URLs stay signed');

[$commands] = bootWith('https://fsn1.your-objectstorage.com');
diskCheck(captureWrite() && $commands[0]['ACL'] === 'public-read', 'other S3 endpoints keep their object ACL');
diskCheck(! str_contains(Storage::disk('s3')->url('media/a.jpg'), 'X-Amz-Signature='), 'other S3 endpoints keep plain URLs');
