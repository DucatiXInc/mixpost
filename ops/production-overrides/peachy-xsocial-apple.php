<?php

// X Social: Sign in with Apple (docs/customizations/xsocial-auth.md). Services ID
// com.ducatix.xsocial.web ("xSocial"), team M6YZ5DCAUV. The key is the team's shared Sign in with
// Apple key; the PEM is carried on one line with escaped newlines. Any value empty = no Apple button.
// The return URL is APP_URL + the Mixpost core path + /auth/apple/callback (XSocialAppleSignIn::settings).
return [
    'client_id' => env('XSOCIAL_APPLE_CLIENT_ID'),
    'team_id' => env('APPLE_TEAM_ID'),
    'key_id' => env('APPLE_KEY_ID'),
    'private_key' => env('APPLE_PRIVATE_KEY'),
];
