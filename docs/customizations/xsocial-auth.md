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
With `APP_NAME="X Social"`, the root redirects to the existing named sign-in
route under `MIXPOST_CORE_PATH`; the mounted Peachy landing page is available
under the previous app-name configuration.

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

The layout matches the Backlot Monitor sign-in: on desktop the wordmark,
tagline and the Ducati X lockup with "Backlot · Software for creators" sit
vertically centred beside the card; on phones the wordmark and tagline head
every auth page and the lockup closes it. The Ducati X lockup is live Anton text
with the flat Beam-X, per the After Dark design system.

The wordmark comes from the Annex X Social brand kit. The embedded Anton
and Barlow font subsets come from the supplied design export, with their SIL
Open Font Licenses alongside the assets.

## Bluesky during the hostname transition

Apply the `bluesky-client-transition-7.8.0.patch`,
`bluesky-rejected-authorization-7.8.0.patch`, and `bluesky-grant-client-7.8.0.patch`
files from `ops/production-patches` to the staged Pro package. A rejected authorization code returns an OAuth error to the
originating accounts page and keeps the previous grant available. Include the
registered `BlueskyOAuthClient.php` and `peachy-bluesky.php` files in the frozen
image. Rebase the patches against the exact upstream candidate before upgrading
Mixpost.

Set `MIXPOST_BLUESKY_CLIENT_ORIGIN=https://mixpost.peachyhq.com` and
`MIXPOST_BLUESKY_TRANSITION_ORIGIN=https://social.ducatix.com` in the app
environment. Use HTTPS origins with no trailing slash. The worker and browser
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
