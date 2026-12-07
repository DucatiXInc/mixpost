# Mixpost Pro Team 7.10.0 X migration rehearsal

December 7, 2026. The production baseline is Pro Team 7.8.0, image
`sha256:25c73300f26a32383915812cfd6ec0b0e26cde10891be41e95d73b7efd5f60f3`,
on PHP 8.5.12. The rehearsal starts from reviewed customization source at
`799007e39f70549d3cbb3f4e0bf84ac9da08af07`.

## Live preflight

- All eight X account records were authorized and had readable OAuth 1.0a
  token pairs. Eight signed X API v2 identity reads returned HTTP 200 and
  matched the X identity already stored for each account.
- The existing PeachyPost app in X Developer Console has an OAuth 2.0 Client
  ID and Client Secret. The secret stayed masked during the preflight.
- The existing X service form stores the OAuth 1.0a credentials under the
  same configuration keys that 7.10.0 uses for OAuth 2.0. Stage the new
  credentials privately for the rehearsal and maintenance window. Saving
  them on the running 7.8.0 service would replace the credentials it uses
  to sign requests.

## Exact upstream package

The licensed package resolved to `inovector/mixpost-pro-team` 7.10.0 at
`5983271c54a9f5a36c89a4b12b90fd3bcd097c3e`. The isolated lock SHA-256 is
`f675a385a82ab1d5c9fb70659d92e0ccfe8f5e12f1ae300c0218873bbadbd06f`.
The vendor base used on the first attempt carried PHP 8.3.35, which could
not satisfy the already-locked Symfony dependencies. Resolution succeeded
under the current production PHP 8.5.12 runtime without relaxing the lock
for unrelated packages.

Composer changed the Pro Team package, removed the old Twitter OAuth client
and its CA bundle, and added `inovector/xoauth` 0.2.0.

## Isolated database rehearsal

A fresh consistent production database dump restored all 96 tables into
separate MySQL and Redis containers on an internal-only Docker network.
The disposable app ran the exact licensed 7.10.0 package on PHP 8.5.12 with
the worker and scheduler stopped. Both the standard migration and
`mixpost:upgrade-database` completed with no pending migrations. The same
checker verified the signed `BIGINT NOT NULL` contract and all 91 accepted
Facebook Insights values on production, the restored database, and the restored
database after the migration commands.

The vendor command sent each of the eight restored legacy token pairs to the
simulated X token endpoint using the configured test OAuth 2.0 app credential.
It saved eight encrypted OAuth 2.0 pairs with the simulated read, write,
media, and refresh scopes. All eight simulated v2 identity reads matched the
original account IDs. A repeat exchange made zero token requests, and a
simulated refresh persisted the replacement pair and used it for a simulated
v2 text post. The account IDs, workspace ownership, and other account fields
were preserved.

The failure case simulated one rejected grant and one transient error. The
rejected grant marked its account unauthorized. The transient error retained
the active legacy grant. A retry skipped the six completed accounts and
converted the other two once the simulated responses recovered. The account
previously marked unauthorized kept its unauthorized flag even after the
exchange succeeded. Verify both token format and authorization status during
acceptance.

Private logs are under `/root/mixpost/backups/v710-x-token-rehearsal-fT1j24Nv/`.
The live checks used legacy identity reads. The token exchange, refresh and
publishing calls used simulated responses. Production is still on 7.8.0.

## Live exchange acceptance

The vendor command `mixpost:x-exchange-tokens` processes all stored legacy
X grants and takes a cache lock. Its exit code alone is insufficient for
acceptance because accounts sent to **Need reconnect** can still yield a
successful exit. Verify zero reconnects, zero failures, the expected X
identity, the persisted token pair and its scopes, and refresh after rotation.
X token exchange can replace a live OAuth 2.0 grant for the same X user and
app even when the Mixpost database is an isolated restore. A live canary
needs explicit scope and a secure place to retain the new pair.

The live exchange gate passed for one account before cutover. See the
[production release record](current-production-release.md#december-7-mixpost-pro-7100-and-x-oauth-20)
for the eight-account exchange and final acceptance.

## Approved customization decisions

Dan approved combining the upstream changes with the existing protections.

| Area | Upstream 7.10.0 | Disposition and proof |
| --- | --- | --- |
| X publishing and analytics | Replaces the OAuth 1.0a SDK and removes the v1.1 publish path. Changes the provider resource and post import traits. | Port our media recovery and read-cost controls onto the new OAuth 2.0 client and v2 media endpoints. Keep publishing retries, staged media, the timeline cost guard, custom analytics cadence, and daily inbox sync. Run the exact media, analytics, and publishing recovery gates after the port. |
| Instagram media | Sends alt text only for images. The vendor changed the resource trait that our publish recovery mounts override. | Merge the alt-text fix with current recovery behavior. Verify a Reel without video alt text, carousel/image alt text, and recovery after a provider failure. |
| Bluesky video, link previews, and authorization | Uses the video service and publishes the actual aspect ratio. Adds logging when refresh is refused. Changes the same publishing and OAuth traits used by our patches. | Use the vendor video flow while keeping link-preview fallback, mention and partial-thread handling, rejected-authorization UX, and the retained OAuth client for existing grants. Require the Bluesky publishing and credential-transition gates. |

## Frozen candidate

The runtime sources are in [draft PR #57](https://github.com/DucatiXInc/mixpost/pull/57)
at `bc887d4762f33d464522f5d5ab4e440bef6a0352`. All eight hosted checks passed.
The immutable image
`sha256:1ede5ad40ea4d4684fa27ebc604fe72c89aede08fbd428dab03947c5dbf00d23`
passed all 230 frozen checks, matched 73 registered sources and the startup
wrapper, and fingerprinted 53 protected mount locations. The exact image and
staged mounts passed the startup guard. The first build's Bluesky OAuth source
was unreadable to the app user. The rebuilt image corrected the file mode and
passed a fresh, full validator run.

The inert candidate passed all 39 regression suites on the isolated restored
production database, simulated exchange and refresh for the eight grants,
health and login, and byte-for-byte readback of the served JavaScript
entrypoint. The OAuth 2.0
transport fixture used the real v2 endpoints through simulated HTTP for two
media chunks, a failed status read, restart-safe polling and one text-and-video
post. Instagram kept image alt text and omitted it for standalone videos and
Reels. Bluesky resumed one video job and preserved the portrait dimensions and
alt text.

## Live X canary on December 7, 2026

Before rotation, the frozen candidate received HTTP 503 on the initial
exchange and both retries, and received no OAuth 2.0 grant. The current
OAuth 1.0a grant passed a fresh X identity check afterward.

After the PeachyPost Client Secret was rotated, the frozen candidate exchanged
the existing `@ducaticollabs` grant without an interactive sign-in. The
result matched the expected X identity and had the post, media, user and
offline access scopes checked by the canary. X rotated the refresh token
and the new pair again matched the expected identity. The final pair was
encrypted and verified by read-back on the host.

The exchanged pair lacked `dm.read`. The application inbox stores X public
comments and mentions, and the scheduled import calls X recent search.
A bounded live search using the refreshed token returned HTTP 200 and 10
matches. The test did not exercise private DMs or publish a post.

Production health passed on 7.8.0, and the current OAuth 1.0a grant passed
the post-test identity check. The canary did not write to the production
database. X Console showed a 24-hour expiration window for the old
client secret.

## Sources

- [Mixpost Pro releases](https://mixpost.app/releases/pro)
- [X OAuth 1.0a token exchange](https://docs.x.com/fundamentals/authentication/oauth-2-0/oauth-1-0a-token-exchange)
