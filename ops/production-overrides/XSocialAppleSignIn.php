<?php

namespace App\Http\Controllers;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inovector\Mixpost\Concerns\UsesUserModel;
use Inovector\Mixpost\Http\Base\Middleware\Bootstrap;
use Inovector\Mixpost\Http\Base\Middleware\RedirectIfAuthenticated;
use Inovector\Mixpost\Mixpost;
use Inovector\Mixpost\Models\UserIdentity;
use Inovector\Mixpost\Util;
use RuntimeException;
use Throwable;

/**
 * X Social: Sign in with Apple, beside the package's single OIDC (Google) sign-on.
 * See docs/customizations/xsocial-auth.md "Sign in with Apple".
 *
 * Apple is not offered through the Pro OIDC manager because that manager runs exactly one
 * provider, and it is Google. This class adds a second, Apple-only path that ends in the same
 * place the Google callback does: an EXISTING user, matched by a linked Apple identity or by a
 * verified email, logged in with remember-me. It never creates a user.
 *
 * ⚠ Apple returns with response_mode=form_post: a cross-site POST from appleid.apple.com. The
 * Lax session cookie is not sent on it, so the callback route runs with NO middleware (no
 * session, no CSRF): starting a session there would mint a fresh session cookie and overwrite the
 * browser's own. The callback proves the request with single-use server-side state, verifies the
 * ID token against Apple's published keys, and hands the result to a GET "complete" step by a
 * single-use ticket. That GET is a same-site top-level navigation, so the browser's own session
 * arrives, and the ticket is honoured only by the session that started the sign-in.
 */
class XSocialAppleSignIn
{
    use UsesUserModel;

    public const ISSUER = 'https://appleid.apple.com';
    public const SECRET_LIFETIME = 60 * 60 * 24 * 180;
    private const STATE_TTL = 600;
    private const TICKET_TTL = 120;

    /** Called from AppServiceProvider::boot(). */
    public static function boot(Application $app): void
    {
        Inertia::share('xsocialApple', static fn () => self::configured()
            ? '/'.Util::corePathFor('auth/apple/redirect')
            : null);

        if ($app->routesAreCached()) {
            return;
        }

        Route::middleware(['web', Bootstrap::class, RedirectIfAuthenticated::class])
            ->get(Util::corePathFor('auth/apple/redirect'), [self::class, 'redirect'])
            ->name('peachy.apple.redirect');
        // No middleware on purpose: see the class comment.
        Route::post(Util::corePathFor('auth/apple/callback'), [self::class, 'callback'])
            ->name('peachy.apple.callback');
        Route::middleware(['web', Bootstrap::class])
            ->get(Util::corePathFor('auth/apple/complete'), [self::class, 'complete'])
            ->name('peachy.apple.complete');
    }

    public static function settings(): array
    {
        // The return URL registered with Apple is derived from the same core path as the route.
        return (array) config('peachy-xsocial-apple', []) + [
            'redirect_uri' => rtrim((string) config('app.url'), '/').'/'.Util::corePathFor('auth/apple/callback'),
        ];
    }

    public static function configured(?array $settings = null): bool
    {
        $s = $settings ?? self::settings();

        foreach (['client_id', 'team_id', 'key_id', 'private_key', 'redirect_uri'] as $key) {
            if (trim((string) ($s[$key] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return $this->failed('Sign in with Apple is not available.');
        }

        $state = Str::random(48);
        $nonce = Str::random(48);
        Cache::put(self::key('state', $state), [
            'nonce' => $nonce,
            'session' => self::sessionBinding($request->session()->getId()),
        ], self::STATE_TTL);

        return redirect()->away(self::authorizeUrl(self::settings(), $state, $nonce));
    }

    public function callback(Request $request): RedirectResponse
    {
        $complete = '/'.Util::corePathFor('auth/apple/complete');
        $entry = Cache::pull(self::key('state', (string) $request->input('state', '')));

        if (! is_array($entry)) {
            return redirect()->to($complete.'?error=expired', 303);
        }

        if ($request->filled('error')) {
            return redirect()->to($complete.'?error='.($request->input('error') === 'user_cancelled_authorize' ? 'cancelled' : 'failed'), 303);
        }

        try {
            $settings = self::settings();
            $tokens = Http::asForm()->timeout(15)->post(self::ISSUER.'/auth/token', [
                'client_id' => $settings['client_id'],
                'client_secret' => self::clientSecret($settings),
                'code' => (string) $request->input('code', ''),
                'grant_type' => 'authorization_code',
                'redirect_uri' => $settings['redirect_uri'],
            ])->throw()->json();
            $claims = self::verifyIdToken((string) ($tokens['id_token'] ?? ''), self::appleKeys(), $settings['client_id'], $entry['nonce']);
        } catch (Throwable $e) {
            Mixpost::reportException($e);

            return redirect()->to($complete.'?error=failed', 303);
        }

        $ticket = Str::random(48);
        Cache::put(self::key('ticket', $ticket), [
            'sub' => $claims['sub'],
            'email' => $claims['email'],
            'email_verified' => $claims['email_verified'],
            'session' => $entry['session'],
        ], self::TICKET_TTL);

        return redirect()->to($complete.'?ticket='.$ticket, 303);
    }

    public function complete(Request $request): RedirectResponse
    {
        if (Auth::guard(Util::config('auth_guard'))->check()) {
            return redirect()->route('mixpost.home');
        }

        $error = $request->query('error');
        if ($error) {
            return $this->failed(match ($error) {
                'cancelled' => 'Sign in with Apple was cancelled.',
                'expired' => 'That sign-in took too long. Try again.',
                default => 'Sign in with Apple failed. Try again.',
            });
        }

        $result = Cache::pull(self::key('ticket', (string) $request->query('ticket', '')));
        if (! is_array($result) || ! hash_equals($result['session'], self::sessionBinding($request->session()->getId()))) {
            return $this->failed('That sign-in link expired. Try again.');
        }

        $user = self::resolveUser($result);
        if (! $user) {
            return $this->failed('No X Social account uses that Apple ID. Sign in another way, or ask your Ducati X admin for an invite.');
        }

        Auth::guard(Util::config('auth_guard'))->login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('mixpost.home'));
    }

    /** An existing user only: by linked Apple identity, else by a verified email, which is then linked. */
    private static function resolveUser(array $result): ?object
    {
        $identity = UserIdentity::where('provider', 'apple')->where('sub', $result['sub'])->first();
        if ($identity?->user) {
            $identity->update(['email' => $result['email'], 'last_login_at' => Carbon::now()]);

            return self::withPassword($identity->user);
        }

        if (! $result['email'] || ! $result['email_verified']) {
            return null;
        }

        $user = self::getUserClass()::whereRaw('LOWER(email) = ?', [$result['email']])->first();
        if (! $user) {
            return null;
        }

        $user->identities()->create([
            'provider' => 'apple',
            'sub' => $result['sub'],
            'email' => $result['email'],
            'last_login_at' => Carbon::now(),
        ]);

        return self::withPassword($user);
    }

    /** Laravel honours remember-me only for a user with a password (same rule as the Pro OIDC path). */
    private static function withPassword(object $user): object
    {
        if (! is_string($user->getAuthPassword())) {
            $user->forceFill(['password' => Hash::make(Str::random(40))])->save();
        }

        return $user;
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('mixpost.login')->with('error', $message);
    }

    private static function appleKeys(): array
    {
        return Cache::remember('xsocial-apple:jwks', 3600, static fn () => Http::timeout(10)->get(self::ISSUER.'/auth/keys')->throw()->json());
    }

    private static function key(string $kind, string $value): string
    {
        return "xsocial-apple:{$kind}:".hash('sha256', $value);
    }

    // ---- Pure helpers (no framework state): tested by tests/XSocialAppleSignInTest.php ----

    public static function sessionBinding(string $sessionId): string
    {
        return hash('sha256', 'xsocial-apple|'.$sessionId);
    }

    public static function authorizeUrl(array $settings, string $state, string $nonce): string
    {
        return self::ISSUER.'/auth/authorize?'.http_build_query([
            'client_id' => $settings['client_id'],
            'redirect_uri' => $settings['redirect_uri'],
            'response_type' => 'code',
            'response_mode' => 'form_post',
            'scope' => 'email',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Apple's client secret: an ES256 JWT signed with the team's Sign in with Apple key, at most 180 days. */
    public static function clientSecret(array $settings, ?int $now = null): string
    {
        $now ??= time();
        $pem = str_replace('\n', "\n", trim((string) $settings['private_key'], " \t\n\r\0\x0B\""));

        return JWT::encode([
            'iss' => $settings['team_id'],
            'iat' => $now,
            'exp' => $now + self::SECRET_LIFETIME,
            'aud' => self::ISSUER,
            'sub' => $settings['client_id'],
        ], $pem, 'ES256', $settings['key_id']);
    }

    /**
     * Verify Apple's ID token: signature against the published key set, issuer, audience, expiry
     * (php-jwt), and the nonce we sent. Returns sub, lower-cased email and email_verified.
     */
    public static function verifyIdToken(string $idToken, array $jwks, string $clientId, string $nonce): array
    {
        if ($idToken === '') {
            throw new RuntimeException('Apple returned no ID token.');
        }

        $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));

        if (($claims['iss'] ?? null) !== self::ISSUER) {
            throw new RuntimeException('Apple ID token issuer mismatch.');
        }
        $audience = (array) ($claims['aud'] ?? []);
        if (! in_array($clientId, $audience, true)) {
            throw new RuntimeException('Apple ID token audience mismatch.');
        }
        if (! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('Apple ID token nonce mismatch.');
        }
        if (empty($claims['sub'])) {
            throw new RuntimeException('Apple ID token has no subject.');
        }

        $verified = $claims['email_verified'] ?? false;

        return [
            'sub' => (string) $claims['sub'],
            'email' => strtolower(trim((string) ($claims['email'] ?? ''))),
            'email_verified' => $verified === true || $verified === 'true',
        ];
    }
}
