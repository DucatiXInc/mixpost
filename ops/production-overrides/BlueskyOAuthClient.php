<?php

namespace Inovector\Mixpost\SocialProviders\Bluesky;

class OAuthClient
{
    public static function id(): string
    {
        if (config('peachy-bluesky.authorize_with_transition_client') && $clientId = self::configuredId('transition_origin')) {
            return $clientId;
        }

        return self::configuredId('client_origin') ?? route('mixpost.blueskyOauth.clientMeta');
    }

    public static function idForGrant(array $grant, string $defaultClientId): string
    {
        $primaryId = self::configuredId('client_origin') ?? $defaultClientId;
        $clientId = $grant['oauth_client_id'] ?? $primaryId;

        if (! in_array($clientId, [$primaryId, self::configuredId('transition_origin')], true)) {
            throw new \UnexpectedValueException('The stored Bluesky grant belongs to an unconfigured OAuth client.');
        }

        return $clientId;
    }

    public static function metadataRedirects(string $clientId): array
    {
        $callbackParams = ['provider' => 'bluesky'];
        $redirects = [route('mixpost.callbackSocialProvider', $callbackParams)];
        $clientOrigin = config('peachy-bluesky.client_origin');
        $transitionOrigin = config('peachy-bluesky.transition_origin');
        $metadataPath = route('mixpost.blueskyOauth.clientMeta', [], false);

        if ($clientOrigin && $transitionOrigin
            && in_array($clientId, [$clientOrigin.$metadataPath, $transitionOrigin.$metadataPath], true)) {
            $callbackPath = route('mixpost.callbackSocialProvider', $callbackParams, false);
            $redirects[] = $clientOrigin.$callbackPath;
            $redirects[] = $transitionOrigin.$callbackPath;
        }

        return array_values(array_unique($redirects));
    }

    public static function metadataHome(string $clientId): string
    {
        $metadataPath = route('mixpost.blueskyOauth.clientMeta', [], false);

        foreach (['client_origin', 'transition_origin'] as $setting) {
            $origin = config("peachy-bluesky.$setting");

            if ($origin && $clientId === $origin.$metadataPath) {
                return $origin;
            }
        }

        return config('app.url');
    }

    private static function configuredId(string $setting): ?string
    {
        $origin = config("peachy-bluesky.$setting");

        return $origin ? $origin.route('mixpost.blueskyOauth.clientMeta', [], false) : null;
    }
}
