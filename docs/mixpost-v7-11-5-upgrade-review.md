# Mixpost Pro Team 7.11.5 upgrade review

Production runs Pro Team 7.10.0 on the accepted December 7 frozen image.
Composer resolved 7.11.5 at `e54f772705e411bc0db8b70aaee6ea10772dc207`.
The lock SHA-256 is `56f113a72b9a911a180c6853b795302aa98ba9a4a9e0bbb2d1ae7b8ae5d103d2`.
A fresh 315,502,730-byte production dump restored to an internal-only MySQL
instance with separate Redis. The exact-candidate migration and runtime tests
passed. See the [accepted production release](current-production-release.md#december-12-mixpost-pro-7115).

The first full package comparison found 129 customized effective files, 530
upstream file changes and 24 direct overlaps. The current main branch also has
a reviewed X Social canonical tag and sitemap change in two production binds.
Carry the running route and sign-in behavior forward and include that change
only after its root route, redirects, and signed Google callback pass together.

Dan approved all dispositions below on December 12, 2026 under the
[upgrade playbook](mixpost-update-playbook.md#2-obtain-and-compare-the-target).
Release changes are documented in the
[Mixpost Pro changelog](https://mixpost.app/releases/pro).

| Area | Upstream and production behavior | Approved disposition and acceptance |
| --- | --- | --- |
| **Instagram OAuth and likes** | Upstream adds an environment-controlled scope and native reaction support. Production adds the scope only on explicit opt-in, uses separate reaction permissions/capability handling, and offers a separate Instagram media-deletion grant. The December 11 Meta review record does not list approval for `instagram_manage_engagement`. | Set `MIXPOST_META_INSTAGRAM_COMMENT_LIKES=false`, also enforcing it on the legacy opt-in path. Retain the separate deletion consent and existing grants. Keep both new allowlists unset. This temporarily disables Facebook-linked Instagram comment likes. Verify the outgoing Facebook and Instagram OAuth scopes for a regular user and an opt-in request, existing Inbox access, and the independent Instagram Login path. |
| **Inbox history and replies** | Upstream adds on-demand history, optimistic sends with Retry/Edit, parent-specific replies, replies to the post itself, provider-time ordering, multi-workspace webhook delivery and reply tracking. Production TTB reconciles deleted Instagram comments while retaining historical bodies, requires complete scans before marking absence, and restricts the reply and reaction targets in the UI and on the server. | Port the TTB safeguards into the new ingestion, thread, and broadcast flow. Keep post-level replies for supported threads, with TTB unavailable-only threads retaining their current behavior. Exercise deletion followed by reappearance, multi-workspace fan-out, preserving the target after a failed send, deduplication of optimistic replies, unavailable-only history, and the five-minute reconciliation schedule. |
| **Instagram comment import and reactions** | Upstream removes an unsupported commenter avatar field that can fail the entire request, changes reaction endpoints and adds new provider reaction types. Production has scoped availability, reaction and comment import checks for the two Instagram login paths. | Use the valid upstream comment fields and preserve usable cached author data, TTB reconciliation and unavailable-target rejection. Keep vendor reactions where already authorized. Verify the two Instagram login paths with mocked permissions, status codes and payloads. |
| **Meta publishing and recovery** | Upstream adds multiple Facebook and Instagram formats, new option arrays, nonblocking Instagram processing and clearer Meta response handling. Production verifies cloud delivery, prepares social videos, preserves publish checkpoints, skips empty extra items and retries only eligible Instagram collaborator failures. | Combine them. Persist each successful format and carry over the retry and notification contracts. Rehearse partial sends and restarts, collaborator fallback, failure responses including non-JSON, legacy scalar-format records, storage readiness and zero duplicate remote IDs. |
| **Post approvals, API and MCP** | Upstream adds approval alerts, member rules, an approval filter and MCP tools. Production filters empty version items, has a custom post deletion flow and reserves stable API, MCP, OAuth and callback prefixes. | Carry forward approvals and their scheduler event, keep the current rules for existing members, and retain the production route and content constraints. Verify a round trip through the editor, REST and MCP, schedule registration, permission checks and all existing callbacks. |
| **Post deletion** | The vendor filters each selected format before presenting the deletion action. Our deletion flow requires explicit provider consent and limits remote deletion to selected items. | Combine the format fix with the existing deletion opt-ins. Rehearse multi-format selection, a missing grant, partial remote success, and retained unselected formats without posting to providers. |
| **PDFs, images and upload recovery** | Upstream adds PDF thumbnails/page counts and LinkedIn documents, and returns a validation error for corrupt images. Production stages both ordinary and chunked uploads locally, recovers interrupted transfers, and verifies cloud bytes before publishing. | Put upstream PDF support and validation through existing staging. Verify PDF and corrupt-image paths, a real interrupted upload across app replacement, cloud delivery, and the unchanged media publishing gate. |
| **Threads and scoped Inbox access** | Upstream requests Threads reply scope according to provider-specific access. Production provides actionable OAuth exchange errors and preserves existing token behavior. | Use upstream scope gating together with the existing error handling. Leave the allowlist unset and simulate both scoped and ordinary users, malformed OAuth responses, refresh and callback routing. |
| **X Social URLs and presentation** | Upstream adds locale-direction support to the same utility that serves the custom API, MCP and OAuth integration paths. The browser continues to use the X Social root dashboard and Google sign-in. | Keep both changes and run the root route, callback and integration-path tests on the compiled candidate. Verify the current landing assets and login in an authenticated browser after cutover. |
| **Facebook insights database** | Upstream 7.11.2 widens three values to signed BIGINT and skips columns already declared BIGINT. Production previously widened the daily insights column and repaired 91 days of history. | Use the vendor migration after confirming the restored schema, exact accepted history and round trips above both 32-bit limits. Review the other two columns and preserve the current daily column's null/default contract. Carry the results into live acceptance and the database-aware rollback plan. |

The 24 directly overlapping files are covered by the proposals above.

- Configuration and URL helpers include `config/mixpost.php` and `src/Util.php`.
- Inbox includes `ConversationComposer.vue`, `MessageCard.vue`, `useInboxBroadcast.js`, `useReplyTarget.js`, `IngestInboundMessage.php`, `LikeMessage.php`, `SendReply.php`, `BroadcastsInboxPayload.php`, `ProcessInboundWebhookJob.php`, `InstagramManagesCommentImport.php` and `InstagramManagesCommentReactions.php`.
- Publishing and approvals include `AccountPublishPost.php`, `PostFormRequest.php`, `Schedule.php`, `ManagesInstagramResources.php`, `InstagramProvider.php` and the workspace post `Index.vue`.
- Media and post deletion include `ChunkedUploadComplete.php`, `MediaUploadFile.php`, `MediaResource.php` and `PostDeletionConfirmationModal.vue`.
- Threads OAuth includes `ManagesOAuth.php`.

The restored-candidate database review must account for five upgrade migrations,
including approvals and the Inbox reply-tracking backfill. Compare the existing
columns on every business table and verify each new table, column and index
separately. Rerun the Facebook BIGINT read-only checker before and after migration
and during final acceptance. Back up the drained production database before
cutover and rehearse restoration of the matching schema and application.

## Frozen build inputs

The 7.11.5 overlap patch applies to the pristine licensed package. It
records the rebased image changes for paths that overlap historical patches.
Use the deployment manifest for reviewed PHP overrides and carry forward
unaffected custom files from the accepted 7.10.0 inventory. The full licensed
source, old-to-new file audit, configuration and lock remain in the private
release checkpoint. Keep the existing startup guard and run both provider
patch applicators before compiling the complete client.

Build with the 7.11.5 recipe using the exact accepted 7.10.0 image as the
runtime base. Install the new locked vendor directory, frozen start script
and complete client bundle. The image sets
`MIXPOST_META_INSTAGRAM_COMMENT_LIKES=false` while Meta approval is pending.
Production has no Compose value that overrides it. The deployment gate
therefore sees the same effective Compose configuration except for the image
reference.
