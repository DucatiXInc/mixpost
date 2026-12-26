<?php

// Run separately with the frozen application's Composer autoloader. No app
// bootstrap, credentials, database, session backend or real user writes.
use App\Providers\AppServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Inovector\Mixpost\Facades\WorkspaceManager;
use Inovector\Mixpost\Http\Base\Controllers\Workspace\SwitchWorkspaceController;

require $argv[1] ?? '/var/www/html/vendor/autoload.php';
require_once __DIR__.'/../AppServiceProvider.php';

$app = new class(dirname(__DIR__, 3)) extends Application {
    public function routesAreCached(): bool { return true; }
};
$app->instance('env', 'testing');
$app->instance('config', new Repository(['view' => ['paths' => []]]));
$app->instance('files', new Illuminate\Filesystem\Filesystem());
$session = new Store('test', new ArraySessionHandler(5));
$session->setPreviousUrl('https://example.test/old/posts/activities/post');
$app->instance('session', $session);
$app->register(Illuminate\View\ViewServiceProvider::class);
Facade::setFacadeApplication($app);
$app->register(Inertia\ServiceProvider::class);
(new AppServiceProvider($app))->boot();

$target = '25110000-1111-4222-8333-444444444444';
$workspace = (object) ['uuid' => $target];
WorkspaceManager::swap(new class($workspace) {
    public function __construct(private object $workspace) {}
    public function current(): object { return $this->workspace; }
});
$user = new class {
    public array $switches = [];
    public function user(): self { return $this; }
    public function setActiveWorkspace(object $workspace): void { $this->switches[] = $workspace; }
};
Auth::swap($user);

$router = $app['router'];
$router->get('/{workspace}/dashboard', static fn () => 'Home')->name('mixpost.dashboard');
$router->post('/{workspace}/switch', SwitchWorkspaceController::class)
    ->middleware(Inertia\Middleware::class)
    ->name('mixpost.switchWorkspace');
$router->getRoutes()->refreshNameLookups();

$dashboard = "https://example.test/$target/dashboard";
foreach ([
    ['menu after Activity', true, '', 409, 'X-Inertia-Location'],
    ['explicit redirect', true, '?redirect=1', 302, 'Location'],
    ['ordinary POST', false, '', 200, null],
] as [$case, $inertia, $query, $status, $header]) {
    $user->switches = [];
    $request = Request::create("https://example.test/$target/switch$query", 'POST');
    $request->setLaravelSession($session);
    if ($inertia) {
        $request->headers->set('X-Inertia', 'true');
    }
    $app->instance('request', $request);
    Facade::clearResolvedInstance('request');
    $response = $router->dispatch($request);
    if ($user->switches !== [$workspace] || $response->getStatusCode() !== $status
        || ($header && $response->headers->get($header) !== $dashboard)) {
        throw new RuntimeException("$case failed with status ".$response->getStatusCode().' redirect '.$response->headers->get('Location'));
    }
    echo "PASS $case\n";
}
