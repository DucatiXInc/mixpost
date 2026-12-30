<?php

require_once __DIR__.'/../../../vendor/autoload.php';
require_once __DIR__.'/../AppServiceProvider.php';

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class HealthEndpointTest extends TestCase
{
    public function test_liveness_dispatches_without_sessions_or_backend_services(): void
    {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('files', new Illuminate\Filesystem\Filesystem());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        (new AppServiceProvider($app))->boot();

        $router = $app['router'];
        $request = Request::create('/api/health');
        $route = $router->getRoutes()->match($request);
        self::assertSame([], $route->gatherMiddleware());
        self::assertContains('HEAD', $route->methods());
        $response = $router->dispatch($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['ok' => true, 'service' => 'mixpost'], $response->getData(true));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->has('Set-Cookie'));

        // Exercise Laravel's route-cache serialization, used by production startup.
        $route->prepareForSerialization();
        $restored = unserialize(serialize($route));
        $restored->setContainer($app);
        self::assertSame(200, $restored->run()->getStatusCode());
    }

    /** Apple sign-in is paused unless APPLE_SIGN_IN_ENABLED=true (docs/customizations/xsocial-auth.md). */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_apple_sign_in_stays_paused_until_enabled(): void
    {
        eval('namespace App\Http\Controllers; class XSocialAppleSignIn { public static $seen = []; public static function boot($app): void { self::$seen[] = config("peachy-xsocial-apple.client_id"); } }');

        foreach ([null, '', 'false', 'true'] as $value) {
            $_SERVER['APPLE_SIGN_IN_ENABLED'] = $value;
            if ($value === null) {
                unset($_SERVER['APPLE_SIGN_IN_ENABLED']);
            }
            $app = new Application(dirname(__DIR__, 3));
            $app->instance('files', new Illuminate\Filesystem\Filesystem());
            $app->instance('config', new Illuminate\Config\Repository(['peachy-xsocial-apple' => ['client_id' => 'services-id']]));
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($app);
            (new AppServiceProvider($app))->boot();
        }
        unset($_SERVER['APPLE_SIGN_IN_ENABLED']);

        self::assertSame([null, null, null, 'services-id'], \App\Http\Controllers\XSocialAppleSignIn::$seen);
    }
}
