<?php

// X Social: Sign in with Apple — the pure parts of XSocialAppleSignIn. Runs in the Mixpost runtime
// (no PHPUnit there):
//   docker cp XSocialAppleSignIn.php <c>:/tmp/xsapple/ && docker cp this file <c>:/tmp/xsapple/
//   docker exec -w /var/www/html <c> php /tmp/xsapple/XSocialAppleSignInTest.php
// Exits non-zero on the first failed check.

$autoload = getenv('MIXPOST_AUTOLOAD') ?: '/var/www/html/vendor/autoload.php';
require_once $autoload;
require_once getenv('XSOCIAL_APPLE_CLASS') ?: __DIR__.'/../XSocialAppleSignIn.php';

use App\Http\Controllers\XSocialAppleSignIn as A;
use Firebase\JWT\JWT;

$checks = 0;
function check(bool $ok, string $what): void
{
    global $checks;
    $checks++;
    if (! $ok) {
        fwrite(STDERR, "FAIL: {$what}\n");
        exit(1);
    }
    echo "ok - {$what}\n";
}
function throws(callable $fn): bool
{
    try {
        $fn();
    } catch (Throwable) {
        return true;
    }

    return false;
}

$ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
openssl_pkey_export($ec, $ecPem);
$settings = [
    'client_id' => 'com.ducatix.xsocial.web',
    'team_id' => 'TEAM123456',
    'key_id' => 'KEY1234567',
    // how .env carries it: quoted, one line, escaped newlines
    'private_key' => '"'.str_replace("\n", '\n', $ecPem).'"',
    'redirect_uri' => 'https://social.ducatix.com/mixpost/auth/apple/callback',
];

// configured()
check(A::configured($settings), 'configured with every value');
check(! A::configured(['private_key' => ''] + $settings), 'not configured without the key');

// authorizeUrl()
$url = parse_url(A::authorizeUrl($settings, 'STATE', 'NONCE'));
parse_str($url['query'], $q);
check($url['host'] === 'appleid.apple.com' && $url['path'] === '/auth/authorize', 'goes to Apple authorize');
check($q['client_id'] === 'com.ducatix.xsocial.web', 'xSocial Services ID');
check($q['redirect_uri'] === 'https://social.ducatix.com/mixpost/auth/apple/callback', 'registered return URL');
check($q['response_mode'] === 'form_post' && $q['response_type'] === 'code', 'form_post code flow');
check($q['state'] === 'STATE' && $q['nonce'] === 'NONCE', 'state and nonce carried');

// clientSecret()
$secret = A::clientSecret($settings, 1_800_000_000);
[$h, $p, $s] = explode('.', $secret);
$header = json_decode(JWT::urlsafeB64Decode($h), true);
$payload = json_decode(JWT::urlsafeB64Decode($p), true);
check($header['alg'] === 'ES256' && $header['kid'] === 'KEY1234567', 'ES256 with the key id');
check($payload === ['iss' => 'TEAM123456', 'iat' => 1_800_000_000, 'exp' => 1_800_000_000 + A::SECRET_LIFETIME, 'aud' => 'https://appleid.apple.com', 'sub' => 'com.ducatix.xsocial.web'], 'claims Apple requires');
check(A::SECRET_LIFETIME <= 15_777_000, 'within Apple 180-day ceiling');
$pub = openssl_pkey_get_details($ec)['key'];
$der = JWT::urlsafeB64Decode($s);
// php-jwt emits raw r||s; convert to DER for openssl_verify
$toDer = static function (string $raw): string {
    $int = static function (string $b): string {
        $b = ltrim($b, "\x00");
        if (ord($b[0]) > 0x7f) {
            $b = "\x00".$b;
        }

        return "\x02".chr(strlen($b)).$b;
    };
    $seq = $int(substr($raw, 0, 32)).$int(substr($raw, 32));

    return "\x30".chr(strlen($seq)).$seq;
};
check(openssl_verify("{$h}.{$p}", $toDer($der), $pub, OPENSSL_ALGO_SHA256) === 1, 'signature verifies with the public key');

// verifyIdToken()
$rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
openssl_pkey_export($rsa, $rsaPem);
$d = openssl_pkey_get_details($rsa)['rsa'];
$jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'AK1', 'use' => 'sig', 'alg' => 'RS256',
    'n' => JWT::urlsafeB64Encode($d['n']), 'e' => JWT::urlsafeB64Encode($d['e'])]]];
$token = static fn (array $over = []) => JWT::encode($over + [
    'iss' => 'https://appleid.apple.com', 'aud' => 'com.ducatix.xsocial.web', 'exp' => time() + 600, 'iat' => time(),
    'sub' => '001234.abcd', 'email' => 'Dan@DucatiX.com', 'email_verified' => 'true', 'nonce' => 'NONCE',
], $rsaPem, 'RS256', 'AK1');

$claims = A::verifyIdToken($token(), $jwks, 'com.ducatix.xsocial.web', 'NONCE');
check($claims === ['sub' => '001234.abcd', 'email' => 'dan@ducatix.com', 'email_verified' => true], 'valid token: sub, lower-cased email, verified');
check(throws(fn () => A::verifyIdToken($token(['nonce' => 'OTHER']), $jwks, 'com.ducatix.xsocial.web', 'NONCE')), 'refuses a replayed nonce');
check(throws(fn () => A::verifyIdToken($token(['aud' => 'com.peachyhq.touch.web']), $jwks, 'com.ducatix.xsocial.web', 'NONCE')), 'refuses another app\'s token');
check(throws(fn () => A::verifyIdToken($token(['iss' => 'https://evil.example']), $jwks, 'com.ducatix.xsocial.web', 'NONCE')), 'refuses a foreign issuer');
check(throws(fn () => A::verifyIdToken($token(['exp' => time() - 600]), $jwks, 'com.ducatix.xsocial.web', 'NONCE')), 'refuses an expired token');
$other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
openssl_pkey_export($other, $otherPem);
$forged = JWT::encode(['iss' => 'https://appleid.apple.com', 'aud' => 'com.ducatix.xsocial.web', 'exp' => time() + 600, 'sub' => 'x', 'nonce' => 'NONCE'], $otherPem, 'RS256', 'AK1');
check(throws(fn () => A::verifyIdToken($forged, $jwks, 'com.ducatix.xsocial.web', 'NONCE')), 'refuses a token not signed by Apple');
check(A::verifyIdToken($token(['email_verified' => false]), $jwks, 'com.ducatix.xsocial.web', 'NONCE')['email_verified'] === false, 'reports an unverified email as unverified');

// sessionBinding()
check(A::sessionBinding('abc') === A::sessionBinding('abc') && A::sessionBinding('abc') !== A::sessionBinding('abd'), 'ticket bound to the starting session');

echo "PASS {$checks} checks\n";
