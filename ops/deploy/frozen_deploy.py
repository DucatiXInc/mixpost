#!/usr/bin/env python3
"""Dashboard deploy for same-version frozen Mixpost releases.

The Infra dashboard runs this from an exported copy of the target `main`
commit (`CHECKPOINT/source`). It turns the reviewed playbook for a
customization-only release into one guarded operation:

  plan      git diff between the running release and the target, classified
            through the customization register. Anything outside the
            mechanical subset (Pro version, startup guard, infrastructure,
            register structure, unapplied source patches, new or removed
            mounts) is refused and stays with docs/mixpost-update-playbook.md.
  build     a thin layer FROM the exact running image: changed image-baked
            files, the X Social overlay and freshly compiled assets.
  validate  verify-frozen-upload-release.py plus the register release gate.
  rehearse  only when migrations change: restore a fresh dump into isolated
            MySQL, migrate it with the candidate and record the expected schema.
  cutover   the X Social cutover procedure: drain, checksummed checkpoint,
            inert migration with data/schema comparison, guarded restart,
            identity checks and automatic rollback while it is still safe.
  accept    the read-only final verifier, run through the host's
            checkpoint-maintenance `operation` wrapper.

Nothing here pulls a vendor image, resolves packages, changes MySQL/Redis or
deletes data. Every stage writes evidence under the checkpoint directory.
"""
import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
from datetime import datetime, timezone
from pathlib import Path, PurePosixPath
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, Request, build_opener

SOURCE = Path(__file__).resolve().parents[2]
TOOLS = SOURCE / 'ops/deploy/tools'
OVERLAYS = SOURCE / 'ops/production-overrides/pro-team'
VALIDATOR = SOURCE / 'ops/scripts/verify-frozen-upload-release.py'
REGISTER_CHECK = SOURCE / 'ops/scripts/check-customization-register.py'
STAGE_AUTH = 'ops/scripts/stage-pro-xsocial-auth.py'
REGISTER = 'docs/customizations/modifications.json'
MANIFEST = 'ops/production-overrides/deployment-manifest.json'
OVERLAY_PREFIX = 'ops/production-overrides/pro-team/'
IMAGE_RECIPE = 'ops/production-patches/local-uploads/Dockerfile'

APP_DIR = Path(os.environ.get('MIXPOST_APP_DIR', '/root/mixpost'))
APP = 'mixpost-mixpost-1'
PROTECTED = ('mixpost-mysql-1', 'mixpost-redis-1')
COMPOSE_FILES = ('docker-compose.yml', 'docker-compose.dashboard-overrides.yml')
LOCK = Path(os.environ.get('MIXPOST_DEPLOY_LOCK', '/run/lock/infra-deploy-mixpost.lockdir'))
CHECKPOINT_TOOL = APP_DIR / 'checkpoint-tools/checkpoint-maintenance.py'
ROOT = '/var/www/html'
PRO = ROOT + '/vendor/inovector/mixpost-pro-team'
ASSETS = ROOT + '/public/vendor/mixpost'
WRAPPER = '/usr/local/bin/peachy-start.sh'
BIGINT_EXPECTED = APP_DIR / 'backups/facebook-insights-bigint-20261116/expected-values.json'
BIGINT_FLAGS = ['--expected=-', '--workspace-id=24', '--account-id=84', '--metric-type=28',
                '--from=2026-05-05', '--to=2026-08-03']
SCHEDULES = ('peachy:capture-instagram-stories', 'peachy:ttb-instagram-comment-sync',
             'mixpost:check-and-refresh-account-token')
PROCESSES = ('supervisord', 'artisan horizon', 'nginx: master', 'php-fpm: master', 'artisan reverb:start')
SAFE_DATA_TABLE = re.compile(r'^[a-zA-Z0-9_]+$')


class Refused(Exception):
    """The change is outside the one-click subset; nothing was mutated."""

    def __init__(self, code, message):
        super().__init__(message)
        self.code = code


class DeployFailed(Exception):
    def __init__(self, code, message, rolled_back=False, maintenance=False):
        super().__init__(message)
        self.code = code
        self.rolled_back = rolled_back
        self.maintenance = maintenance


# ---------------------------------------------------------------- planning

def register_index(register):
    """Map repository source paths to how production receives them."""
    baked, bound = {}, {}
    for item in register['overrides']:
        if item.get('delivery') == 'frozen-image':
            baked[item['source']] = item['container']
        else:
            bound[item['source']] = item['container']
    return baked, bound


def register_structure(register):
    """Everything about the register except the frontend file list and prose."""
    overrides = sorted((o['source'], o['container'], o.get('delivery', 'bind'), o.get('host'))
                       for o in register['overrides'])
    return {'overrides': overrides, 'imagePatchFiles': sorted(register['imagePatchFiles']),
            'infrastructureFiles': sorted(register['infrastructureFiles'])}


def added_image_overrides(old_register, new_register):
    """The frozen-image overrides the target adds, as {source: container}.

    One click may add a new image-baked file: it is shipped exactly like a
    changed one (a COPY into the candidate, then the validator). It returns
    None for every other structural change: a removed or re-delivered entry,
    a new bind mount, a container path already registered, or any change to
    the patch or infrastructure lists. Dan widened the scope this way on
    December 5, 2026.
    """
    old, new = register_structure(old_register), register_structure(new_register)
    if old['imagePatchFiles'] != new['imagePatchFiles'] or old['infrastructureFiles'] != new['infrastructureFiles']:
        return None
    before, after = set(old['overrides']), set(new['overrides'])
    if not before <= after:
        return None
    taken = {container for _, container, _, _ in before}
    added = {}
    for source, container, delivery, _ in sorted(after - before):
        if delivery != 'frozen-image' or container in taken or source in added or container in added.values():
            return None
        added[source] = container
    return added


def manifest_pairs(manifest, bind):
    """(source, container) pairs of the deployment manifest's bind mounts or image-baked files."""
    return {(o['source'], o['container']) for o in manifest['overrides']
            if (o.get('delivery') != 'frozen-image') == bind}


def classify(changes, old_register, new_register, old_manifest, new_manifest):
    """Turn `git diff --name-status` rows into a build plan, or refuse.

    `changes` is a list of (status, path) pairs between the running release
    commit and the target. Pure and offline: see ops/deploy/tests.
    """
    added = added_image_overrides(old_register, new_register)
    if added is None:
        raise Refused('register-structure', 'The customization register removes or re-delivers an override, adds a '
                      'mounted one, or changes a patch or infrastructure file; use docs/mixpost-update-playbook.md.')
    if manifest_pairs(old_manifest, bind=True) != manifest_pairs(new_manifest, bind=True):
        raise Refused('mount-set', 'The bind mount set changes; use docs/mixpost-update-playbook.md.')
    old_image, new_image = manifest_pairs(old_manifest, bind=False), manifest_pairs(new_manifest, bind=False)
    if not old_image <= new_image or new_image - old_image != set(added.items()):
        raise Refused('manifest-mismatch', 'The deployment manifest\'s image-baked files do not match the '
                      'customization register; use docs/mixpost-update-playbook.md.')
    baked, bound = register_index(new_register)
    infrastructure = set(new_register['infrastructureFiles'])
    patches = set(new_register['imagePatchFiles']) - {STAGE_AUTH}
    old_front, new_front = set(old_register['frontendBuildFiles']), set(new_register['frontendBuildFiles'])
    plan = {'frontend': False, 'frontendFiles': sorted(new_front), 'removedFrontendFiles': sorted(old_front - new_front),
            'imageFiles': [], 'bindChanges': {}, 'migrations': [], 'patchChecks': [], 'ignored': []}
    if old_front != new_front:
        plan['frontend'] = True
    for status, path in changes:
        kind = status[:1]
        if path in infrastructure:
            raise Refused('infrastructure', f'{path} is startup/infrastructure configuration; use the playbook.')
        if path == IMAGE_RECIPE and kind == 'M' and added:
            # The playbook's image recipe must COPY every image-baked file; plan() proves the
            # change only adds those lines for the newly registered files.
            plan['recipeCheck'] = True
            continue
        if path in patches:
            if kind != 'M' or not path.endswith('.patch'):
                raise Refused('image-patch', f'{path} changes how Pro source is patched; use the playbook.')
            plan['patchChecks'].append(path)
            continue
        if path == STAGE_AUTH:
            plan['frontend'] = True
            continue
        if path.startswith(OVERLAY_PREFIX):
            relative = path.removeprefix(OVERLAY_PREFIX)
            if relative not in new_front | old_front:
                raise Refused('unregistered-overlay', f'{path} is not a registered frontend build file.')
            plan['frontend'] = True
            continue
        if path in baked:
            if kind not in ('M', 'A'):
                raise Refused('image-file-removed', f'{path} would leave a stale file in the image; use the playbook.')
            if path in added and kind != 'A':
                raise Refused('register-structure', f'{path} is newly registered but is not a new file; use the playbook.')
            container = baked[path]
            item = {'source': path, 'container': container}
            if path in added:
                item['new'] = True
            plan['imageFiles'].append(item)
            if '/database/migrations/' in container:
                plan['migrations'].append(container)
            continue
        if path in bound:
            if kind != 'M':
                raise Refused('mount-set', f'{path} adds or removes a bind mount; use the playbook.')
            plan['bindChanges'][bound[path]] = path
            if '/database/migrations/' in bound[path]:
                plan['migrations'].append(bound[path])
            continue
        if path.startswith('ops/production-overrides/') and not path.startswith('ops/production-overrides/tests/') \
                and path != MANIFEST:
            raise Refused('unregistered-override', f'{path} is under production overrides but not registered.')
        plan['ignored'].append(path)
    missing = sorted(set(added) - {item['source'] for item in plan['imageFiles']})
    if missing:
        raise Refused('register-structure', f'{missing[0]} is newly registered but not added by this change; use the playbook.')
    plan['imageFiles'].sort(key=lambda item: item['container'])
    plan['migrations'].sort()
    plan['noop'] = not (plan['frontend'] or plan['imageFiles'] or plan['bindChanges'])
    return plan


def recipe_only_adds(base_text, target_text, added, manifest):
    """True when the image recipe changed only by COPY lines for the newly registered files."""
    hosts = {o['source']: o.get('host') for o in manifest['overrides']}
    expected = {f'COPY {hosts[source]} {container}' for source, container in added.items() if hosts.get(source)}
    if len(expected) != len(added):
        return False
    target_lines = target_text.splitlines()
    kept = [line for line in target_lines if line.strip() not in expected]
    return kept == base_text.splitlines() and len(target_lines) - len(kept) == len(expected)


def readable_tree(root):
    """Give a build output git's normal modes before it is COPYed into the image.

    The dashboard runs this deployer under umask 077, so npm writes 0600 files and
    0700 directories, and COPY keeps those modes: PHP-FPM (www-data) could then not
    read the compiled assets. The validator's readability check caught it on
    December 6, 2026.
    """
    root = Path(root)
    for path in [root, *root.rglob('*')]:
        if path.is_symlink():
            continue
        path.chmod(0o755 if path.is_dir() else 0o644)


def patch_targets(patch_text):
    targets = []
    for line in patch_text.splitlines():
        if line.startswith('+++ b/'):
            targets.append(line[6:].split('\t')[0])
    return sorted(set(targets))


def safe_relative(path):
    parts = PurePosixPath(path).parts
    if not parts or PurePosixPath(path).is_absolute() or '..' in parts:
        raise Refused('unsafe-path', f'Unsafe path: {path}')
    return path


# ---------------------------------------------------------------- utilities

def now():
    return datetime.now(timezone.utc).isoformat()


def sha(path):
    with Path(path).open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def write_json(path, data, mode=0o600):
    path = Path(path)
    tmp = path.with_name(path.name + '.tmp')
    tmp.write_text(json.dumps(data, indent=2) + '\n')
    tmp.chmod(mode)
    os.replace(tmp, path)


def read_json(path):
    return json.loads(Path(path).read_text())


def atomic(path, content):
    path = Path(path)
    tmp = path.with_name(path.name + '.dashboard-deploy.tmp')
    with tmp.open('xb') as out:
        out.write(content)
        out.flush()
        os.fsync(out.fileno())
    tmp.chmod(path.stat().st_mode & 0o777)
    os.replace(tmp, path)


def output(argv, **kwargs):
    return subprocess.check_output(argv, stderr=subprocess.PIPE, **kwargs)


def inspect(name):
    return json.loads(output(['docker', 'inspect', name]))[0]


def mount_inventory(mounts):
    return sorted([{k: m.get(k) for k in ('Type', 'Name', 'Source', 'Destination', 'RW')} for m in mounts],
                  key=lambda m: m['Destination'])


def networks(info):
    return {name: item['NetworkID'] for name, item in info['NetworkSettings']['Networks'].items()}


def environment(info):
    return dict(item.split('=', 1) for item in info['Config']['Env'])


class Deploy:
    def __init__(self, checkpoint, git_dir=None, target=None, progress=None):
        self.checkpoint = Path(checkpoint).resolve()
        self.evidence = self.checkpoint / 'evidence'
        self.git_dir = git_dir
        self.target = target
        self.progress_path = Path(progress) if progress else None
        self.compose = ['docker', 'compose', '--project-directory', str(APP_DIR), '-p', 'mixpost']
        for name in COMPOSE_FILES:
            self.compose += ['-f', str(APP_DIR / name)]

    # -- reporting
    def progress(self, phase, percent):
        if not self.progress_path:
            return
        data = {'appId': 'mixpost', 'action': 'deploy', 'phase': phase, 'percent': percent,
                'at': datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')}
        try:
            write_json(self.progress_path, data, mode=0o644)
        except OSError:
            pass

    def stage(self, message):
        print('PASS ' + message, flush=True)
        with (self.evidence / 'stages.log').open('a') as record:
            record.write(now() + ' ' + message + '\n')

    def logged(self, argv, name, timeout=1800, **kwargs):
        # Every external step is bounded: a hung build must not hold the Mixpost lock forever.
        with (self.evidence / (name + '.private.log')).open('wb') as record:
            try:
                result = subprocess.run(argv, stdout=record, stderr=record, timeout=timeout, **kwargs)
            except subprocess.TimeoutExpired:
                raise RuntimeError(f'{name} timed out after {timeout}s; see evidence/{name}.private.log')
        if result.returncode:
            raise RuntimeError(f'{name} failed; see evidence/{name}.private.log')

    def git(self, *args):
        return output(['git', '--git-dir', str(self.git_dir), *args])

    def config(self):
        return json.loads(output(self.compose + ['config', '--format', 'json']))

    def php(self, script, user='www-data', container=APP):
        return output(['docker', 'exec', '-i', '-u', user, container, 'php'], input=Path(script).read_bytes())

    def artisan(self, *args):
        self.logged(['docker', 'exec', '-u', 'www-data', APP, 'php', 'artisan', *args],
                    'artisan-' + args[0].replace(':', '-'))

    # -- stage 1: plan
    def plan(self):
        record = read_json(APP_DIR / 'frozen-release.json')
        base = record.get('overrideCommit') or ''
        if not re.fullmatch(r'[0-9a-f]{40}', base):
            raise Refused('no-base', 'frozen-release.json has no full overrideCommit to compare against.')
        target = self.git('rev-parse', '--verify', self.target + '^{commit}').decode().strip()
        ancestor = subprocess.run(['git', '--git-dir', str(self.git_dir), 'merge-base', '--is-ancestor', base, target],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        if ancestor.returncode:
            raise Refused('base-not-on-main', f'The running release commit {base[:7]} is not an ancestor of {target[:7]}.')
        rows = self.git('diff', '--name-status', '--no-renames', '-z', base, target).decode().split('\0')
        changes = [(rows[i], rows[i + 1]) for i in range(0, len(rows) - 1, 2) if rows[i]]
        load = lambda commit, path: json.loads(self.git('show', f'{commit}:{path}'))
        plan = classify(changes, load(base, REGISTER), load(target, REGISTER), load(base, MANIFEST), load(target, MANIFEST))
        if plan.pop('recipeCheck', False):
            added = {item['source']: item['container'] for item in plan['imageFiles'] if item.get('new')}
            text = lambda commit: self.git('show', f'{commit}:{IMAGE_RECIPE}').decode()
            if not recipe_only_adds(text(base), text(target), added, load(target, MANIFEST)):
                raise Refused('image-patch', f'{IMAGE_RECIPE} changes beyond COPY lines for newly registered files; '
                              'use the playbook.')
        plan.update(base=base, target=target, version=record['version'], runningImage=record['image'],
                    runningImageId=record['imageId'], plannedAt=now())
        for item in plan['imageFiles']:
            safe_relative(item['source'])
        write_json(self.checkpoint / 'plan.json', plan)
        return plan, record

    # -- stage 2: check that changed source patches are already in the image
    def check_patches(self, plan, image_id):
        if not plan['patchChecks']:
            return
        container = output(['docker', 'create', '--network', 'none', '--entrypoint', 'true', image_id]).decode().strip()
        try:
            for patch in plan['patchChecks']:
                text = (SOURCE / patch).read_text()
                with tempfile.TemporaryDirectory(prefix='mixpost-patch-') as scratch:
                    work = Path(scratch)
                    for target in patch_targets(text):
                        safe_relative(target)
                        (work / target).parent.mkdir(parents=True, exist_ok=True)
                        copied = subprocess.run(['docker', 'cp', f'{container}:{PRO}/{target}', str(work / target)],
                                                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                        if copied.returncode:
                            raise Refused('image-patch', f'{patch} touches {target}, which the running image lacks.')
                    applied = subprocess.run(['git', 'apply', '--check', '--reverse', str(SOURCE / patch)], cwd=work,
                                             stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0
                    if not applied:
                        applied = subprocess.run(['patch', '-R', '-p1', '--dry-run', '-s', '-f', '-i', str(SOURCE / patch)],
                                                 cwd=work, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0
                if not applied:
                    raise Refused('image-patch', f'{patch} is not already applied to the running image; use the playbook.')
                self.stage(f'{patch} is already applied to the running image')
        finally:
            subprocess.run(['docker', 'rm', container], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    # -- stage 2b: a newly registered image file must not replace anything in the running image
    def check_new_files(self, plan, image_id):
        new = [item for item in plan['imageFiles'] if item.get('new')]
        if not new:
            return
        container = output(['docker', 'create', '--network', 'none', '--entrypoint', 'true', image_id]).decode().strip()
        try:
            with tempfile.TemporaryDirectory(prefix='mixpost-new-file-') as scratch:
                for item in new:
                    present = subprocess.run(['docker', 'cp', f"{container}:{item['container']}", str(Path(scratch) / 'probe')],
                                             stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0
                    if present:
                        raise Refused('image-file-exists', f"{item['source']} is newly registered but "
                                      f"{item['container']} already exists in the running image; use the playbook.")
                    self.stage(f"{item['container']} is new to the image")
        finally:
            subprocess.run(['docker', 'rm', container], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    # -- stage 3: build
    def build(self, plan, record, attempt):
        context = self.checkpoint / f'build-{attempt}'
        context.mkdir(mode=0o700)
        lines = [f"FROM {record['image']}@{record['imageId']}"]
        files = context / 'files'
        files.mkdir()
        for index, item in enumerate(plan['imageFiles']):
            shutil.copyfile(SOURCE / item['source'], files / str(index))
            lines.append(f"COPY --chmod=0644 files/{index} {item['container']}")
        if plan['frontend']:
            package = context / 'package'
            container = output(['docker', 'create', '--network', 'none', '--entrypoint', 'true', record['imageId']]).decode().strip()
            try:
                for name in ('resources', 'src', 'package.json', 'package-lock.json', 'vite.config.js', 'composer.json'):
                    package.mkdir(exist_ok=True)
                    self.logged(['docker', 'cp', f'{container}:{PRO}/{name}', str(package / name)], f'build-{attempt}-export')
            finally:
                subprocess.run(['docker', 'rm', container], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            # Overlay files dropped from the register stay in the image, unreferenced: removing
            # them would need a RUN step as the image's user. The validator rebuilds from the
            # same tree, so the compiled assets are unaffected.
            self.logged(['python3', str(SOURCE / STAGE_AUTH), str(package)], f'build-{attempt}-stage-auth')
            env = {**os.environ, 'MIXPOST_FRONTEND_SOURCE_DIR': str(package), 'HUSKY': '0'}
            if (package / 'resources/dist').exists():
                shutil.rmtree(package / 'resources/dist')
            self.logged(['npm', 'ci', '--ignore-scripts', '--no-audit', '--no-fund'], f'build-{attempt}-npm-ci', cwd=package, env=env)
            self.logged(['npm', 'run', 'build'], f'build-{attempt}-assets', cwd=package, env=env)
            built = package / 'resources/dist/vendor/mixpost'
            if not (built / 'manifest.json').is_file():
                raise RuntimeError('Frontend build produced no manifest')
            overlay = context / 'overlay'
            for relative in plan['frontendFiles']:
                safe_relative(relative)
                (overlay / relative).parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(OVERLAYS / relative, overlay / relative)
                lines.append(f'COPY --chmod=0644 overlay/{relative} {PRO}/{relative}')
            shutil.copytree(built, context / 'assets')
            readable_tree(context / 'assets')
            shutil.rmtree(package / 'node_modules', ignore_errors=True)
            lines.append(f'COPY assets/ {ASSETS}/')
        tag = 'peachy/mixpost-pro:{}-{}-{}'.format(record['version'], plan['target'][:7],
                                                  datetime.now(timezone.utc).strftime('%Y%m%d%H%M'))
        lines += ['LABEL com.ducatix.mixpost.frozen="true"',
                  f"LABEL com.ducatix.mixpost.overrides=\"{plan['target']}\"",
                  f"LABEL com.ducatix.mixpost.parent-image=\"{record['imageId']}\"",
                  f"LABEL com.ducatix.mixpost.dashboard-deploy=\"{self.checkpoint.name}\""]
        (context / 'Dockerfile').write_text('\n'.join(lines) + '\n')
        (context / '.dockerignore').write_text('package\n')
        self.logged(['docker', 'build', '--pull=false', '-t', tag, str(context)], f'build-{attempt}-image', timeout=3600)
        image_id = output(['docker', 'image', 'inspect', tag, '--format', '{{.Id}}']).decode().strip()
        labels = json.loads(output(['docker', 'image', 'inspect', tag, '--format', '{{json .Config.Labels}}']))
        if labels.get('com.ducatix.mixpost.overrides') != plan['target']:
            raise RuntimeError('Candidate image is missing its source label')
        self.verify_image_files(plan, image_id)
        return tag, image_id

    def verify_image_files(self, plan, image_id):
        """Every planned image file is in the candidate byte for byte."""
        if not plan['imageFiles']:
            return
        container = output(['docker', 'create', '--network', 'none', '--entrypoint', 'true', image_id]).decode().strip()
        try:
            with tempfile.TemporaryDirectory(prefix='mixpost-image-file-') as scratch:
                for index, item in enumerate(plan['imageFiles']):
                    copy = Path(scratch) / str(index)
                    subprocess.run(['docker', 'cp', f"{container}:{item['container']}", str(copy)],
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True)
                    if copy.read_bytes() != (SOURCE / item['source']).read_bytes():
                        raise RuntimeError(f"Candidate image file differs from the source: {item['container']}")
        finally:
            subprocess.run(['docker', 'rm', container], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    # -- stage 4: validate
    def validate(self, plan, tag):
        validated = self.checkpoint / 'validated'
        if validated.exists():
            shutil.rmtree(validated)
        args = ['python3', str(VALIDATOR), '--image', tag, '--output', str(validated)]
        if plan['bindChanges']:
            mapping = {dest: str(SOURCE / path) for dest, path in plan['bindChanges'].items()}
            write_json(self.checkpoint / 'candidate-overrides.json', mapping)
            args += ['--candidate-overrides', str(self.checkpoint / 'candidate-overrides.json')]
        try:
            result = subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, timeout=5400)
        except subprocess.TimeoutExpired:
            raise DeployFailed('validation-failed', 'The frozen release validator timed out after 90 minutes')
        (self.evidence / 'validator.private.log').write_text(result.stdout)
        if result.returncode:
            asset_mismatch = 'not built from the tested source' in result.stdout or 'No exact source/build match' in result.stdout
            return False, asset_mismatch
        self.logged(['python3', str(REGISTER_CHECK), '--release-gate', str(validated / 'upload-gate.json')], 'register-gate')
        return True, False

    # -- stage 5: isolated migration rehearsal (only when migrations change)
    def rehearse(self, plan, tag, image_id):
        rehearsal = self.checkpoint / 'rehearsal'
        rehearsal.mkdir(mode=0o700)
        baseline = inspect(APP)
        dump = self.backup('rehearsal-source', baseline['Image'])['artifacts']['database.sql']
        name = f'mixpost-dashboard-rehearsal-{self.checkpoint.name}'[:60]
        network, volume, secret = name + '-net', name + '-data', os.urandom(24).hex()
        mysql_image = inspect('mixpost-mysql-1')['Image']
        env_file = rehearsal / 'candidate.env.private'
        env = environment(baseline)
        env.update({'DB_HOST': name, 'DB_PORT': '3306', 'DB_DATABASE': 'mixpost', 'DB_USERNAME': 'root',
                    'DB_PASSWORD': secret, 'REDIS_HOST': '127.0.0.1', 'CACHE_STORE': 'array', 'CACHE_DRIVER': 'array',
                    'SESSION_DRIVER': 'array', 'QUEUE_CONNECTION': 'sync', 'MAIL_MAILER': 'log',
                    'BROADCAST_CONNECTION': 'log', 'BROADCAST_DRIVER': 'log'})
        env_file.write_text(''.join(f'{k}={v}\n' for k, v in env.items() if '\n' not in v))
        env_file.chmod(0o600)
        def candidate_php(script, label):
            result = output(['docker', 'run', '--rm', '-i', '--network', network, '--env-file', str(env_file),
                             '--entrypoint', 'php', image_id], input=Path(script).read_bytes())
            (rehearsal / f'{label}.json').write_bytes(result)
            return json.loads(result)
        def cleanup():
            subprocess.run(['docker', 'rm', '-f', name], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            subprocess.run(['docker', 'volume', 'rm', volume], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            subprocess.run(['docker', 'network', 'rm', network], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cleanup()
        try:
            subprocess.run(['docker', 'network', 'create', '--internal', network], check=True, stdout=subprocess.DEVNULL)
            subprocess.run(['docker', 'volume', 'create', volume], check=True, stdout=subprocess.DEVNULL)
            subprocess.run(['docker', 'run', '-d', '--name', name, '--network', network, '--memory', '1536m',
                            '--mount', f'type=volume,src={volume},dst=/var/lib/mysql', '-e', f'MYSQL_ROOT_PASSWORD={secret}',
                            '-e', 'MYSQL_DATABASE=mixpost', mysql_image, '--innodb-buffer-pool-size=256M'],
                           check=True, stdout=subprocess.DEVNULL)
            for _ in range(120):
                ready = subprocess.run(['docker', 'exec', name, 'sh', '-c', 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot mixpost -N -e "SELECT 1"'],
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0
                if ready:
                    break
                time.sleep(1)
            else:
                raise RuntimeError('Rehearsal MySQL did not start')
            with (self.checkpoint / 'rehearsal-source/database.sql').open('rb') as source:
                self.logged(['docker', 'exec', '-i', name, 'sh', '-c', 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot mixpost'],
                            'rehearsal-restore', stdin=source)
            before_schema = candidate_php(TOOLS / 'schema-snapshot.php', 'before-schema')
            before_data = candidate_php(TOOLS / 'data-fingerprint-all.php', 'before-database')
            for label, args in (('migrate', ['migrate', '--force']), ('upgrade-database', ['mixpost:upgrade-database', '--force']),
                                ('migrate-again', ['migrate', '--force'])):
                self.logged(['docker', 'run', '--rm', '--network', network, '--env-file', str(env_file), '--entrypoint', 'php',
                             image_id, ROOT + '/artisan', *args], 'rehearsal-' + label)
            after_schema = candidate_php(TOOLS / 'schema-snapshot.php', 'expected-schema')
            after_data = candidate_php(TOOLS / 'data-fingerprint-all.php', 'after-database')
        finally:
            cleanup()
            shutil.rmtree(self.checkpoint / 'rehearsal-source', ignore_errors=True)
            env_file.unlink(missing_ok=True)
        missing = set(before_schema) - set(after_schema)
        if missing:
            raise DeployFailed('rehearsal-failed', 'Candidate migrations drop tables: ' + ', '.join(sorted(missing)))
        changed = {t for t in before_data if before_data[t] != after_data.get(t)}
        if changed:
            raise DeployFailed('rehearsal-failed', 'Candidate migrations change existing rows in: ' + ', '.join(sorted(changed)))
        report = {'passed': True, 'dumpSha256': dump['sha256'], 'tablesBefore': len(before_schema),
                  'tablesAfter': len(after_schema), 'newTables': sorted(set(after_schema) - set(before_schema)),
                  'changedTableDefinitions': sorted(t for t in before_schema if before_schema[t] != after_schema[t]),
                  'existingRowsPreserved': True, 'network': 'internal', 'image': image_id, 'at': now()}
        write_json(rehearsal / 'report.json', report)
        self.stage(f"isolated migration rehearsal passed ({len(report['newTables'])} new tables)")
        return report

    # -- shared: consistent checksummed checkpoint (versioned backup.py)
    def backup(self, stage, baseline_image_id):
        destination = self.checkpoint / stage
        app = inspect(APP)
        if app['Image'] != baseline_image_id:
            raise RuntimeError('Production image drift')
        if shutil.disk_usage(APP_DIR).free <= 4 * 1024 ** 3:
            raise RuntimeError('Backup headroom insufficient')
        destination.mkdir(mode=0o700)
        dump = destination / 'database.sql'
        command = ('MYSQL_PWD="$DB_PASSWORD" exec mysqldump --no-defaults --host="${DB_HOST:-mysql}" --port="${DB_PORT:-3306}" '
                   '--user="$DB_USERNAME" --single-transaction --quick --no-tablespaces --skip-lock-tables '
                   '--set-gtid-purged=OFF --hex-blob --routines --events --triggers "$DB_DATABASE"')
        with dump.open('xb') as out, (destination / 'database.sql.errors.private.log').open('xb') as err:
            subprocess.run(['docker', 'exec', APP, 'sh', '-c', command], stdout=out, stderr=err, check=True)
        with dump.open('rb') as stream:
            os.fsync(stream.fileno())
            stream.seek(-1024, 2)
            if b'Dump completed on' not in stream.read():
                raise RuntimeError('Database dump is incomplete')
        artifacts = {'database.sql': {'bytes': dump.stat().st_size, 'sha256': sha(dump)}}
        configuration = destination / 'configuration'
        configuration.mkdir(mode=0o700)
        for name in (*COMPOSE_FILES, '.env', 'frozen-release.json'):
            shutil.copy2(APP_DIR / name, configuration / name)
            (configuration / name).chmod(0o600)
        snapshots = configuration / 'overrides'
        snapshots.mkdir(mode=0o700)
        mounts = {}
        for index, mount in enumerate(app['Mounts']):
            if mount['Type'] != 'bind':
                continue
            if mount['RW'] or not Path(mount['Source']).is_file():
                raise RuntimeError('Unexpected writable or directory bind mount')
            snapshot = snapshots / str(index)
            shutil.copy2(mount['Source'], snapshot)
            snapshot.chmod(0o600)
            mounts[mount['Destination']] = {'source': mount['Source'], 'snapshot': str(snapshot), 'sha256': sha(snapshot)}
        with (destination / 'release-gates.tgz').open('xb') as gates:
            subprocess.run(['docker', 'exec', APP, 'tar', 'czf', '-', '-C', ROOT + '/storage/app', '.release-gates'],
                           stdout=gates, check=True)
        (destination / 'baseline.private.json').write_text(json.dumps(app))
        record = {'at_utc': now(), 'stage': stage, 'root': str(self.checkpoint), 'app_id': app['Id'],
                  'image': app['Config']['Image'], 'image_id': app['Image'], 'mounts': mounts, 'artifacts': artifacts,
                  'protected_services': {name: inspect(name)['Id'] for name in PROTECTED},
                  'note': 'Infra dashboard frozen Mixpost deployment checkpoint.'}
        write_json(destination / 'backup-record.json', record)
        for path in destination.rglob('*'):
            if path.is_file():
                path.chmod(0o600)
        return record

    # -- shared: data/schema/BIGINT gates
    def gates(self, label):
        state = {'database': self.php(TOOLS / 'data-fingerprint-all.php'), 'schema': self.php(TOOLS / 'schema-snapshot.php')}
        for key, value in state.items():
            (self.evidence / f'{label}-{key}.json').write_bytes(value)
            json.loads(value)
        checker = SOURCE / 'ops/upgrades/verify-facebook-insights-bigint.php'
        self.logged(['docker', 'cp', str(checker), APP + ':/tmp/verify-dashboard-facebook.php'], f'{label}-copy-bigint')
        result = output(['docker', 'exec', '-i', '-u', 'www-data', APP, 'php', '/tmp/verify-dashboard-facebook.php',
                         *BIGINT_FLAGS], input=BIGINT_EXPECTED.read_bytes())
        (self.evidence / f'{label}-facebook-bigint.json').write_bytes(result)
        summary = json.loads(result)
        if not summary['passed'] or summary['dates_verified'] != 91:
            raise RuntimeError('Facebook BIGINT preservation check failed')
        return {key: json.loads(value) for key, value in state.items()}

    def data_preserved(self, before, after, expected_schema):
        if expected_schema is None:
            return before == after
        if after['schema'] != expected_schema:
            return False
        return all(after['database'].get(table) == value for table, value in before['database'].items())

    def queues(self):
        return json.loads(self.php(TOOLS / 'queues.php'))

    def uploads(self):
        return json.loads(self.php(TOOLS / 'preflight-upload-state.php'))

    def busy(self):
        q, u = self.queues(), self.uploads()
        reasons = []
        if u['activeUploadSessions']:
            reasons.append(f"{u['activeUploadSessions']} active upload session(s)")
        if q['dueWithin15Minutes']:
            reasons.append(f"{q['dueWithin15Minutes']} publication(s) due within 15 minutes")
        if q['forcedWorkers']:
            reasons.append('forced Horizon workers')
        if sum(q['queues']['publish-post'].values()):
            reasons.append('publishing jobs queued')
        return reasons, q, u

    # -- stage 6: cutover
    def cutover(self, plan, record, tag, image_id, expected_schema):
        proof_path = self.checkpoint / 'validated/upload-gate.json'
        proof = read_json(proof_path)
        baseline = inspect(APP)
        if baseline['Image'] != record['imageId'] or proof['imageId'] != image_id or proof['baselineContainerId'] != baseline['Id']:
            raise DeployFailed('baseline-changed', 'The running app or release proof changed after validation')
        if baseline['Config']['Labels']['com.docker.compose.project.config_files'].split(',') != [str(APP_DIR / n) for n in COMPOSE_FILES]:
            raise DeployFailed('compose-layers', 'Unexpected effective Compose files')
        mounts = baseline['Mounts']
        if mount_inventory(mounts) != proof['mountInventory']:
            raise DeployFailed('mounts-changed', 'Mount inventory differs from the tested layout')
        mount_sources = {m['Destination']: Path(m['Source']) for m in mounts if m['Type'] == 'bind'}
        bindings = {dest: SOURCE / path for dest, path in plan['bindChanges'].items()}
        for dest, target in mount_sources.items():
            candidate = sha(bindings[dest]) if dest in bindings else sha(target)
            if candidate != proof['files'][dest]:
                raise DeployFailed('mounts-changed', f'Tested mount content changed for {dest}')
        protected = {name: inspect(name)['Id'] for name in PROTECTED}
        compose_before = self.config()
        write_json(self.checkpoint / 'compose-before.private.json', compose_before)
        old_ref, old_id = baseline['Config']['Image'], baseline['Image']
        legacy = self.evidence / 'legacy-storage'
        legacy.mkdir()
        down = legacy / 'down'
        backup_dir = self.checkpoint / 'drained'
        state = {'paused': False, 'mutated': False, 'replaced': False, 'safe': False, 'saved': None}

        def create(*extra):
            self.logged(self.compose + list(extra) + ['up', '--no-start', '--no-deps', '--pull', 'never', '--force-recreate', 'mixpost'],
                        'create-inert' if extra else 'create-normal')
            self.logged(['docker', 'cp', '-a', str(down), APP + ':' + ROOT + '/storage/framework/down'], 'restore-maintenance')
            for name, relative in (('sessions', 'storage/framework'), ('mixpost-media', 'storage')):
                if (legacy / name).exists():
                    self.logged(['docker', 'cp', '-a', str(legacy / name), APP + ':' + ROOT + '/' + relative + '/'], 'restore-' + name)
            self.logged(['docker', 'start', APP], 'start-container')

        def wait_for_processes():
            for _ in range(120):
                top = output(['docker', 'top', APP, '-eo', 'pid,comm,args']).decode()
                if all(process in top for process in PROCESSES):
                    return
                time.sleep(1)
            raise RuntimeError('Expected web, Reverb and Horizon processes did not start')

        def guard(label):
            self.logged(['docker', 'exec', APP, WRAPPER, '--check-release-only'], label)

        def restore_previous():
            saved = state['saved']
            configuration = backup_dir / 'configuration'
            for name in ('.env', *COMPOSE_FILES, 'frozen-release.json'):
                atomic(APP_DIR / name, (configuration / name).read_bytes())
            for dest in bindings:
                atomic(mount_sources[dest], Path(saved['mounts'][dest]['snapshot']).read_bytes())
            if state['replaced']:
                create()
                wait_for_processes()
                guard('rollback-guard')
                self.stage('rollback restored the previous image and configuration')

        LOCK_OWNED_BY_CALLER = LOCK.exists()
        if not LOCK_OWNED_BY_CALLER:
            raise DeployFailed('lock', 'The Mixpost deployment lock is not held')
        try:
            reasons, q, u = self.busy()
            write_json(self.evidence / 'queues-before.json', q)
            write_json(self.evidence / 'uploads-before.json', u)
            if reasons:
                raise DeployFailed('busy', 'Not starting maintenance: ' + '; '.join(reasons))
            self.progress('draining', 62)
            self.artisan('down', '--retry=30')
            state['paused'] = True
            self.logged(['docker', 'exec', APP, 'service', 'cron', 'stop'], 'stop-cron')
            self.artisan('horizon:pause')
            for _ in range(300):
                q = self.queues()
                if sum(item['reserved'] for item in q['queues'].values()) == 0:
                    break
                time.sleep(1)
            else:
                raise DeployFailed('drain-timeout', 'Active jobs did not drain within five minutes')
            write_json(self.evidence / 'queues-drained.json', q)
            reasons, q, u = self.busy()
            if reasons:
                raise DeployFailed('busy', 'New activity appeared during the drain: ' + '; '.join(reasons))
            self.stage('maintenance enabled and existing jobs drained')
            self.progress('checkpoint', 66)
            saved = self.backup('drained', old_id)
            state['saved'] = saved
            if sha(backup_dir / 'database.sql') != saved['artifacts']['database.sql']['sha256']:
                raise RuntimeError('Database checkpoint checksum mismatch')
            before = self.gates('before')
            if expected_schema is not None:
                rehearsal_before = read_json(self.checkpoint / 'rehearsal/before-schema.json')
                if before['schema'] != rehearsal_before:
                    raise DeployFailed('schema-drift', 'Production schema changed since the migration rehearsal')
            sessions = ROOT + '/storage/framework/sessions'
            if subprocess.run(['docker', 'exec', APP, 'test', '-d', sessions]).returncode == 0:
                self.logged(['docker', 'cp', '-a', APP + ':' + sessions, str(legacy / 'sessions')], 'save-sessions')
            media = ROOT + '/storage/mixpost-media'
            chunked = media + '/temp/chunked'
            if subprocess.run(['docker', 'exec', APP, 'test', '-d', chunked]).returncode == 0:
                # A fresh container may lack both parent directories until startup.
                for snapshot, location in ((legacy / 'mixpost-media', media),
                                           (legacy / 'mixpost-media/temp', media + '/temp')):
                    user, group, mode = output(['docker', 'exec', APP, 'stat', '-c', '%u %g %a', location]).decode().split()
                    snapshot.mkdir()
                    os.chown(snapshot, int(user), int(group))
                    snapshot.chmod(int(mode, 8))
                self.logged(['docker', 'cp', '-a', APP + ':' + chunked, str(legacy / 'mixpost-media/temp/chunked')], 'save-chunked')
            self.logged(['docker', 'cp', '-a', APP + ':' + ROOT + '/storage/framework/down', str(down)], 'save-maintenance')
            down.chmod(0o644)
            os.chown(down, 33, 33)
            self.stage('fresh checksummed database and rollback configuration checkpoint')
            self.progress('cutover', 72)
            gates_dir = Path(next(m['Source'] for m in mounts if m['Destination'] == ROOT + '/storage/app')) / '.release-gates'
            gate_target = gates_dir / (image_id.removeprefix('sha256:') + '.json')
            incoming = gates_dir / 'dashboard-incoming.tmp'
            shutil.copyfile(proof_path, incoming)
            incoming.chmod(0o644)
            os.replace(incoming, gate_target)
            state['mutated'] = True
            changes = 0
            for name in COMPOSE_FILES:
                target = APP_DIR / name
                text = target.read_bytes()
                count = text.count(old_ref.encode())
                if count:
                    atomic(target, text.replace(old_ref.encode(), tag.encode()))
                    changes += count
            if changes != 1:
                raise RuntimeError('Expected exactly one app image reference in the Compose files')
            for dest, path in bindings.items():
                atomic(mount_sources[dest], path.read_bytes())
            planned = json.loads(json.dumps(compose_before))
            planned['services']['mixpost']['image'] = tag
            if self.config() != planned:
                raise RuntimeError('Effective Compose differs from the planned image-only change')
            self.logged(['python3', str(VALIDATOR), '--image', tag, '--check-plan', str(proof_path)], 'production-promotion-check')
            self.stage('exact image passed the production promotion check')
            inert = self.evidence / 'inert-compose.yml'
            inert.write_text('services:\n  mixpost:\n    entrypoint: ["sleep", "infinity"]\n    command: []\n')
            state['replaced'] = True
            state['safe'] = True
            create('-f', str(inert))
            guard('guard-inert')
            self.progress('migrate', 78)
            state['safe'] = expected_schema is None
            self.logged(['docker', 'exec', APP, 'bash', '-euc',
                         "set -o pipefail; sed '/^service cron start/,$d' /usr/local/bin/start.sh | bash -e"], 'inert-initialize')
            after = self.gates('after-inert')
            if not self.data_preserved(before, after, expected_schema):
                state['safe'] = False
                raise DeployFailed('data-drift', 'Data or schema changed unexpectedly during initialization; '
                                   'left in maintenance for review', maintenance=True)
            if expected_schema is None:
                state['safe'] = True
            self.stage('inert initialization preserved existing data and the expected schema')
            self.progress('starting', 85)
            create()
            wait_for_processes()
            guard('guard-normal')
            final = self.gates('before-reopen')
            if not self.data_preserved(before, final, expected_schema):
                state['safe'] = False
                raise DeployFailed('data-drift', 'Data or schema changed during startup; left in maintenance for review',
                                   maintenance=True)
            current = inspect(APP)
            if current['Image'] != image_id or mount_inventory(current['Mounts']) != mount_inventory(mounts):
                raise RuntimeError('Runtime image or mounts differ from validation')
            if any(inspect(name)['Id'] != ident for name, ident in protected.items()):
                raise RuntimeError('Protected MySQL/Redis container identity changed')
            if networks(current) != networks(baseline):
                raise RuntimeError('Application networks changed')
            if environment(current) != environment(baseline):
                raise RuntimeError('Running environment differs from the previous release')
            test = SOURCE / 'ops/production-overrides/tests/MediaTemporaryPermissionsTest.php'
            self.logged(['docker', 'cp', str(test), APP + ':/tmp/MediaTemporaryPermissionsTest.php'], 'copy-media-permissions')
            self.logged(['docker', 'exec', '-u', 'www-data', APP, 'php', '/tmp/MediaTemporaryPermissionsTest.php'], 'media-permissions')
            if 'PASS media temporary create/write/read/cleanup' not in (self.evidence / 'media-permissions.private.log').read_text():
                raise RuntimeError('Application-user media permission verification missing')
            release = read_json(backup_dir / 'configuration/frozen-release.json')
            release.update(image=tag, imageId=image_id, previousImage=old_ref, previousImageId=old_id,
                           previousOverrideCommit=record.get('overrideCommit'), overrideCommit=plan['target'],
                           customizationCommit=plan['target'], evidenceCommit=plan['target'], parentFrozenImage=old_ref,
                           at=now(), updatedAt=now(), backupPath=str(self.checkpoint))
            if plan['imageFiles'] or plan['frontend']:
                release['imageBakedCustomizationCommit'] = plan['target']
            guard_record = release.setdefault('upgradeGuard', {})
            guard_record.update(imageId=image_id, gatePath=str(gate_target), validatorPath=str(VALIDATOR),
                                startupWrapperSha256=proof['files'][WRAPPER], gateSha256=sha(proof_path),
                                exactSourceChecks={k: v['checks'] for k, v in proof['suites'].items()},
                                evidencePath=str(proof_path.parent), auditPath=str(self.checkpoint))
            release['dashboardDeploy'] = {'checkpoint': str(self.checkpoint), 'base': plan['base'], 'target': plan['target'],
                                          'frontend': plan['frontend'], 'imageFiles': len(plan['imageFiles']),
                                          'bindChanges': sorted(plan['bindChanges']), 'migrations': plan['migrations'],
                                          'acceptancePending': True}
            atomic(APP_DIR / 'frozen-release.json', (json.dumps(release, indent=2) + '\n').encode())
            self.artisan('up')
            self.artisan('horizon:continue')
            state['paused'] = False
            self.stage('traffic and existing Horizon work resumed')
            self.progress('smoke', 90)
            smoke_failure = self.smoke(environment(current))
            if smoke_failure:
                if expected_schema is None:
                    self.artisan('down', '--retry=30')
                    state['paused'] = True
                    state['safe'] = True
                    raise DeployFailed('smoke-failed', 'Post-cutover smoke check failed: ' + smoke_failure)
                raise DeployFailed('smoke-failed', 'Post-cutover smoke check failed after migrations: ' + smoke_failure
                                   + '; not rolled back automatically')
            activation = {'imageId': image_id, 'image': tag, 'appId': current['Id'], 'protected': protected,
                          'oldImage': old_id, 'oldImageRef': old_ref, 'mountCount': len(mounts),
                          'databaseSha256': saved['artifacts']['database.sql']['sha256'],
                          'site': environment(current).get('APP_URL'), 'cutoverUtc': now(),
                          'schemaChanged': expected_schema is not None}
            write_json(self.evidence / 'activation.json', activation)
            return activation
        except Exception as error:
            rolled_back = False
            if state['mutated'] and (not state['replaced'] or state['safe']):
                try:
                    restore_previous()
                    rolled_back = True
                except Exception as rollback_error:  # keep maintenance on for a person
                    print(f'ROLLBACK FAILED: {rollback_error}', file=sys.stderr, flush=True)
                    raise DeployFailed('rollback-failed', f'{error}; automatic rollback also failed: {rollback_error}',
                                       maintenance=True) from error
            if state['paused'] and (not state['replaced'] or state['safe']):
                self.artisan('up')
                self.artisan('horizon:continue')
                if not state['replaced']:
                    self.logged(['docker', 'exec', APP, 'service', 'cron', 'start'], 'resume-cron')
                state['paused'] = False
            if isinstance(error, DeployFailed):
                error.rolled_back = error.rolled_back or rolled_back
                error.maintenance = error.maintenance or state['paused']
                raise
            raise DeployFailed('cutover-failed', str(error), rolled_back=rolled_back, maintenance=state['paused']) from error

    # -- quick post-reopen check, also used by acceptance
    def smoke(self, env):
        try:
            origin = env.get('APP_URL', '')
            health = http_get(origin, '/api/health')
            if health[0] != 200 or not json.loads(health[2]).get('ok'):
                return 'health endpoint'
            status, _, body = http_get(origin, browser_path(env, 'login'))
            if status != 200 or b'X Social' not in body:
                return 'sign-in page'
        except Exception as error:  # network/parse failures are smoke failures
            return f'{type(error).__name__}'
        return None

    # -- stage 7: post-reopen evidence (read-mostly, no production writes)
    def post_evidence(self, activation):
        # Full checkpoint readback into network-disabled MySQL.
        name = f'mixpost-dashboard-restore-{self.checkpoint.name}'[:60]
        volume, secret = name + '-data', os.urandom(24).hex()
        mysql_image = inspect('mixpost-mysql-1')['Image']
        def cleanup():
            subprocess.run(['docker', 'rm', '-f', name], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            subprocess.run(['docker', 'volume', 'rm', volume], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cleanup()
        try:
            subprocess.run(['docker', 'volume', 'create', volume], check=True, stdout=subprocess.DEVNULL)
            subprocess.run(['docker', 'run', '-d', '--name', name, '--network', 'none', '--memory', '1536m',
                            '--mount', f'type=volume,src={volume},dst=/var/lib/mysql', '-e', f'MYSQL_ROOT_PASSWORD={secret}',
                            '-e', 'MYSQL_DATABASE=restore', mysql_image, '--innodb-buffer-pool-size=256M'],
                           check=True, stdout=subprocess.DEVNULL)
            for _ in range(120):
                if subprocess.run(['docker', 'exec', name, 'sh', '-c', 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot restore -N -e "SELECT 1"'],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode == 0:
                    break
                time.sleep(1)
            else:
                raise RuntimeError('Restore MySQL did not start')
            with (self.checkpoint / 'drained/database.sql').open('rb') as dump:
                self.logged(['docker', 'exec', '-i', name, 'sh', '-c', 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot restore'],
                            'restore-check', stdin=dump)
            query = ("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE();"
                     "SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
                     "AND TABLE_NAME='mixpost_facebook_insights' AND COLUMN_NAME='value';")
            rows = output(['docker', 'exec', name, 'sh', '-c', f'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot restore -N -e "{query}"']
                          ).decode().splitlines()
        finally:
            cleanup()
        before_tables = len(read_json(self.evidence / 'before-schema.json'))
        write_json(self.evidence / 'fresh-restore-proof.json', {
            'passed': int(rows[0]) == before_tables and rows[1] == 'bigint\tNO', 'tables': int(rows[0]),
            'expectedTables': before_tables, 'signedBigIntNotNull': rows[1] == 'bigint\tNO', 'isolatedNetworkMode': 'none',
            'productionVolumes': False, 'dumpSha256': sha(self.checkpoint / 'drained/database.sql'), 'resourcesRemoved': True})
        self.stage('full database checkpoint restored into network-disabled MySQL')
        # Exact previous image archive for rollback.
        archive = self.checkpoint / 'previous-image.tar.gz'
        with archive.open('xb') as out:
            save = subprocess.Popen(['docker', 'save', activation['oldImageRef']], stdout=subprocess.PIPE)
            subprocess.run(['gzip', '-1'], stdin=save.stdout, stdout=out, check=True)
            if save.wait():
                raise RuntimeError('docker save failed for the previous image')
        archive.chmod(0o600)
        subprocess.run(['gzip', '-t', str(archive)], check=True)
        listing = output(['tar', '-tzf', str(archive)]).decode().splitlines()
        if 'manifest.json' not in listing:
            raise RuntimeError('Previous image archive has no manifest')
        write_json(self.evidence / 'previous-image-archive.json', {
            'image': activation['oldImageRef'], 'imageId': activation['oldImage'], 'archive': str(archive),
            'archiveSha256': sha(archive), 'entries': len(listing),
            'stillLoaded': inspect(activation['oldImageRef'])['Id'] == activation['oldImage']})
        self.stage('exact previous image archived for rollback')
        # Controlled storage probes as the application user.
        staged = PRO + '/src/Support/StagedFileTransfer.php'
        for label, script, args in (('upload-storage-probe', 'verify-upload-recovery-storage.php', []),
                                    ('local-storage-probe', 'verify-local-upload-storage.php', [staged])):
            self.logged(['docker', 'cp', str(SOURCE / 'ops/scripts' / script), f'{APP}:/tmp/{script}'], f'copy-{label}')
            result = output(['docker', 'exec', '-u', 'www-data', APP, 'php', f'/tmp/{script}', *args])
            (self.evidence / f'{label}.json').write_bytes(result.splitlines()[-1] + b'\n')
        self.stage('live storage recovery probes completed')

    # -- stage 8: read-only acceptance (run by checkpoint-maintenance)
    def accept(self):
        checks = {}

        def require(value, label):
            checks[label] = bool(value)
            if not value:
                raise RuntimeError(label)

        try:
            plan = read_json(self.checkpoint / 'plan.json')
            proof = read_json(self.checkpoint / 'validated/upload-gate.json')
            activated = read_json(self.evidence / 'activation.json')
            current = inspect(APP)
            record = read_json(APP_DIR / 'frozen-release.json')
            require(current['Image'] == activated['imageId'] == proof['imageId'] == record['imageId'], 'exact image running')
            labels = current['Config']['Labels']
            require(labels.get('com.ducatix.mixpost.overrides') == plan['target'] == record['overrideCommit']
                    and labels.get('com.ducatix.mixpost.frozen') == 'true', 'source label matches the release record')
            suites = proof['suites']
            prior = read_json(self.checkpoint / 'drained/configuration/frozen-release.json')
            previous = sum((prior.get('upgradeGuard', {}).get('exactSourceChecks') or {}).values())
            total = sum(item['checks'] for item in suites.values())
            require(proof['status'] == 'passed' and total >= max(previous, 1), f'{total} production-bound release checks')
            require(all(inspect(name)['Id'] == ident for name, ident in activated['protected'].items()), 'existing MySQL and Redis containers')
            require(mount_inventory(current['Mounts']) == proof['mountInventory'], f"all {activated['mountCount']} mounts preserved")
            baseline = json.loads((self.checkpoint / 'drained/baseline.private.json').read_text())
            require(networks(current) == networks(baseline), 'existing networks preserved')
            require(environment(current) == environment(baseline), 'environment unchanged')
            require(b'gate passed' in output(['docker', 'exec', APP, WRAPPER, '--check-release-only']), 'current startup guard')
            program = ('foreach(json_decode($argv[1], true) as $file=>$sha) { if (!is_readable($file) || '
                       'hash_file("sha256",$file)!==$sha) exit(1); } echo "PASS";')
            require(output(['docker', 'exec', '-i', '-u', 'www-data', APP, 'php', '-r', program, json.dumps(proof['files'])]) == b'PASS',
                    'mounted and baked source and asset fingerprints')
            load = lambda label, key: read_json(self.evidence / f'{label}-{key}.json')
            before = {k: load('before', k) for k in ('database', 'schema')}
            expected = read_json(self.checkpoint / 'rehearsal/expected-schema.json') if plan['migrations'] else None
            for label in ('after-inert', 'before-reopen'):
                state = {k: load(label, k) for k in ('database', 'schema')}
                require(self.data_preserved(before, state, expected), f'{label} data and schema')
            fb = json.loads(output(['docker', 'exec', '-i', '-u', 'www-data', APP, 'php', '/tmp/verify-dashboard-facebook.php',
                                    *BIGINT_FLAGS], input=BIGINT_EXPECTED.read_bytes()))
            require(fb['passed'] and fb['dates_verified'] == 91, 'signed BIGINT and 91 historical dates')
            schedule = output(['docker', 'exec', '-u', 'www-data', APP, 'php', 'artisan', 'schedule:list', '--no-ansi']).decode()
            require(all(term in schedule for term in SCHEDULES), 'story, inbox and refresh schedules')
            require(b'Horizon is running' in output(['docker', 'exec', '-u', 'www-data', APP, 'php', 'artisan', 'horizon:status']),
                    'Horizon running')
            top = output(['docker', 'top', APP, '-eo', 'pid,comm,args']).decode()
            require(all(p in top for p in ('cron', 'artisan reverb:start', 'nginx: master', 'php-fpm: master')),
                    'cron, Reverb, nginx and PHP-FPM')
            require((self.evidence / 'media-permissions.private.log').read_text().count('PASS media temporary create/write/read/cleanup') == 1,
                    'application user media permissions')
            env = environment(current)
            origin = env['APP_URL']
            require(self.smoke(env) is None, origin + ' health and X Social sign-in')
            status, _, body = http_get(origin, browser_path(env, 'forgot-password'))
            require(status == 200 and b'ForgotPassword' in body, origin + ' password recovery route')
            prefix = ASSETS + '/'
            assets = {p[len(prefix):]: h for p, h in proof['files'].items() if p.startswith(prefix)}
            served = all(hashlib.sha256(http_get(origin, '/vendor/mixpost/' + p)[2]).hexdigest() == h for p, h in assets.items())
            require(assets and served, f'{len(assets)} assets served byte-for-byte')
            for name in ('upload-storage-probe', 'local-storage-probe'):
                probe = read_json(self.evidence / f'{name}.json')
                require(probe['cleanupVerified'] and probe['bytesVerified'] >= 10485760
                        and probe.get('remoteWrites', probe.get('writes')) == 1, name)
            saved = read_json(self.checkpoint / 'drained/backup-record.json')
            dump = self.checkpoint / 'drained/database.sql'
            require(sha(dump) == saved['artifacts']['database.sql']['sha256'] == activated['databaseSha256'],
                    'checksummed production rollback database')
            restore = read_json(self.evidence / 'fresh-restore-proof.json')
            require(restore['passed'] and restore['dumpSha256'] == activated['databaseSha256'] and restore['resourcesRemoved']
                    and restore['isolatedNetworkMode'] == 'none', 'full checkpoint readback restore')
            image = read_json(self.evidence / 'previous-image-archive.json')
            require(image['imageId'] == activated['oldImage'] and image['stillLoaded']
                    and sha(image['archive']) == image['archiveSha256'], 'exact previous rollback image archive')
            report = {'state': 'accepted', 'passed': True, 'at': now(), 'checks': checks, 'imageId': activated['imageId'],
                      'image': activated['image'], 'previousImageId': activated['oldImage'], 'sourceCommit': plan['target'],
                      'baseCommit': plan['base'], 'frozenChecks': total, 'servedAssetsChecked': len(assets),
                      'databaseCheckpoint': str(dump), 'schemaChanged': bool(plan['migrations']),
                      'authenticatedBrowserVerified': False, 'liveStorageRecoveryVerified': True,
                      'note': 'Automated dashboard acceptance; authenticated browser checks are not part of it.'}
            write_json(self.checkpoint / 'accepted-report.json', report)
            print(json.dumps({'state': 'accepted', 'checks': len(checks), 'assets': len(assets)}))
            return 0
        except Exception as error:
            write_json(self.checkpoint / 'acceptance-failure.json', {'state': 'failed', 'checks': checks, 'failure': str(error)})
            print('Acceptance check failed: ' + str(error), file=sys.stderr)
            return 1

    # -- orchestration
    def run(self):
        self.evidence.mkdir(mode=0o700, exist_ok=True)
        result = {'ok': False, 'code': 'unknown', 'checkpoint': str(self.checkpoint), 'rollbackPerformed': False}
        serving_new = False
        try:
            self.progress('plan', 8)
            plan, record = self.plan()
            result.update(base=plan['base'], target=plan['target'], fromImage=record['imageId'])
            baseline = inspect(APP)
            if baseline['Image'] != record['imageId'] or baseline['Config']['Image'] != record['image']:
                raise Refused('unrecorded-release', 'The running container is not the release recorded in frozen-release.json; '
                              'reconcile it with the playbook first.')
            if plan['noop']:
                self.stage('no runtime changes between the running release and main')
                result.update(ok=True, code='no-runtime-changes', changed=False)
                return result
            reasons, _, _ = self.busy()
            if reasons:
                raise DeployFailed('busy', 'Publishing or upload activity: ' + '; '.join(reasons))
            self.check_patches(plan, record['imageId'])
            self.check_new_files(plan, record['imageId'])
            tag = image_id = None
            for attempt in range(1, 4):
                self.progress('build', 15 + attempt * 5)
                tag, image_id = self.build(plan, record, attempt)
                self.stage(f'candidate {tag} built ({image_id[7:19]})')
                self.progress('validate', 40)
                passed, asset_mismatch = self.validate(plan, tag)
                if passed:
                    break
                if not asset_mismatch:
                    raise DeployFailed('validation-failed', 'The frozen release validator failed; see evidence/validator.private.log')
                self.stage(f'attempt {attempt}: compiled assets were not reproducible; rebuilding')
            else:
                raise DeployFailed('validation-failed', 'Compiled assets did not reproduce after three builds')
            result.update(toImage=image_id, image=tag)
            self.stage('candidate passed the frozen release validator and register gate')
            expected_schema = None
            if plan['migrations']:
                self.progress('rehearse', 55)
                self.rehearse(plan, tag, image_id)
                expected_schema = read_json(self.checkpoint / 'rehearsal/expected-schema.json')
            activation = self.cutover(plan, record, tag, image_id, expected_schema)
            result['changed'] = True
            serving_new = True
            self.progress('evidence', 93)
            self.post_evidence(activation)
            self.progress('accept', 97)
            accept = subprocess.run(['python3', str(CHECKPOINT_TOOL), 'operation', self.checkpoint.name,
                                     '--acceptance', str(self.checkpoint / 'accepted-report.json'),
                                     '--verify', 'python3', str(Path(__file__).resolve()), 'accept',
                                     '--checkpoint', str(self.checkpoint)],
                                    stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
            (self.evidence / 'checkpoint-operation.private.log').write_text(accept.stdout)
            if accept.returncode or '"state": "accepted"' not in accept.stdout:
                raise DeployFailed('acceptance-failed', 'Final verification did not record state: accepted; production '
                                   'is serving the new release. See acceptance-failure.json.')
            release = read_json(APP_DIR / 'frozen-release.json')
            release['dashboardDeploy']['acceptancePending'] = False
            release['verifiedAt'] = now()
            atomic(APP_DIR / 'frozen-release.json', (json.dumps(release, indent=2) + '\n').encode())
            self.stage('final verification recorded state: accepted')
            result.update(ok=True, code='deployed', healthOk=True)
            return result
        except Refused as error:
            print(f'REFUSED ({error.code}): {error}', file=sys.stderr, flush=True)
            result.update(code='refused:' + error.code, message=str(error))
            return result
        except DeployFailed as error:
            print(f'FAILED ({error.code}): {error}', file=sys.stderr, flush=True)
            result.update(code=error.code, message=str(error), rollbackPerformed=error.rolled_back,
                          maintenance=error.maintenance)
            return result
        except Exception as error:
            print(f'FAILED: {type(error).__name__}: {error}', file=sys.stderr, flush=True)
            if serving_new:
                result.update(code='acceptance-failed', message='Production is serving the new release, but the '
                              f'post-cutover evidence step failed: {type(error).__name__}: {error}')
            else:
                result.update(code='failed', message=f'{type(error).__name__}: {error}')
            return result
        finally:
            result['finishedAt'] = now()
            write_json(self.checkpoint / 'result.json', result, mode=0o644)
            self.progress('done' if result['ok'] else 'failed', 100)


class _NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def browser_path(env, path):
    prefix = env.get('MIXPOST_CORE_PATH', '').strip('/')
    return '/' + (prefix + '/' if prefix else '') + path


def http_get(origin, path):
    request = Request(origin + path, headers={'Cache-Control': 'no-cache', 'User-Agent': 'infra-dashboard-mixpost-deploy'})
    try:
        response = build_opener(_NoRedirect).open(request, timeout=15)
    except HTTPError as error:
        response = error
    with response:
        return response.status, response.headers, response.read()


def acquire_lock(checkpoint):
    LOCK.mkdir(mode=0o700)
    write_json(LOCK / 'owner.json', {'checkpoint': str(checkpoint), 'pid': os.getpid(), 'started': now(),
                                    'owner': 'infra-dashboard'})


def release_lock():
    (LOCK / 'owner.json').unlink(missing_ok=True)
    LOCK.rmdir()


def main(argv=None):
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest='command', required=True)
    deploy = commands.add_parser('deploy', help='Plan, build, validate, cut over and accept (takes the Mixpost lock)')
    deploy.add_argument('--git-dir', required=True, type=Path)
    deploy.add_argument('--target', required=True)
    deploy.add_argument('--checkpoint', required=True, type=Path)
    deploy.add_argument('--progress', type=Path)
    plan = commands.add_parser('plan', help='Print the plan for a target without changing anything')
    plan.add_argument('--git-dir', required=True, type=Path)
    plan.add_argument('--target', required=True)
    plan.add_argument('--checkpoint', required=True, type=Path)
    accept = commands.add_parser('accept', help='Read-only final verifier (run by checkpoint-maintenance)')
    accept.add_argument('--checkpoint', required=True, type=Path)
    args = parser.parse_args(argv)
    if args.command == 'accept':
        return Deploy(args.checkpoint).accept()
    worker = Deploy(args.checkpoint, git_dir=args.git_dir, target=args.target,
                    progress=getattr(args, 'progress', None))
    worker.evidence.mkdir(mode=0o700, parents=True, exist_ok=True)
    if args.command == 'plan':
        try:
            plan_data, _ = worker.plan()
        except Refused as error:
            print(json.dumps({'refused': error.code, 'message': str(error)}))
            return 3
        print(json.dumps(plan_data, indent=2))
        return 0
    try:
        acquire_lock(worker.checkpoint)
    except FileExistsError:
        print('Another Mixpost operation holds ' + str(LOCK), file=sys.stderr)
        write_json(worker.checkpoint / 'result.json', {'ok': False, 'code': 'locked', 'finishedAt': now()}, mode=0o644)
        return 4
    try:
        result = worker.run()
    finally:
        release_lock()
    print(json.dumps(result), flush=True)
    return 0 if result['ok'] else 1


if __name__ == '__main__':
    sys.exit(main())
