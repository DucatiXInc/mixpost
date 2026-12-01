<?php

// Run only against the licensed candidate and isolated restored MySQL.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error): never {
    fwrite(STDERR, (string) $error);
    exit(1);
});

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\RedisJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inovector\Mixpost\Concerns\AwaitsPlatformProcessing;
use Inovector\Mixpost\Concerns\UsesSocialProviderResponse;
use Inovector\Mixpost\Enums\SocialProviderResponseStatus as Status;
use Inovector\Mixpost\Events\Post\PostPublished;
use Inovector\Mixpost\Facades\WorkspaceManager;
use Inovector\Mixpost\Http\Base\Middleware\HandleInertiaRequests;
use Inovector\Mixpost\Jobs\Webhook\ProcessSystemWebhooksJob;
use Inovector\Mixpost\Mcp\Tools\UploadMediaByUrlTool;
use Inovector\Mixpost\Mcp\Tools\UploadMediaTool;
use Inovector\Mixpost\Models\Media;
use Inovector\Mixpost\Models\Post;
use Inovector\Mixpost\Models\Tag;
use Inovector\Mixpost\Models\Workspace;
use Inovector\Mixpost\SocialProviders\Linkedin\Concerns\ManageComments;
use Inovector\Mixpost\SocialProviders\Meta\Concerns\FacebookComments;
use Inovector\Mixpost\Support\SocialProviderResponse;
use Inovector\Mixpost\Support\WebhookPayload;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response as McpResponse;

function compatibilityCheck(bool $passed, string $description): void
{
    if (! $passed) {
        throw new RuntimeException($description);
    }
    echo "PASS $description\n";
}

if (! app()->environment('testing') || ! str_starts_with(config('database.connections.mysql.host'), 'mixpost-local-rehearsal-')) {
    throw new RuntimeException('Isolated restored MySQL required.');
}

Http::preventStrayRequests();
Http::fake([
    'https://graph.example.test/v27.0/reel-video/comments' => Http::response(['id' => 'first-comment']),
    'https://linkedin.example.test/rest/socialActions/*' => Http::sequence()
        ->push(['message' => 'Not found'], 404)
        ->push(['id' => 'first-comment']),
    'https://linkedin.example.test/rest/videos/*' => Http::response(['status' => 'PROCESSING']),
]);

$facebook = new class {
    use FacebookComments, UsesSocialProviderResponse;

    protected string $apiUrl = 'https://graph.example.test';
    protected string $apiVersion = 'v27.0';

    protected function http(): string { return Http::class; }
    protected function accessToken(): string { return 'isolated-fixture'; }
    protected function buildResponse($response): SocialProviderResponse
    {
        return $this->response($response->successful() ? Status::OK : Status::ERROR, $response->json());
    }
};
$reel = new SocialProviderResponse(Status::OK, ['id' => 'singular-post-id', 'data' => ['video_id' => 'reel-video']]);
compatibilityCheck($facebook->publishComment('Fixture', $reel->id(), ['first_response' => $reel])->isOk(),
    'Facebook first comment targets the Reel video ID');

$linkedin = new class {
    use ManageComments, AwaitsPlatformProcessing;

    protected string $apiUrl = 'https://linkedin.example.test';
    protected array $values = ['provider_id' => 'fixture'];

    protected function getAccessToken(): array { return ['access_token' => 'isolated-fixture']; }
    protected function httpHeadersNext(): array { return []; }
    protected function http(): string { return Http::class; }
    protected function author(): string { return 'organization'; }
    protected function buildResponse($response): SocialProviderResponse
    {
        return $this->response($response->successful() ? Status::OK : Status::ERROR, $response->json());
    }
};
$video = new SocialProviderResponse(Status::OK, ['id' => 'urn:li:share:1', 'data' => ['video' => 'urn:li:video:1']]);
$first = $linkedin->publishComment('Fixture', $video->id(), ['first_response' => $video]);
compatibilityCheck($first->isPending() && $first->retryAfter() > 0, 'LinkedIn holds the first comment while the video is processing');
$retry = $linkedin->publishComment('Fixture', $video->id(), ['first_response' => $video, 'resume' => $first->resumeState()]);
compatibilityCheck($retry->id() === 'first-comment' && count(Http::recorded()) === 4,
    'LinkedIn retries the comment against the original post without uploading a second video');

$workspaces = Workspace::withoutGlobalScopes()->whereIn('id', [1, 12])->orderBy('id')->get();
$queue = app('queue')->connection('redis');
$serialize = new ReflectionMethod($queue, 'createPayload');
$run = function (string $payload) use ($app, $queue) {
    $job = new RedisJob($app, $queue, $payload, $payload, 'redis', 'default');
    $app['events']->dispatch(new JobProcessing('redis', $job));
};
DB::beginTransaction();
try {
    foreach ($workspaces as $workspace) {
        WorkspaceManager::setCurrent($workspace);
        $post = Post::query()->whereHas('accounts')->with('accounts')->firstOrFail();
        $account = $post->accounts->firstOrFail();
        $tag = Tag::create(['name' => 'Pro 7.8.0 rehearsal', 'hex_color' => 'abcdef']);
        $post->tags()->attach($tag);
        $webhook = new ProcessSystemWebhooksJob(new PostPublished($post, $account));
        $payload = $serialize->invoke($queue, $webhook, 'default');
        $run($payload);
        $data = WebhookPayload::from($webhook->event)->data;
        compatibilityCheck((int) WorkspaceManager::current()?->id === (int) $workspace->id
            && (int) $data['account']['id'] === (int) $account->id
            && in_array((int) $account->id, array_column($data['accounts'], 'id'), true)
            && in_array((int) $tag->id, array_column($data['tags'], 'id'), true), 'system webhook uses the queued workspace, accounts and tags');
    }
    $run('{}');
    compatibilityCheck(WorkspaceManager::current() === null, 'context-free worker job clears the preceding workspace');
} finally {
    DB::rollBack();
}

$workspace = $workspaces->firstOrFail();
$user = $workspace->users()->wherePivotIn('role', ['admin', 'member'])->firstOrFail();
Auth::shouldUse('web');
Auth::guard('web')->setUser($user);
WorkspaceManager::setCurrent($workspace);
$count = Media::count();
foreach ([
    [new UploadMediaByUrlTool, ['url' => 'https://media.invalid/fixture.mp4']],
    [new UploadMediaTool, ['filename' => 'fixture.txt', 'content' => base64_encode('This is not media.')]],
] as [$tool, $params]) {
    $response = $tool->handle(new McpRequest(['workspace' => $workspace->uuid] + $params));
    compatibilityCheck($response instanceof McpResponse && $response->isError()
        && str_contains($response->content()->toArray()['text'] ?? '', 'Validation failed:'),
        'invalid '.class_basename($tool).' input returns a validation error');
}
compatibilityCheck(Media::count() === $count, 'invalid uploads leave the restored media library untouched');

Auth::guard('web')->setUser(new GenericUser(['id' => $user->id]));
$middleware = app(HandleInertiaRequests::class);
$method = new ReflectionMethod($middleware, 'getActiveWorkspaceId');
compatibilityCheck($method->invoke($middleware, Request::create('/mixpost/login')) === null,
    'guest shell rendering handles a non-Mixpost authenticated identity');
