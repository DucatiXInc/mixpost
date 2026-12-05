<?php

// X Social: Sign in with Apple — route wiring. The callback must carry NO middleware (Apple's
// form_post is a cross-site POST: a session there would overwrite the browser's own session cookie,
// and CSRF would reject it), while redirect/complete run in the web session. Also exercises the
// route-cache serialization production startup uses. Runs in the Mixpost runtime like
// XSocialAppleSignInTest.php (no PHPUnit there), with MIXPOST_ROOT pointing at an EMPTY directory:
// the runtime's own bootstrap/cache/routes-v7.php would make boot() skip route registration,
// exactly as it does in production once the route cache is built.

require_once getenv('MIXPOST_AUTOLOAD') ?: '/var/www/html/vendor/autoload.php';
require_once getenv('XSOCIAL_APPLE_CLASS') ?: __DIR__.'/../XSocialAppleSignIn.php';

use App\Http\Controllers\XSocialAppleSignIn;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

function check(bool $ok, string $what): void
{
    if (! $ok) {
        fwrite(STDERR, "FAIL: {$what}\n");
        exit(1);
    }
    echo "ok - {$what}\n";
}

foreach ([true, false] as $configured) {
    $app = new Application(getenv('MIXPOST_ROOT') ?: '/var/www/html');
    $app->instance('config', new Repository([
        'app' => ['url' => 'https://social.ducatix.com'],
        'mixpost' => ['core_path' => 'mixpost'],
        'peachy-xsocial-apple' => $configured
            ? ['client_id' => 'com.ducatix.xsocial.web', 'team_id' => 'T', 'key_id' => 'K', 'private_key' => 'P']
            : ['client_id' => null, 'team_id' => null, 'key_id' => null, 'private_key' => null],
    ]));
    $app->instance('files', new Illuminate\Filesystem\Filesystem());
    $app->instance('env', 'testing');
    $app->instance('request', Request::create('/'));
    $app->singleton(Inertia\ResponseFactory::class);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);

    XSocialAppleSignIn::boot($app);
    $shared = $app->make(Inertia\ResponseFactory::class)->getShared('xsocialApple');
    $value = is_callable($shared) ? $shared() : $shared;
    check($configured ? $value === '/mixpost/auth/apple/redirect' : $value === null,
        $configured ? 'shares the Apple start URL when configured' : 'shares nothing when not configured (no button)');
}

$routes = $app['router']->getRoutes();
$callback = $routes->match(Request::create('/mixpost/auth/apple/callback', 'POST'));
check($callback->gatherMiddleware() === [], 'callback runs with no middleware (no session, no CSRF)');
$redirect = $routes->match(Request::create('/mixpost/auth/apple/redirect', 'GET'));
check(in_array('web', $redirect->gatherMiddleware(), true), 'redirect runs in the web session');
check(in_array(Inovector\Mixpost\Http\Base\Middleware\RedirectIfAuthenticated::class, $redirect->gatherMiddleware(), true), 'redirect is for guests only');
$complete = $routes->match(Request::create('/mixpost/auth/apple/complete', 'GET'));
check(in_array('web', $complete->gatherMiddleware(), true), 'complete runs in the web session');

foreach ([$callback, $redirect, $complete] as $route) {
    $route->prepareForSerialization();
    $restored = unserialize(serialize($route));
    check($restored->getActionName() === $route->getActionName(), 'route survives route:cache: '.$route->uri());
}

echo "PASS routes\n";
