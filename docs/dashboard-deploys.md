# Dashboard deploys for frozen releases

## Automated verification

The Google check runs [Cloud Build](../cloudbuild/check.yaml) on main and PRs
to main or develop. Review external changes before authorizing a build.
Every build runs staging and frozen guards. Main may reuse a successful PR
check for the identical tree and both parents. Without that proof, CI runs
PHP 8.2 and 8.3 with disposable
MySQL and Redis, and a Node 20 Lite asset build. The two lanes assert the
resolved Laravel major. All six [prior matrix jobs](https://github.com/DucatiXInc/mixpost/actions/runs/52013864851)
actually used Laravel 12.78.0. Laravel 10 and 11 remain unverified.
The compiled assets in CI are disposable. Publishing and changelog updates
remain separate. Only the manual release path can touch production.

## Iowa

Check the displayed main commit and Iowa target in Infra DevOps. **Deploy main**
starts one manual Google Cloud Build in Iowa. Follow its log from Infra.
The [Iowa planner](../ops/deploy/iowa_plan.py) compares the verified serving
commit with that exact checkout using the frozen release register. An empty
workflow input checks the connection only. A plan with no runtime changes
stops before activation without a restart.

The Iowa path covers existing registered PHP binds on the current Pro image.
The host checks the frozen image, mounted files, upload and publishing state,
checkpoint and isolated validation before activation. Verify the run, serving
release, storage and next checkpoint. Use the [Iowa operations guide](https://github.com/DucatiXInc/Infra/blob/main/docs/MIXPOST-IOWA-OPERATIONS.md)
for image, frontend, migration, mount layout, infrastructure and Pro changes
and for recovery. The following sections describe the former Peachy procedure.

## Historical Peachy deployment

The Infra dashboard's **Deploy now** button runs `ops/deploy/frozen_deploy.py`
for Mixpost. It ships `main` onto the **same Pro version** that is running.
A Pro version update is outside its scope and stays with the
[update playbook](mixpost-update-playbook.md), because each upstream change that
overlaps a customization needs Dan's decision.

Dan chose this scope on December 5, 2026: one click for same-version rebuilds,
with the isolated database rehearsal run only when the release changes a
migration.

## What one click does

The Infra script `scripts/deploy-mixpost-frozen.sh` fetches this public
repository into a local mirror, exports `main` into a new checkpoint
(`/root/mixpost/backups/dashboard-<UTC>-<sha>/source`) and runs the deploy from
that exact source. The deploy holds `/run/lock/infra-deploy-mixpost.lockdir` for
the whole run, so manual Mixpost operations and other deploys wait.

| Stage | What happens | Mutates production? |
| --- | --- | --- |
| Plan | `git diff` from the running `overrideCommit` to `main`, classified through the customization register | No |
| Patch check | A changed `.patch` must already reverse-apply to the running image's Pro source | No |
| Build | `FROM` the exact running image: changed image-baked files, the X Social overlay and freshly compiled assets; labels carry the source commit | No |
| Validate | `verify-frozen-upload-release.py` (all suites, byte-identical frontend rebuild) and the register release gate; up to three builds when compiled assets do not reproduce | No |
| Rehearse | Only when a migration changes: fresh dump restored into MySQL on an `--internal` network, candidate `migrate` + `mixpost:upgrade-database` twice, expected schema recorded | No |
| Cutover | Busy check, maintenance, cron/Horizon pause, drain, checksummed dump and configuration checkpoint, gate staging, image reference swap, promotion check, inert initialization with data/schema/BIGINT comparison, guarded restart, identity checks, release record, reopen, smoke check | Yes |
| Evidence | Full dump restored into network-disabled MySQL, exact previous image archived, both live storage probes | No |
| Accept | `frozen_deploy.py accept`, run through `checkpoint-maintenance.py operation`; must record `state: accepted` | No |

Evidence stays in the checkpoint: `plan.json`, `validated/`, `rehearsal/`,
`drained/`, `evidence/`, `result.json` and `accepted-report.json`.

## New image-baked files

Dan widened the scope on December 5, 2026: one click may also **add** a file
baked into the image (`"delivery": "frozen-image"`) when it is new to Pro, such
as an X Social controller or config file. It ships exactly like a changed
image-baked file: a `COPY` into the candidate, a byte-for-byte check of every
copied file in the built image, then the validator and register gate. A new
bind mount, a new patch or a file that would replace existing Pro source still
uses the playbook, because each of those needs the overlap review.

## What it refuses

A refused deploy changes nothing and tells you which playbook path applies.

- A change to an infrastructure file: the startup guard (`peachy-start.sh`),
  `uploads.ini` or the upload network experiment files.
- A change to how overrides are delivered: removed or re-delivered register
  entries, a new bind mount, or a different bind mount set.
- A newly registered image-baked file that is not a new file in this change,
  that reuses a registered container path, or whose path already exists in the
  running image. The deployment manifest must list exactly the same new files,
  and the image recipe (`ops/production-patches/local-uploads/Dockerfile`) may
  change only by their `COPY` lines.
- A new patch, patch tooling, or a changed patch that is not already in the
  running image.
- A removed image-baked file, or an unregistered file under
  `ops/production-overrides/`.
- A running container that is not the release recorded in
  `/root/mixpost/frozen-release.json`, or a release commit that is not on `main`.
- Publishing due within 15 minutes, queued publishing jobs, forced workers or
  an active upload. These are checked before the build and again before
  maintenance. Retry once they clear.

Documentation, tests, the Lite package and these deploy tools do not change
the runtime. When `main` has nothing else, the deploy reports
`no-runtime-changes` and touches nothing.

## Migrations

One click supports **additive** migrations only: new tables, plus definition
changes that leave every existing row identical. The rehearsal refuses a
migration that drops a table or changes existing rows. Cutover requires the
live schema before migration to match the rehearsal's starting schema, and
the migrated schema to match the rehearsal's result exactly. Anything else
uses the playbook's full rehearsal.

## Rollback

Automatic rollback restores the previous `.env`, both Compose files, the
release record and changed mounts, then recreates only `mixpost` on the
previous image. It runs while that is still safe: before replacement, and
afterwards whenever the schema is unchanged. That includes a failed smoke check
just after reopening, when no migration ran.

With a migration, a failure after initialization leaves the app **in
maintenance** for a person. Image-only rollback cannot reverse a migration. Use
`drained/` together with the playbook's database-aware rollback.

After acceptance, roll back the same way the X Social cutover's `ROLLBACK.txt`
describes. The previous image is still loaded and archived as
`previous-image.tar.gz`. Its configuration and mount snapshots are under
`drained/configuration/`. The database dump is disaster-recovery material and
must not overwrite later writes.

## Limits

- Acceptance is automated. It does not include an authenticated browser
  session, a fresh Google sign-in or a live provider post. Its report records
  `authenticatedBrowserVerified: false`. Check those yourself after a release
  that touches them.
- It deploys `main` only, never a branch or an older commit.
- The deploy runs as root on the host from this public repository's `main`,
  the same trust model as every dashboard deploy. Keep `main` protected.

## Running it by hand

Plan without changing anything:

```sh
python3 ops/deploy/frozen_deploy.py plan --git-dir MIRROR.git --target main --checkpoint /tmp/mixpost-plan
```

The offline tests for the planner are in `ops/deploy/tests/test_frozen_deploy.py`.
