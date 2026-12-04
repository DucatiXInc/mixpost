#!/usr/bin/env python3
"""Stage the X Social sign-in sources onto an isolated Mixpost Pro Team package."""
import argparse
import json
import shutil
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OVERLAYS = ROOT / 'ops/production-overrides/pro-team'
REGISTER = ROOT / 'docs/customizations/modifications.json'


def frontend_files(root=ROOT):
    return json.loads((root / REGISTER.relative_to(ROOT)).read_text())['frontendBuildFiles']


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('package', type=Path)
    package = parser.parse_args().package.resolve()
    composer = package / 'composer.json'
    if not composer.is_file() or json.loads(composer.read_text()).get('name') != 'inovector/mixpost-pro-team':
        parser.error('expected a licensed Mixpost Pro Team package checkout')

    paths = frontend_files()
    for page in ('Login.vue', 'ForgotPassword.vue', 'ResetPassword.vue'):
        if not (package / 'resources/js/Pages/Auth' / page).is_file():
            parser.error(f'upstream auth page {page} was moved or removed; review the overlay')

    for name in paths:
        target = package / name
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(OVERLAYS / name, target)
    print(f'Staged {len(paths)} X Social auth files in {package}')


if __name__ == '__main__':
    main()
