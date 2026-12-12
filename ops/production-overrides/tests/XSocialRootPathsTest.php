<?php

// Run from the isolated frozen app with its root-mode environment and route cache.
use App\Http\Controllers\XSocialAppleSignIn;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Inovector\Mixpost\Http\Base\Controllers\Main\IntegrationsController;
use Inovector\Mixpost\Http\Base\Middleware\HandleInertiaRequests;
use Inovector\Mixpost\OAuth\OAuthUrls;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tighten\Ziggy\Ziggy;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Let uncaught test failures return a nonzero status from this CLI script.
restore_exception_handler();
$router = $app['router'];
$base = 'https://social.ducatix.com';

function check(bool $passed, string $message): void
{
    if (! $passed) {
        throw new RuntimeException($message);
    }

    echo "ok - $message\n";
}

$workspace = '57a3cb5e-bfe0-4dfa-91b1-8d7d4f99957b';
foreach ([
    ['GET', '/', 'mixpost.home'],
    ['GET', '/login', 'mixpost.login'],
    ['GET', '/'.$workspace.'/dashboard', 'mixpost.dashboard'],
    ['GET', '/forgot-password', 'mixpost.password.request'],
    ['GET', '/reset-password/example', 'mixpost.password.reset'],
    ['GET', '/auth/sso/redirect', 'mixpost.sso.redirect'],
    ['GET', '/mixpost/auth/sso/callback', 'mixpost.sso.callback'],
    ['GET', '/auth/apple/redirect', 'peachy.apple.redirect'],
    ['POST', '/mixpost/auth/apple/callback', 'peachy.apple.callback'],
    ['GET', '/auth/apple/complete', 'peachy.apple.complete'],
    ['GET', '/mixpost/callback/bluesky', 'mixpost.callbackSocialProvider'],
    ['POST', '/mixpost/inbox-webhook/facebook_page', 'mixpost.inboxWebhook'],
    ['POST', '/mixpost/uninstall-callback/facebook_page', 'mixpost.uninstallCallbackSocialProvider'],
    ['GET', '/mixpost/api/ping', 'mixpost.api.ping'],
    ['POST', '/mixpost/mcp', 'mixpost.mcp'],
    ['POST', '/mixpost/oauth/token', 'mixpost.oauth.token'],
    ['GET', '/oauth/authorize', 'mixpost.oauth.authorize'],
    ['GET', '/.well-known/oauth-authorization-server/mixpost', 'mixpost.oauth.metadata.authorizationServer'],
    ['GET', '/.well-known/oauth-protected-resource/mixpost/mcp', 'mixpost.oauth.metadata.protectedResource'],
    ['GET', '/bluesky/oauth/client-metadata.json', 'mixpost.blueskyOauth.clientMeta'],
    ['GET', '/api/health', 'peachy.health'],
    ['GET', '/sitemap.xml', 'peachy.xsocial.sitemap'],
    ['GET', '/pages/terms', 'mixpost.pages.show'],
] as [$method, $path, $name]) {
    $route = $router->getRoutes()->match(Request::create($base.$path, $method));
    check($route->getName() === $name, "$method $path uses $name");
}

check(route('mixpost.home') === $base, 'Laravel resolves the canonical home route');
$sitemapRequest = Request::create($base.'/sitemap.xml');
$app->instance('request', $sitemapRequest);
$sitemap = $router->getRoutes()->match($sitemapRequest)->run();
check($sitemap->getStatusCode() === 200 && str_starts_with((string) $sitemap->headers->get('Content-Type'), 'application/xml'), 'Sitemap is served as XML');
check(str_contains((string) $sitemap->getContent(), '<loc>'.$base.'/</loc>'), 'Sitemap lists only the canonical landing URL');
$browserRoutes = (new Ziggy)->toArray()['routes'];
check(($browserRoutes['mixpost.home']['uri'] ?? null) === '/', 'Ziggy exports the canonical home route used by the sign-in page');
check(route('mixpost.sso.callback') === $base.'/mixpost/auth/sso/callback', 'Google uses the registered return URL');
$google = $router->getRoutes()->getByName('mixpost.sso.callback');
check(in_array(HandleInertiaRequests::class, $google->gatherMiddleware(), true), 'Google keeps its web middleware');
check(XSocialAppleSignIn::settings()['redirect_uri'] === $base.'/mixpost/auth/apple/callback', 'Apple uses the registered return URL');
$apple = $router->getRoutes()->getByName('peachy.apple.callback');
check($apple->gatherMiddleware() === [], 'Apple form_post runs without a web session');
check(OAuthUrls::issuer() === $base.'/mixpost', 'OAuth preserves the existing issuer');
check(OAuthUrls::mcpResource() === $base.'/mixpost/mcp', 'OAuth preserves the existing MCP resource');
check(OAuthUrls::apiResource() === $base.'/mixpost/api', 'OAuth preserves the existing API resource');
check((new IntegrationsController)->show('mcp') instanceof InertiaResponse, 'MCP integration page renders with the registered API base URL');

foreach ([
    ['HEAD', '/mixpost', '/'],
    ['GET', '/mixpost/login?foo=a%2Bb&foo=c', '/login?foo=a%2Bb&foo=c'],
    ['GET', '/mixpost/'.$workspace.'/dashboard', '/'.$workspace.'/dashboard'],
    ['GET', '/mixpost/reset-password/example?email=test%40example.com', '/reset-password/example?email=test%40example.com'],
] as [$method, $old, $new]) {
    $request = Request::create($base.$old, $method);
    $route = $router->getRoutes()->match($request);
    check($route->getName() === 'peachy.xsocial.legacy-browser', "$old uses legacy browser routing");
    $app->instance('request', $request);
    $response = $route->run();
    check($response->getStatusCode() === 302 && $response->getTargetUrl() === $base.$new, "$old redirects to the canonical URL");
}

foreach (['/mixpost/unknown', '/mixpost/%2F%2Fexample.com'] as $old) {
    $request = Request::create($base.$old);
    try {
        $route = $router->getRoutes()->match($request);
        $app->instance('request', $request);
        $route->run();
        check(false, "$old should return 404");
    } catch (NotFoundHttpException) {
        check(true, "$old returns 404");
    }
}

echo "PASS X Social root paths, integrations, and canonical sitemap\n";
