# Current production release

## Since the 7.11.5 release

The Pro image below is still the one in production. What changed around it:

- **December 16, 2026:** production moved from Hetzner to Google Cloud Iowa.
  Media followed on December 19. The Hetzner app is retired, so the paths under
  `/root/mixpost` below are history.
- **December 30, 2026:** the app's address became `social.backlotx.com`. Page
  visits to `social.ducatix.com` and `mixpost.peachyhq.com` forward there.
  Callbacks, webhooks, the API and the Bluesky documents on `social.ducatix.com`
  still answer and must keep answering.
- **December 30, 2026:** mail is sent as `social@backlotx.com` through the
  Google Workspace relay without a password.
- **December 30, 2026:** [PR #77](https://github.com/DucatiXInc/mixpost/pull/77)
  counts each page once in Google Analytics and keeps private addresses out of
  it. [PR #78](https://github.com/DucatiXInc/mixpost/pull/78) pauses Apple
  sign-in. Page counts from before this release are too high.

## December 12 Mixpost Pro 7.11.5

Mixpost Pro Team 7.11.5 reopened at **9:36 a.m. PST on December 12, 2026**.
The final checker passed 39 checks, and the checkpoint wrapper returned
`state: accepted` at **9:58 a.m. PST**.

| Item | Verified value |
| --- | --- |
| Licensed package source | `e54f772705e411bc0db8b70aaee6ea10772dc207` |
| Composer lock SHA-256 | `56f113a72b9a911a180c6853b795302aa98ba9a4a9e0bbb2d1ae7b8ae5d103d2` |
| Frozen image | `peachy/mixpost-pro:7.11.5-ba21dab-20261212` |
| Immutable image ID | `sha256:dffb3ec1ea7071f755ea81a44af0899cd750b527890eaec3695c1105784af40e` |
| Runtime source | `ba21dab43ed66eb585e5fa06bf4f13b5610fa052`, [PR #61](https://github.com/DucatiXInc/mixpost/pull/61) |
| Hosted CI for the runtime source | [PHP and Laravel matrix](https://github.com/DucatiXInc/mixpost/actions/runs/49004840469) and [release guard](https://github.com/DucatiXInc/mixpost/actions/runs/49006495204) passed. The runtime commit predates maintenance. The PR opened during cutover. |
| Exact rollback image | `peachy/mixpost-pro:7.10.0-041405e-20261207-canonical`, `sha256:b1eb0f5b8c46ae3a79ef5317b33e7a3fdbab2e2e9445867a669620cb784ccf29` |
| Checkpoint and recovery evidence | `/root/mixpost/backups/v7115-upgrade-20261212.TSsmTZAv/` |

The frozen image passed 230 checks, matched the 73 registered overrides and
startup guard, and rebuilt the same frontend bytes. The isolated restore
passed 39 regression suites and a separate PDF and damaged-image check.
The migrations added post approvals and Inbox tracking and widened the two
Facebook post-insights value fields to signed BIGINT. The guarded app-only
cutover preserved MySQL, Redis, both Compose layers, all 53 mount locations,
the existing business data across 92 tables, and all 91 repaired daily
Facebook values. The drained backup restored all 96 prior tables with the
exact 7.10.0 image and passing startup guard. Follow `cutover/ROLLBACK.txt`
and reconcile later writes before using that backup.

The origin served all 345 expected assets. Health, login, the Google callback
redirect, Horizon, and the Story capture, TTB, approvals, and X reply schedules
passed. Both controlled storage probes verified bytes and cleanup. Chrome
opened the authenticated Media Library and Engagement Inbox. A synthetic 12 MiB
upload interrupted during chunk transfer resumed the same session after Retry,
returned HTTP 201, and played at 640 × 360 from cloud storage. Both synthetic
media rows, their stored object versions and all test upload sessions were
removed.

The image sets `MIXPOST_META_INSTAGRAM_COMMENT_LIKES=false` while the new
`instagram_manage_engagement` permission awaits approval. The live OAuth scope
checks covered ordinary and opt-in Facebook-linked Instagram, Facebook Page,
and Instagram Login. The provider Inbox allowlist retains its default.
After cutover, the scheduled Reporting sync read fresh Facebook metrics and
history. The [approved rebase decisions](mixpost-v7-11-5-upgrade-review.md)
record how the release preserves the production behavior.

## December 7 Mixpost Pro 7.10.0 and X OAuth 2.0

Mixpost Pro Team 7.10.0 reopened at **1:05 p.m. PST on December 7, 2026**.
All eight existing X accounts exchanged their OAuth 1.0a grants for OAuth
2.0 without signing in again. Live read-back before and after reopening
confirmed eight matching X identities and eight stored refresh tokens with
the required user, post, and media scopes. The exchange reported zero failures
and zero reconnects.

| Item | Verified value |
| --- | --- |
| Licensed package source | `5983271c54a9f5a36c89a4b12b90fd3bcd097c3e` |
| Composer lock SHA-256 | `f675a385a82ab1d5c9fb70659d92e0ccfe8f5e12f1ae300c0218873bbadbd06f` |
| Frozen image | `peachy/mixpost-pro:7.10.0-041405e-20261207-canonical` |
| Immutable image ID | `sha256:b1eb0f5b8c46ae3a79ef5317b33e7a3fdbab2e2e9445867a669620cb784ccf29` |
| Runtime source | `041405e7403880a9eb4c8956a59873fb72a2b178` |
| Source and hosted CI | [PR #57](https://github.com/DucatiXInc/mixpost/pull/57). All eight hosted checks passed for the runtime source. |
| Rollback image | `peachy/mixpost-pro:7.8.0-95eed81-202612072018` |
| Exact rollback image ID | `sha256:da6e42bd874da548091f1a3bc106fa197130457ac39052e6006d135f74cdcf3a` |
| Checkpoint | `/root/mixpost/backups/v710-production-20261207.UaGd3WwF/` |

The exact image passed 230 frozen checks and matched all 73 registered runtime
sources and the startup wrapper. The isolated database passed 39 regression
suites, eight simulated exchanges, the transient-failure and reconnect-handling
fixtures, and the preserved Google callback and API/MCP path checks. The app-only
cutover preserved 53 mount locations, both Compose files, MySQL, Redis, and the
database schema. Business data matched before and after the application migrations.

The final checker matched all 341 served assets and passed both live storage
probes. In authenticated Chrome, a synthetic video upload interrupted at 60%
resumed the same chunk session, completed with HTTP 201, and played from cloud
storage. The fixture, its session, and all three stored objects and their
versions were removed. Google’s existing callback and the daily X reply timer
were verified. The checkpoint wrapper recorded `state: accepted` at **1:07 p.m.
PST**. The acceptance checks did not publish a social post.

The drained backup includes the complete SQL dump and the encrypted pre-upgrade
X account and service rows. Before any rollback after reopening, reconcile
later queue work and database changes. Preserve the previous exact image,
matching binds and passing gate with the recovery checkpoint.

## December 7 X Social Google sign-in fix

Mixpost Pro Team 7.8.0 reopened at **12:26 p.m. PST on December 7, 2026**.
The X Social landing now registers the root URL as `mixpost.home` again.
This restores the route the sign-in page uses to render and the Google
callback uses to send users to their workspace.

| Item | Verified value |
| --- | --- |
| Frozen image | `peachy/mixpost-pro:7.8.0-95eed81-202612072018` |
| Immutable image ID | `sha256:da6e42bd874da548091f1a3bc106fa197130457ac39052e6006d135f74cdcf3a` |
| Runtime source | `95eed81723225bf61d59c68ecb0c0627869bc2fa` |
| Source PR | [PR #58](https://github.com/DucatiXInc/mixpost/pull/58) |
| Hosted CI | [Release guard](https://github.com/DucatiXInc/mixpost/actions/runs/47909526075), [asset build](https://github.com/DucatiXInc/mixpost/actions/runs/47909525932), and [test matrix](https://github.com/DucatiXInc/mixpost/actions/runs/47909526069) passed. |
| Rollback image | `peachy/mixpost-pro:7.8.0-61a217e-inbox-next-check` |
| Checkpoint and evidence | `/root/mixpost/backups/xsocial-google-20261207T201834Z-95eed81/` |

At **12:28 p.m. PST**, a fresh Google sign-in passed in Chrome. Signing out
returned the browser to `/login`. From there, **Continue with Google** opened
the Google account chooser. Selecting the Ducati X Google account loaded the
authenticated workspace dashboard at `/<workspace-id>/dashboard`. The browser
evidence is recorded in `evidence/fresh-google-browser.json` under the checkpoint.

The exact image passed 230 frozen release checks. The restored-database
rehearsal completed a signed OIDC login and loaded the authenticated dashboard.
The app-only cutover preserved both Compose layers, all 53 mounts, the MySQL
and Redis containers, and the database schema. The final checker verified
341 served assets, both live storage probes, and a full restore of the
96-table rollback checkpoint. The checkpoint wrapper recorded
`state: accepted` at **12:35 p.m. PST**.

## December 6 daily X Inbox sync display

Mixpost Pro Team 7.8.0 reopened at **11:48 a.m. PST on December 6, 2026**.
The Engagement Inbox now shows the next scheduled X sync. The host timer
runs once daily at **3:20 a.m. Pacific**.

| Item | Verified value |
| --- | --- |
| Frozen image | `peachy/mixpost-pro:7.8.0-61a217e-inbox-next-check` |
| Immutable image ID | `sha256:25c73300f26a32383915812cfd6ec0b0e26cde10891be41e95d73b7efd5f60f3` |
| Runtime source | `61a217e473734fcef48197bac86a03471ecd49ca` |
| Source PR | [PR #55](https://github.com/DucatiXInc/mixpost/pull/55) |
| Hosted CI | [Release guard](https://github.com/DucatiXInc/mixpost/actions/runs/47691747275), [asset build](https://github.com/DucatiXInc/mixpost/actions/runs/47691747320), and [test matrix](https://github.com/DucatiXInc/mixpost/actions/runs/47691747443) passed. |
| Rollback image | `peachy/mixpost-pro:7.8.0-c89ac29-202612061821` |
| Checkpoint | `/root/mixpost/backups/inbox-next-check-20261206T193015Z-61a217e/` |

The exact image passed 230 frozen release checks and matched all 73 registered
overrides and the startup wrapper. The rehearsal preserved all 96 table
definitions and existing business rows. The app-only cutover preserved both
Compose layers, 53 mounts, and the existing MySQL and Redis containers.
The final production checker verified 341 served assets, both storage probes,
and a full restore of the rollback checkpoint. The checkpoint wrapper recorded
`state: accepted` at **11:54 a.m. PST**.

In authenticated Chrome, the Channels popover showed **Every 1d** and
**next Mon, 3:20 AM PST** for X. The production timer reported the same next run.

## December 5 X Social root URLs

Mixpost Pro Team 7.8.0 reopened at **6:06 p.m. PST on December 5, 2026**.
Sign-in now lives at [social.ducatix.com/login](https://social.ducatix.com/login),
and workspace pages use root-level URLs. Old browser links
redirect to their corresponding page. The registered provider return routes,
webhooks, API, MCP, OAuth issuer and static asset paths retain their existing URLs.

| Item | Verified value |
| --- | --- |
| Frozen image | `peachy/mixpost-pro:7.8.0-xsocial-root-path-24466e8` |
| Immutable image ID | `sha256:a0d49f2dc97a49c2a80befc65cf0d495bdba3fdda9a730fd73c0b470c21a374d` |
| Runtime customization source | `24466e8b687f39ba63b0d2253f3c973f139ba6c5` |
| Source PR | [PR #48](https://github.com/DucatiXInc/mixpost/pull/48) |
| Hosted CI | The release guard and all six PHP/Laravel combinations passed for the deployed source. |
| Rollback image | `peachy/mixpost-pro:7.8.0-06db312-202612060118` |
| Checkpoint and evidence | `/root/mixpost/backups/xsocial-root-path-rehearsal.Ozj4ts/` |

The exact image passed 230 frozen checks. The restored-data rehearsal completed
a signed OIDC login on the registered callback and reached a root workspace URL.
The app-only cutover preserved all 53 mounts, the existing MySQL and Redis
containers and the database schema. The final checker verified all 334 served
assets, both live storage recovery probes and a full read-back of the 96-table
database checkpoint. The operation recorded `state: accepted` at **6:13 p.m. PST**.

An authenticated Chrome session confirmed that an old workspace bookmark lands
at the root dashboard and that the Media Library opens at its new URL. After
signing out of X Social in Chrome, a fresh Google sign-in from `/login` completed
and landed on the authenticated workspace dashboard at `/<workspace-id>/dashboard`,
without the `/mixpost` prefix.
Apple sign-in was disabled in production and exercised with isolated fixtures.

The first cutover stopped when the replacement container lacked the parent
directory for saved upload sessions. The previous release was restored and
verified before retrying with the complete upload-session directory tree.
Use `ROLLBACK.txt` in the accepted checkpoint to restore the earlier image,
configuration and routes while preserving later database writes.

## December 4 X Social hostname cutover

Mixpost Pro Team 7.8.0 reopened at **10:22 a.m. PST on December 4, 2026**
with [social.ducatix.com](https://social.ducatix.com) as the canonical URL.
The old hostname still serves existing sessions, OAuth callbacks, incoming
webhooks, APIs, and the Bluesky client metadata and JWKS.

| Item | Verified value |
| --- | --- |
| Frozen image | `peachy/mixpost-pro:7.8.0-xsocial-bluesky-rehearsal` |
| Immutable image ID | `sha256:50abfc80025657f7eca36da33840873339917a341856e7bdaa42da1474e5e46d` |
| Runtime customization source | `bff3e9b` |
| Hosted CI | All six PHP/Laravel combinations and the release guard passed at `34a7eec`, which updates only the homepage test. |
| Source PR | [PR #38](https://github.com/DucatiXInc/mixpost/pull/38) |
| Rollback image | `peachy/mixpost-pro:7.8.0-51fe0e0-20261128` |
| Checkpoint and evidence | `/root/mixpost/backups/xsocial-cutover-20261204/` |

The frozen candidate passed 219 checks and 124 restored-database regression
checks. The app-only cutover preserved both Compose layers, 53 mount locations,
database schema, MySQL and Redis identities, and existing networks. The
license portal shows the active license bound to the new hostname.

Production verification covered both hosts, all 334 served assets, a fresh
Google sign-in, access to the Media Library, and both storage recovery probes.
The production X app is **PeachyPost** (32610375). It retained both callbacks
and accepted live OAuth 1.0a request-token calls for each. A live Bluesky refresh
persisted the rotated token using the old OAuth identity and existing DPoP key.
The full database checkpoint restored all 96 tables in network-isolated MySQL.
The final read-only verifier passed 52 checks and the checkpoint operation
recorded `state: accepted` at **10:32 a.m. PST**.

Use `ROLLBACK.txt` in the checkpoint for the prior environment, startup guard,
routes and image. Preserve current database writes when rolling back this
image and configuration change.

## November 28 Pro 7.8.0 update

Mixpost Pro Team **7.8.0** reopened at **11:28 a.m. PST on November 28, 2026**
(`2026-11-28T19:28:06Z`). The final read-only verifier passed **49 checks**
and the checkpoint operation recorded `state: accepted` at **11:34 a.m. PST**.

| Item | Verified value |
| --- | --- |
| Licensed package source | `ee0d791ace0d1cc862418d71d27aa656ccbfbdc6` |
| Composer lock SHA-256 | `899e415a906dc8e199f362417a372d970ef6f50271fc2c07afe00e69df58e9fc` |
| Frozen image | `peachy/mixpost-pro:7.8.0-51fe0e0-20261128` |
| Immutable image ID | `sha256:8ddf672a447b4289a8c3ee7005fad2cb2d3fa49579f4dd71ef9cac3a8538dc07` |
| Runtime source commit | `51fe0e0958d5dd6e06000247014f6df39137b788` |
| Rehearsal fixture commit | `9575ac7` |
| Rollback image | `peachy/mixpost-pro:7.7.0-94cac98-x-image-storage-20261121` |
| Rollback image ID | `sha256:24aeab2e7ab81b5b03e89a768b500d76a45013d4fba077bd9daa1b064578df2c` |
| Checkpoint and evidence | `/root/mixpost/backups/v780-update-20261128/` |
| Deployment receipt | `/root/mixpost/deployment-receipts/v780-update-20261128.json` |

- The 208 frozen checks verified all 69 registered sources and the startup
  wrapper. Vite 8.2.6 and Rolldown 1.2.19 produced the byte-identical frontend
  after inconsistent output from the upstream build-tool lock. Scoped local
  checks passed. GitHub CI passed at the base main commit `1b9f087`. The two
  upgrade source bundles were retained with the checkpoint.
- The isolated candidate restored 96 tables and passed 39 regression suites
  and 21 scheduler checks with fake provider and mail transport. Schema and 92
  business-table fingerprints matched through initialization, fixture cleanup,
  and container replacement. The Facebook Insights importer round-tripped
  both tested 32-bit boundaries and preserved all 91 repaired dates.
- The app-only cutover preserved both Compose files, application environment,
  53 mounts, MySQL, Redis, volumes, networks, and the HTTP/1.1 upload experiment.
  The drained checkpoint and exact candidate and rollback images were
  checksummed. Both images were reload-verified.
- Live verification covered all 318 public assets, health, login, Horizon,
  storage probes, and the TTB Inbox and Story schedules. Annex's SELECT-only
  identity read 48 captured Story records. The signed-in browser rejected a
  510 MB video before any chunks transferred. A 12 MiB clip resumed after a
  simulated connection interruption in the same session, returned HTTP 201,
  and played from cloud storage. Its row, session, and all three stored object
  versions were removed and the media search confirmed cleanup.
- [PR #35](https://github.com/DucatiXInc/mixpost/pull/35) is live. Rehearsal
  verified scheduler addressing, Dan's copy and fallback, and deduplication.
  Google redirect and callback configuration passed with the existing
  authenticated browser session. A fresh Google login, a real collaborator
  rejection email, and a post-update provider publication were outside the
  observed acceptance evidence.

The report SHA-256 is
`ff1367ad3d2049348c4f452b6ed0ae1ed6fac45981b2266cbdc85f33b2211ee8`.
Use the matching `cutover/ROLLBACK.txt`, both reviewed Compose files, bind
snapshots, startup wrapper, and prior gate. The schema stayed the same.
Retain later data and provider IDs on a code rollback. The drained database
dump is for disaster recovery.

## November 21 X image-storage recovery update

Mixpost Pro **7.7.0** reopened at **9:54:42 a.m. CST on November 21, 2026**
(`2026-11-21T15:54:42Z`) with [PR #33](https://github.com/DucatiXInc/mixpost/pull/33).
The actual final read-only checker passed **41 checks** at **10:04:25 a.m. CST**
(`2026-11-21T16:04:25Z`), and the checkpoint operation wrapper recorded
`state: accepted`. The live release record has `acceptancePending: false`.

Managed X images now stage their original bytes through the configured storage
disk into a temporary local file. Failed or incomplete reads release that
destination for retries after 15 and 30 seconds, retaining completed X uploads
in the durable checkpoint. Successful recovery stays silent; exhaustion records
the storage error and retains terminal alerting. See
[X publishing media recovery](customizations/x-processing-recovery.md).

| Item | Verified value |
| --- | --- |
| Licensed package | Mixpost Pro Team `7.7.0` |
| Package source | `ad194735fe0cb48f15c1a1a2e4fb2822a4a81ce4` |
| Composer lock SHA-256 | `4d364ed2feeab2f37a3200b9fa99fdf308326a7052d542735d826eb2571573ce` |
| Frozen image | `peachy/mixpost-pro:7.7.0-94cac98-x-image-storage-20261121` |
| Immutable image ID | `sha256:24aeab2e7ab81b5b03e89a768b500d76a45013d4fba077bd9daa1b064578df2c` |
| Runtime customization source | `94cac987a7e53c296dbe323e89fad33f70e1d248` |
| Standalone fixture and rehearsal record | `5801207ff4951ad80e8a936d48e8fa5f072013c9` |
| Source merge | [PR #33](https://github.com/DucatiXInc/mixpost/pull/33), `57d34986e68824f8b3689bbe00857f794b2384a4` |
| App container | `mixpost-mixpost-1`, 53 mounts |
| Effective Compose files | `/root/mixpost/docker-compose.yml` and `/root/mixpost/docker-compose.dashboard-overrides.yml` |
| Host release record | `/root/mixpost/frozen-release.json` |
| Deployment evidence and rollback | `/root/mixpost/backups/x-image-storage-deploy-20261121/` |
| Accepted rehearsal | `/root/mixpost/backups/x-image-storage-rehearsal-94cac98-20261121/` |
| Previous image | `peachy/mixpost-pro:7.7.0-a57ca75-instagram-recovery-20261120` |
| Previous immutable ID | `sha256:7f6623f9a656bbb3a4e8918f1f79e19961743642dbecc7ae045ae38717e592d3` |

| Stage | Result |
| --- | --- |
| Source and CI | All three main workflows passed on merge `57d3498`: [frozen release guard](https://github.com/DucatiXInc/mixpost/actions/runs/44920662624), [asset build](https://github.com/DucatiXInc/mixpost/actions/runs/44920662584), and [PHP/Laravel tests](https://github.com/DucatiXInc/mixpost/actions/runs/44920662505). |
| Frozen candidate | The exact rehearsed image was promoted under the production tag. Fresh validation passed all 205 frozen checks, including 28 X media recovery cases, a byte-identical complete frontend rebuild, all 69 registered sources and the matching startup guard. |
| Isolated rehearsal | A fresh consistent dump restored all 96 tables into private MySQL/Redis/storage on an internal-only network. All 38 regression suites and 21 scheduler checks passed with fake provider transport and notifications. Guarded container replacement preserved stored bytes and business fingerprints; owned rehearsal resources were removed. |
| Cutover | Recreated only the app after draining workers and taking a fresh database/configuration checkpoint. Updated the X media trait and matching mounted guard. The guard passed before initialization, and the schema and all 92 business-table fingerprints matched before reopening. Both Compose files, all 53 mount locations, environment, credentials, networks, MySQL and Redis were preserved. |
| Production | All 41 final read-only checks passed, including the live source/asset fingerprints, all 318 served asset hashes, health/login, Horizon, cron, web/broadcast processes, signed BIGINT and all 91 accepted Facebook dates. |
| Storage verification | Both controlled storage probes ran as `www-data` and verified exact bytes and cleanup. The browser fixture's full 12 MiB original also matched its SHA-256 before cleanup. |
| Authenticated browser | The existing signed-in session survived replacement. A 12 MiB video interrupted at an observed 30% resumed in the same chunk session, completed with HTTP 201 and played from HTTPS cloud storage at 640×360. Its media row, session, three objects and all three object versions were removed, with cleanup confirmed in the UI. Browser network conditions were restored. |
| Google sign-in | Existing-user provisioning, Google configuration and the authorization redirect/callback passed. A fresh end-to-end Google login was not performed. |
| Final acceptance | `accepted-report.json` passed through the actual checkpoint operation wrapper with `state: accepted`; registration completed. The live release record and `/root/mixpost/deployment-receipts/x-image-storage-deploy-20261121.json` record this acceptance. |

During browser-fixture cleanup, the storage adapter's initial streamed read
stalled and returned `null`; cleanup stopped before mutations. A bounded S3
`GetObject` read (10-second connection timeout, 60-second request timeout, no SDK
retries) then verified all original bytes and their SHA-256 before removing the
owned fixture. Global storage configuration was unchanged. This was verification
helper recovery; it does not demonstrate a live X publication or recovery email.

No live social test post or email was sent. X publication, a naturally occurring
X storage-recovery outcome, and recovery-email receipt were not witnessed during
acceptance. The next scheduled destination at acceptance was
`2026-11-22T07:15:00Z`; its later outcome is outside this release's acceptance
evidence. The frozen image lacks PHPUnit and PDO SQLite: the standalone health
and audience snapshot tests were unavailable, while actual health-route and
audience report/queue checks passed in the rehearsal.

### November 21 evidence and recovery

Private evidence in the deployment root includes `accepted-report.json`,
`validated/upload-gate.json`, `rehearsal-provenance.json`, `cutover/`, storage and
browser proofs, and `image-recovery-proof.json`. The acceptance report SHA-256 is
`af44d0378a3a3d8b19eb60d030f1d9ef9fcfeb8c098de0112379a114b0b8642d`.

Use this release's `cutover/ROLLBACK.txt` and `cutover/drained/` configuration,
override and gate snapshots. The schema stayed the same: retain the current
database, local upload state, later posts and provider IDs for a code rollback.
Restore the exact November 20 image together with its matching X trait, startup
wrapper, prior passing gate and both Compose files. The consistent drained dump
at `cutover/drained/database.sql` is for disaster recovery; never restore it over
later successful writes without reconciliation.

Both exact current and previous images were exported, checksummed and reload-tested
in `exact-current-and-previous-images.tar.gz`; its SHA-256 is
`87d50a54c4ef401e58483c0b7cea9b927081f97db8eabaa2cdda626bb24d85f6`.
Keep the current/previous recovery bundles, image archive and referenced tools
local under the [checkpoint storage policy](checkpoint-storage.md).

## November 20 grouped Instagram recovery update

Mixpost Pro **7.7.0** reopened with the grouped collaborator recovery fix at
9:28 a.m. CST on November 20, 2026 (`2026-11-20T15:28:00Z`). The package source
and Composer lock match the November 19 release. The update replaces the
image-baked Instagram recovery helper, with the same startup guard and 53 mounts.

| Item | Verified value |
| --- | --- |
| Frozen image | `peachy/mixpost-pro:7.7.0-a57ca75-instagram-recovery-20261120` |
| Immutable image ID | `sha256:7f6623f9a656bbb3a4e8918f1f79e19961743642dbecc7ae045ae38717e592d3` |
| Customization source | `a57ca751eb41bf5bea60d191f076903b75649585` |
| Source merge | [PR #31](https://github.com/DucatiXInc/mixpost/pull/31), `d073d55def3ddbe030407e4e6fb95cd284c85ee2` |
| Evidence and rollback | `/root/mixpost/backups/grouped-instagram-recovery-20261120/` |
| Previous immutable ID | `sha256:381309e428fbac64e4544744abc0e3e806e003cf724635cbaa3083980af388bc` |

| Stage | Result |
| --- | --- |
| Source and CI | The frozen guard, frontend build and PHP/Laravel workflows passed on the source merge. |
| Frozen candidate | All 195 checks passed, the rebuilt frontend matched the image assets, and all 69 registered sources matched the release gate. |
| Isolated rehearsal | All 38 suites and 21 scheduler checks passed. A simulated grouped Meta rejection verified a retry with only the named invites removed and both removals recorded. |
| Cutover | Recreated only the app. The schema, 92 business-table fingerprints, protected services, configuration and mounts passed verification. |
| Production | The exact grouped response matched the running recovery code. Health, login, workers and served assets passed. Both controlled storage probes verified exact bytes and cleanup. |
| Authenticated browser | Confirmed post #2400's published status. Resumed an interrupted 12 MiB upload in the same session, played the recovered clip and verified cleanup of its media row, session and three stored objects. |
| Final acceptance | The read-only checker passed 40 checks, including all 318 served asset hashes, and the checkpoint wrapper recorded `state: accepted` at `2026-11-20T15:31:07Z`. |

Use the release's `cutover/ROLLBACK.txt` and `cutover/drained/` snapshot with
the verified exact image archive. The drained dump is for disaster recovery.
Retain the live database and provider IDs for a code rollback because the schema
stayed the same.

## November 19 Pro 7.7.0 baseline

Mixpost Pro **7.7.0** reopened in production on November 19, 2026, at
10:57 PM CST (`2026-11-20T04:57:10Z`). The final read-only checker passed 38
checks at `2026-11-20T05:01:54Z` and the checkpoint wrapper recorded
`state: accepted`. Verify the running identity before the next upgrade.

| Item | Verified value |
| --- | --- |
| Licensed package | Mixpost Pro Team `7.7.0` |
| Package source | `ad194735fe0cb48f15c1a1a2e4fb2822a4a81ce4` |
| Composer lock SHA-256 | `4d364ed2feeab2f37a3200b9fa99fdf308326a7052d542735d826eb2571573ce` |
| Frozen image | `peachy/mixpost-pro:7.7.0-38bc7b8-rebuild-20261119` |
| Immutable image ID | `sha256:381309e428fbac64e4544744abc0e3e806e003cf724635cbaa3083980af388bc` |
| Customization source | `38bc7b839ffaeeb3ec1f17efa9bc52d2212f800b` |
| Source merge | [PR #29](https://github.com/DucatiXInc/mixpost/pull/29), `470489abb9f9f1032cd33f319756ae4a16f8159f` |
| Upgrade decision | [Playbook PR #28](https://github.com/DucatiXInc/mixpost/pull/28) |
| App container | `mixpost-mixpost-1`, 53 mounts |
| Effective Compose files | `/root/mixpost/docker-compose.yml` and `/root/mixpost/docker-compose.dashboard-overrides.yml` |
| Host release record | `/root/mixpost/frozen-release.json` |
| Recovery and evidence root | `/root/mixpost/backups/v770-rehearsal-20261119/` |
| Previous accepted release | [Pro 7.6.0 with durable X processing recovery](https://github.com/DucatiXInc/mixpost/pull/27) |
| Previous immutable ID | `sha256:9a23f7e6a418fdf94ca3b8765c3145029e2ba6ae11ad9cc7af631f084d50860b` |

## November 19 release evidence

| Stage | Result |
| --- | --- |
| Source and CI | PR #29 matched the rehearsed source. The frozen guard, frontend build and PHP/Laravel checks passed on the source merge. |
| Frozen image | 195 checks passed. The rebuilt frontend matched the exact image byte for byte and all 69 registered sources and the mounted guard matched the gate. |
| Isolated rehearsal | 96 tables restored. All 38 regression suites and 21 scheduler checks passed. REST and MCP returned the clearer format message. Simulated Meta and mail tests verified recovery, workspace recipients, duplicate suppression and retained terminal alerts. |
| Database | The schema and all 92 business-table fingerprints matched before reopening. Signed BIGINT and all 91 accepted Facebook dates were verified in production. |
| Cutover | Recreated only the app. Updated the mounted publishing finalizer and delivered the recovery and notification code in the image. Both Compose files, all 53 mount locations, the environment, credentials, networks, MySQL and Redis were preserved. |
| Production | Health, login, Horizon, cron and all 318 served asset hashes passed. Both storage probes verified exact bytes and cleanup. |
| Authenticated upload | Interrupted a 12 MiB video at 10%, resumed the same session, and played the recovered 640×360 video. Verified removal of the synthetic record, its session and all three cloud objects and their versions. |
| Google sign-in | Verified the login configuration, existing-user policy and Google redirect with the expected callback. The authenticated browser check used an existing session. |
| Final acceptance | The actual read-only checker passed 38 checks. The previous checkpoint's registration metadata was reconciled after verifying its acceptance hash and both recovery dumps. |

7.7.0 explains the username format at save time. When Instagram later publishes
after the automatic removal of a rejected collaborator, all users in the owning
workspace receive the removed handles and a link. See
[automatic publishing recovery](customizations/automatic-publishing-recovery.md).
The workspace email was verified in rehearsal. A live collaborator rejection
and inbox receipt had yet to occur at acceptance.

## November 19 recovery

Use `cutover/ROLLBACK.txt`, the drained backup and both Compose/override/gate
snapshots in the recovery root. Both exact images were exported, checksummed
and reload-tested. For a rollback to the previous 7.6.0 release, retain current
database contents and provider IDs and restore its exact image, matching bind
file and gate. The drained database is for disaster recovery. Preserve the
signed BIGINT and 91-date contract, public recovered files and later writes.
Follow [checkpoint storage](checkpoint-storage.md) for retention.
