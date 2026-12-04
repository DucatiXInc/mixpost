<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request as ProviderRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Inovector\Mixpost\Facades\ServiceManager;
use Inovector\Mixpost\Http\Base\Controllers\Public\BlueskyOauthMetaController;
use Inovector\Mixpost\Services\Bluesky\Crypt\PrivateKey;
use Inovector\Mixpost\SocialProviderManager;

chdir('/var/www/html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$old = 'https://mixpost.peachyhq.com';
$new = 'https://social.ducatix.com';
$server = 'https://pds.example.test';
$metadataPath = '/bluesky/oauth/client-metadata.json';
$callbackPath = '/mixpost/callback/bluesky';
$signingKey = PrivateKey::create();
$dpopKey = PrivateKey::create();
ServiceManager::swap(new class($signingKey) {
    public function __construct(private PrivateKey $signingKey) {}

    public function get(string $service, string $field): string
    {
        if ($service !== 'bluesky' || $field !== 'configuration.private_key') {
            throw new RuntimeException('Unexpected service configuration lookup');
        }

        return $this->signingKey->privateB64();
    }
});

function check(bool $condition, string $name): void
{
    if (! $condition) {
        throw new RuntimeException($name);
    }

    echo "PASS $name\n";
}

function setRequest(string $url, ?string $name = null, array $input = []): Request
{
    $request = Request::create($url, $name === 'mixpost.accounts.add' ? 'POST' : 'GET', $input);
    app()->instance('request', $request);
    app('url')->setRequest($request);

    if ($name) {
        $request->setLaravelSession(app('session')->driver('array'));
        $route = (new Route(['GET', 'POST'], '/', []))->name($name);
        $request->setRouteResolver(fn () => $route);
    }

    return $request;
}

$controller = app(BlueskyOauthMetaController::class);
setRequest($old.$metadataPath);
$legacy = $controller->clientMeta();
check($legacy->getStatusCode() === 200 && $legacy->getData(true)['client_id'] === $old.$metadataPath, 'legacy client metadata is served directly');
$metadata = $legacy->getData(true);
check($metadata['redirect_uris'] === [$old.$callbackPath, $new.$callbackPath], 'legacy client advertises both callback URLs');
check($metadata['client_uri'] === $old && str_starts_with($metadata['jwks_uri'], $old.'/'), 'legacy client home and JWKS stay on the legacy hostname');
check($controller->jwks()->getData(true)['keys'][0]['kid'] === $signingKey->toJWK()->kid(), 'metadata exposes the existing client signing key');

setRequest($new.$metadataPath);
$metadata = $controller->clientMeta()->getData(true);
check($metadata['client_id'] === $new.$metadataPath && $metadata['client_uri'] === $new
    && $metadata['redirect_uris'] === [$new.$callbackPath], 'new metadata remains self-consistent');

$requests = [];
Http::preventStrayRequests();
Http::fake([
    $server.'/.well-known/oauth-authorization-server' => Http::response([
        'pushed_authorization_request_endpoint' => $server.'/oauth/par',
        'authorization_endpoint' => $server.'/oauth/authorize',
        'token_endpoint' => $server.'/oauth/token',
    ]),
    $server.'/oauth/par' => function (ProviderRequest $request) use (&$requests) {
        $requests[] = $request;

        return Http::response(['request_uri' => 'urn:ietf:params:oauth:request_uri:fixture'], 201, ['DPoP-Nonce' => 'fixture-nonce']);
    },
    $server.'/oauth/token' => function (ProviderRequest $request) use (&$requests) {
        $requests[] = $request;

        return Http::response([
            'access_token' => 'next-access-token',
            'refresh_token' => 'next-refresh-token',
            'expires_in' => 3600,
            'sub' => 'did:plc:fixture',
        ], 200, ['DPoP-Nonce' => 'fixture-nonce']);
    },
]);

foreach ([$old, $new] as $origin) {
    setRequest($origin.'/mixpost/accounts/add/bluesky', 'mixpost.accounts.add', [
        'service' => 'custom',
        'server' => $server,
    ]);
    $provider = app(SocialProviderManager::class)->connect('bluesky', ['state' => 'fixture-state']);
    $provider->getAuthUrl();
    $par = end($requests);
    setRequest($origin.$callbackPath, 'mixpost.callbackSocialProvider');
    $provider = app(SocialProviderManager::class)->connect('bluesky');
    $token = $provider->getAccessTokenResponse('fixture-code');
    $callback = end($requests);
    check($par['client_id'] === $old.$metadataPath && $callback['client_id'] === $old.$metadataPath
        && $par['redirect_uri'] === $origin.$callbackPath && $callback['redirect_uri'] === $origin.$callbackPath
        && $token['access_token'] === 'next-access-token', 'authorization and callback retain the same host for '.$origin);
}

// Console workers generate URLs from the configured canonical host.
setRequest($new);
$provider = app(SocialProviderManager::class)->connect('bluesky', ['data' => ['server' => $server]]);
$provider->useAccessToken([
    'access_token' => 'existing-access-token',
    'refresh_token' => 'existing-refresh-token',
    'dpop_key' => $dpopKey->privateB64(),
]);
$result = $provider->refreshToken();
$refresh = end($requests);
check($refresh['grant_type'] === 'refresh_token' && $refresh['client_id'] === $old.$metadataPath
    && $refresh['refresh_token'] === 'existing-refresh-token', 'worker with the new canonical hostname refreshes as the legacy client');
$assertion = JWT::decode($refresh['client_assertion'], new Key($signingKey->publicPEM(), 'ES256'));
check($assertion->iss === $old.$metadataPath && $assertion->sub === $old.$metadataPath
    && $assertion->aud === $server, 'refresh assertion has the legacy identity and the original key');
$proof = JWT::decode($refresh->header('DPoP')[0], new Key($dpopKey->publicPEM(), 'ES256'));
check($proof->htu === $server.'/oauth/token' && $proof->htm === 'POST'
    && $result->context()['refresh_token'] === 'next-refresh-token', 'rotating token refresh uses the stored DPoP key');

config(['peachy-bluesky.client_origin' => null, 'peachy-bluesky.transition_origin' => null]);
$metadata = $controller->clientMeta()->getData(true);
check($metadata['client_id'] === $new.$metadataPath && $metadata['redirect_uris'] === [$new.$callbackPath], 'unconfigured installs retain upstream metadata behavior');
