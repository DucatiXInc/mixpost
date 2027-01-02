# X Social sign-in

The customization replaces the three Mixpost Pro Inertia pages for sign-in,
requesting a password-reset email, and setting a new password from the emailed
link. The package continues to own auth routes and controllers, the OIDC
redirect and callback, existing-user checks, throttling, password hashing,
two-factor login, sessions and reset tokens. Password sign-in accepts email.
The Google option and password form follow the existing SSO settings. The
reset request uses the same confirmation for known and unknown addresses.

In a disposable Pro build checkout, run
`python3 ops/scripts/stage-pro-xsocial-auth.py /path/to/mixpost-pro-team` from
the reviewed customization checkout. Then build the full frontend using the
candidate's committed npm lock and publish it into the staged application.
Keep the staged package sources with the compiled assets in the frozen image.
The release validator checks the registered auth sources and the byte-for-byte
frontend rebuild. Deploy the reviewed `web.php` mount with the candidate.
With `APP_NAME="X Social"` and Mixpost at the root (no `MIXPOST_CORE_PATH`),
`/` renders the sign-in landing for signed-out visitors (route
`mixpost.home`) instead of redirecting to `/login`; signed-in users pass
Mixpost's `Authenticate` middleware and land on their workspace as before. Under
a `MIXPOST_CORE_PATH`, the root still redirects to the named sign-in route, and
the mounted Peachy landing page is available under the previous app-name
configuration.

Verify both entry points and the desktop and mobile designs on the candidate.
Exercise disabled password sign-in, field errors, password sign-in and remember
me, return to the originally requested URL, and two-factor login where enabled.
Use local mail and an isolated existing user to check the full recovery flow,
including the generic response for an unknown email, reset-link hostname,
expired/used token behavior, and sign-in with the changed password. Test OIDC
against a local provider during rehearsal, then verify a fresh real Google
callback on the approved hostname before accepting the cutover.

Roll back with the prior frozen image, route mount and app-name configuration.
No database schema or provider setting changes are part of this customization.
Require the same browser and auth-flow checks for an upstream replacement.

The layout is the shared Backlot sign-in frame (Monitor's sign-in is the
reference). On phones every auth page, recovery included, opens with the
wordmark and tagline and closes with the Ducati X endorsement; the recovery back
link carries no mark. The Ducati X logo (`ducati-x.svg`) is the xTap identity
kit's logo for dark grounds.

The sign-in page is also X Social's signed-out home page (the "Social-Home"
board on the Backlot design canvas, Dec 5, 2026): `Layout.vue` adds the intro
under the tagline and renders `Landing.vue` below the frame when the Inertia
page is `Login`; forgot and reset password keep the plain frame. On the home
page the frame carries `xs-auth--home` (Dec 6, 2026): from 761px it sits in the
landing's page column and stops short of the window's foot, so the first
section's heading shows under the sign-in (see `auth.css`). The landing's
styles are `landing.css`, scoped under `.lp`; its Request access buttons go to
the www.ducatix.com/backlot form with xSocial ticked. X Social's product colour
is hot pink (`--xs-pink`, on the X, the tagline and the primary button); cyan
stays the shared colour for links and focus. The Backlot app wordmarks
(`x*-wordmark.svg`, beside the other assets) are the Backlot brand-kit SVGs.
Keep overlay files in `xsocial/` itself: the frozen build copies each one with
`COPY --chmod=0644`, which gives any new folder that mode too, so files in a
subfolder are unreadable in the image and final acceptance fails (Dec 5).

The original wordmark comes from the Annex X Social brand kit. The embedded Anton
and Barlow font subsets come from the supplied design export, with their SIL
Open Font Licenses alongside the assets.

## Sign in with Apple

**Paused since December 30, 2026 (Dan), with every other Backlot app.** The
mounted `AppServiceProvider.php` blanks the client ID unless
`APPLE_SIGN_IN_ENABLED=true`, so there is no button and the start route sends
people back to sign-in. The routes, the image-baked files, the key and linked
identities stay. To resume, register `social.backlotx.com` with Apple, then
set the variable through the reviewed configuration change procedure.

"Continue with Apple" sits under the Google option on the sign-in page. Mixpost
Pro's OIDC manager runs exactly one provider (Google), so Apple is a separate,
X Social-owned path: `XSocialAppleSignIn.php` (baked into the frozen image as
`app/Http/Controllers/XSocialAppleSignIn.php`) and its config
`peachy-xsocial-apple.php`, booted from the mounted `AppServiceProvider.php`
behind a `class_exists` guard so the provider still boots on an older image.

It signs in **existing users only**: a linked Apple identity
(`mixpost_user_identities`, provider `apple`), else a user whose email matches
Apple's verified email, which is then linked. It never creates a user, so an
Apple "Hide My Email" relay address is refused unless that identity was linked
before. Like the Google callback it logs in with remember-me and does not ask
for a second factor.

The redirect and completion routes use the Mixpost core path. The return route
uses the callback prefix.

- `GET auth/apple/redirect` (web, guest): single-use state + nonce in the cache,
  bound to the browser's session; redirects to Apple with `response_mode=form_post`.
- `POST auth/apple/callback`, **no middleware**: Apple's form_post is a
  cross-site POST, so the Lax session cookie is absent. Starting a session there
  would overwrite the browser's own session cookie, and CSRF would reject it.
  It pulls the state, exchanges the code (client secret = ES256 JWT minted from
  the key, 180-day maximum), verifies the ID token against Apple's published
  keys (issuer, audience, expiry, nonce), and 303-redirects with a single-use
  ticket.
- `GET auth/apple/complete` (web): a same-site top-level GET, so the browser's
  session arrives; the ticket is honoured only by the session that started the
  sign-in.

Apple configuration from before the December 30 move (Apple Developer, team `M6YZ5DCAUV`): Services ID
`com.ducatix.xsocial.web` ("xSocial"), primary App ID
`com.peachyhq.touch`, domain `social.ducatix.com`, return URL
`https://social.ducatix.com/mixpost/auth/apple/callback`. Environment:
`XSOCIAL_APPLE_CLIENT_ID=com.ducatix.xsocial.web` plus the team's shared Sign
in with Apple key `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` (PEM on
one line, escaped newlines; the same key xMonitor, xBooking and xTap use). Any
value empty = no Apple button.

Checks, in the candidate runtime (no PHPUnit there):
`tests/XSocialAppleSignInTest.php` (19 checks: authorize URL, client-secret
signature, ID-token issuer/audience/expiry/nonce/forgery refusals) and
`tests/XSocialAppleRoutesTest.php` (callback has no middleware, redirect and
complete run in the web session, the shared start URL appears only when
configured, all three routes survive `route:cache`). After cutover, sign in
with a real Apple ID on `social.backlotx.com` for an existing user, and confirm
an unknown Apple ID is refused with the invite message.

## Root dashboard URLs

Apply `xsocial-root-paths-7.8.0.patch` to the exact Pro source before freezing
the image. The patch also applies to pristine Pro 7.10.0. When updating an
existing frozen image, verify every patched file because selected PHP helpers
can survive a vendor replacement while route or configuration files revert.
The production settings are
`MIXPOST_CORE_PATH=""`, `MIXPOST_CALLBACK_PATH=mixpost`, and
`MIXPOST_INTEGRATION_PATH=mixpost`. The Google and Apple return routes use
the callback prefix. API, MCP, OAuth token endpoints, OAuth discovery and the
OAuth issuer use the integration prefix. Existing provider registrations,
tokens and service URLs can continue to use their registered paths. The
authorization page and dashboard use the browser paths. Static assets retain
`/vendor/mixpost/`.

On the canonical host, old GET and HEAD browser links with a valid destination
redirect to the matching route, including the original query string. The
callback routes and existing machine endpoints have their own handlers.

Run `tests/XSocialRootPathsTest.php` inside the exact candidate after building
the route cache. Rehearse against restored MySQL with isolated providers and
verify fresh Google and Apple sign-in, a workspace bookmark, password reset,
social and webhook routing, API authorization, MCP discovery and the existing
health route. This deployment changes the effective Compose environment and
uses the reviewed playbook configuration change procedure. Keep both Compose
files, the existing release guard, and the baseline image and route mount for
rollback. Restore them together without replacing live database writes.

## Bluesky during the hostname transition

Apply the `bluesky-client-transition-7.8.0.patch`,
`bluesky-rejected-authorization-7.8.0.patch`, and `bluesky-grant-client-7.8.0.patch`
files from `ops/production-patches` to the staged Pro package. A rejected authorization code returns an OAuth error to the
originating accounts page and keeps the previous grant available. Include the
registered `BlueskyOAuthClient.php` and `peachy-bluesky.php` files in the frozen
image. Rebase the patches against the exact upstream candidate before upgrading
Mixpost.

Since December 30, 2026, production sets
`MIXPOST_BLUESKY_CLIENT_ORIGIN=https://social.ducatix.com`, because the connected
accounts were authorized there, and
`MIXPOST_BLUESKY_TRANSITION_ORIGIN=https://social.backlotx.com`. Use HTTPS origins with no trailing slash. The worker and browser
flows use the existing Bluesky client ID and signing key. Both metadata
documents advertise both redirect URIs. The request hostname determines where
the browser finishes OAuth, preserving the originating session.

During the account move, pause publishing and background refresh. Keep the
existing origin settings and enable `MIXPOST_BLUESKY_AUTHORIZE_WITH_TRANSITION_CLIENT=true`
so new authorizations use the transition origin. Mixpost records the issuing
client with each new grant. Existing grants without an issuer use the primary
origin. Reauthorize in each existing workspace connection, check the original
account IDs and post assignments, and verify live rotating-token refresh before
resuming publishing. If Bluesky rejects a code from before the switch, start
the authorization again. Keep the previous grants in a private recovery
checkpoint so a failed migration can restore them without rewinding posts.

Keep the old metadata, JWKS and callback paths directly reachable on the old
hostname. Run the frozen release validator and verify a normal scheduled
refresh for the existing grants. The isolated test uses a simulated provider
and verifies the real token request, client assertion, and DPoP signature.
For rollback to a release predating this patch, restore both the old canonical
URL and the previous environment with the pin variables unset. Keep the old
hostname and signing key until all affected grants have been reauthorized
under a successor client ID.
