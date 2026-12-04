<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request as ProviderRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Inovector\Mixpost\Actions\Account\UpdateOrCreateAccount;
use Inovector\Mixpost\Facades\ServiceManager;
use Inovector\Mixpost\Http\Base\Controllers\Main\CallbackSocialProviderController;
use Inovector\Mixpost\Http\Base\Controllers\Public\BlueskyOauthMetaController;
use Inovector\Mixpost\Services\Bluesky\Crypt\PrivateKey;
use Inovector\Mixpost\SocialProviderManager;
use Inovector\Mixpost\Support\AccountConnectOrigin;

chdir('/var/www/html');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'logging.default' => 'stderr']);
app()->setLocale('en-GB');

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
    && $metadata['redirect_uris'] === [$new.$callbackPath, $old.$callbackPath], 'new metadata advertises both callback URLs');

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

        if ($request['grant_type'] === 'authorization_code' && $request['code'] === 'rejected-code') {
            return Http::response(['error' => 'invalid_grant'], 400);
        }

        return Http::response([
            'access_token' => 'next-access-token',
            'refresh_token' => 'next-refresh-token',
            'expires_in' => 3600,
            'sub' => 'did:plc:fixture',
        ], 200, ['DPoP-Nonce' => 'fixture-nonce']);
    },
]);

$connectInputs = [
    'service' => 'custom',
    'server' => $server,
];
foreach ([$old => $new, $new => $old] as $clientOrigin => $transitionOrigin) {
    config(['peachy-bluesky.client_origin' => $clientOrigin, 'peachy-bluesky.transition_origin' => $transitionOrigin]);
    foreach ([$old, $new] as $origin) {
        setRequest($origin.'/mixpost/accounts/add/bluesky', 'mixpost.accounts.add', $connectInputs);
        $provider = app(SocialProviderManager::class)->connect('bluesky', ['state' => 'fixture-state']);
        $provider->getAuthUrl();
        $par = end($requests);
        setRequest($origin.$callbackPath, 'mixpost.callbackSocialProvider');
        $provider = app(SocialProviderManager::class)->connect('bluesky');
        $token = $provider->requestAccessToken(['code' => 'fixture-code']);
        $callback = end($requests);
        check($par['client_id'] === $clientOrigin.$metadataPath && $callback['client_id'] === $clientOrigin.$metadataPath
            && $par['redirect_uri'] === $origin.$callbackPath && $callback['redirect_uri'] === $origin.$callbackPath
            && $token['access_token'] === 'next-access-token' && $token['oauth_client_id'] === $clientOrigin.$metadataPath,
            "authorization stays on $origin with client $clientOrigin and records the grant issuer");

        setRequest($origin.'/mixpost/accounts/add/bluesky', 'mixpost.accounts.add', $connectInputs);
        app(SocialProviderManager::class)->connect('bluesky', ['state' => 'fixture-state'])->getAuthUrl();
        AccountConnectOrigin::remember('/mixpost/fixture/accounts');
        $request = setRequest($origin.$callbackPath, 'mixpost.callbackSocialProvider', ['code' => 'rejected-code']);
        $response = app(CallbackSocialProviderController::class)($request, app(UpdateOrCreateAccount::class), 'bluesky');
        check($response->getStatusCode() === 302
            && $response->getTargetUrl() === $origin.'/mixpost/fixture/accounts'
            && $response->getSession()->get('error') === 'Invalid credentials or expired authorization.',
            "rejected authorization returns to $origin with client $clientOrigin");
    }
}

setRequest($old.$metadataPath);
$legacyAfterSwitch = $controller->clientMeta()->getData(true);
setRequest($new.$metadataPath);
$canonicalAfterSwitch = $controller->clientMeta()->getData(true);
check($legacyAfterSwitch['client_id'] === $old.$metadataPath && $legacyAfterSwitch['redirect_uris'] === [$old.$callbackPath, $new.$callbackPath]
    && $canonicalAfterSwitch['client_id'] === $new.$metadataPath && $canonicalAfterSwitch['redirect_uris'] === [$new.$callbackPath, $old.$callbackPath],
    'both client metadata documents retain both callbacks after flipping the active client');

// Console workers generate URLs from the configured canonical host.
config(['peachy-bluesky.client_origin' => $old, 'peachy-bluesky.transition_origin' => $new]);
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

config(['peachy-bluesky.authorize_with_transition_client' => true]);
setRequest($new.'/mixpost/accounts/add/bluesky', 'mixpost.accounts.add', $connectInputs);
app(SocialProviderManager::class)->connect('bluesky', ['state' => 'fixture-state'])->getAuthUrl();
$par = end($requests);
setRequest($new.$callbackPath, 'mixpost.callbackSocialProvider');
$token = app(SocialProviderManager::class)->connect('bluesky')->requestAccessToken(['code' => 'fixture-code']);
check($par['client_id'] === $new.$metadataPath && $token['oauth_client_id'] === $new.$metadataPath,
    'a reconnect uses the new client while keeping the original issuer for old grants');

setRequest($new);
foreach ([$old => [], $new => ['oauth_client_id' => $new.$metadataPath]] as $issuer => $attributes) {
    $provider = app(SocialProviderManager::class)->connect('bluesky', ['data' => ['server' => $server]]);
    $provider->useAccessToken($attributes + [
        'access_token' => 'existing-access-token',
        'refresh_token' => 'existing-refresh-token',
        'dpop_key' => $dpopKey->privateB64(),
    ]);
    $result = $provider->refreshToken();
    $refresh = end($requests);
    $assertion = JWT::decode($refresh['client_assertion'], new Key($signingKey->publicPEM(), 'ES256'));
    $proof = JWT::decode($refresh->header('DPoP')[0], new Key($dpopKey->publicPEM(), 'ES256'));
    check($refresh['client_id'] === $issuer.$metadataPath
        && $assertion->iss === $issuer.$metadataPath && $assertion->sub === $issuer.$metadataPath
        && $proof->htu === $server.'/oauth/token' && $result->context()['refresh_token'] === 'next-refresh-token',
        "mixed workers rotate the grant from $issuer with its client assertion and stored DPoP key");
}

$provider->useAccessToken(['oauth_client_id' => 'https://unknown.example.test'.$metadataPath]);
$requestsBefore = count($requests);
$rejected = false;
try {
    $provider->refreshToken();
} catch (UnexpectedValueException) {
    $rejected = true;
}
check($rejected && count($requests) === $requestsBefore, 'an unconfigured grant issuer is blocked before calling the provider');

config(['peachy-bluesky.client_origin' => null, 'peachy-bluesky.transition_origin' => null,
    'peachy-bluesky.authorize_with_transition_client' => false]);
$metadata = $controller->clientMeta()->getData(true);
check($metadata['client_id'] === $new.$metadataPath && $metadata['redirect_uris'] === [$new.$callbackPath], 'unconfigured installs retain upstream metadata behavior');
