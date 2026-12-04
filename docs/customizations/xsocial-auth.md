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

The wordmark and mark come from the Annex X Social brand kit. The embedded Anton
and Barlow font subsets come from the supplied design export, with their SIL
Open Font Licenses alongside the assets.
