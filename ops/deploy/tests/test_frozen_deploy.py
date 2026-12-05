#!/usr/bin/env python3
"""Offline tests for the dashboard deploy planner: what one click may and may not ship."""
import copy
import importlib.util
import json
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
spec = importlib.util.spec_from_file_location('frozen_deploy', ROOT / 'ops/deploy/frozen_deploy.py')
fd = importlib.util.module_from_spec(spec)
spec.loader.exec_module(fd)

REGISTER = json.loads((ROOT / 'docs/customizations/modifications.json').read_text())
MANIFEST = json.loads((ROOT / 'ops/production-overrides/deployment-manifest.json').read_text())


def plan(changes, old=None, new=None, old_manifest=None, new_manifest=None):
    return fd.classify(changes, old or REGISTER, new or REGISTER, old_manifest or MANIFEST, new_manifest or MANIFEST)


def first(items, **match):
    return next(item for item in items if all(item.get(k) == v for k, v in match.items()))


class PlannerTest(unittest.TestCase):
    def test_docs_and_tests_only_are_a_noop(self):
        result = plan([('M', 'docs/customizations/xsocial-auth.md'), ('M', 'ops/production-overrides/tests/MediaTemporaryPermissionsTest.php'),
                       ('M', 'src/Mixpost.php'), ('A', 'ops/deploy/frozen_deploy.py')])
        self.assertTrue(result['noop'])
        self.assertEqual(len(result['ignored']), 4)

    def test_auth_overlay_change_rebuilds_the_frontend(self):
        result = plan([('M', 'ops/production-overrides/pro-team/resources/js/Pages/Auth/xsocial/auth.css')])
        self.assertTrue(result['frontend'])
        self.assertFalse(result['noop'])
        self.assertIn('resources/js/Pages/Auth/xsocial/auth.css', result['frontendFiles'])

    def test_frontend_file_list_change_is_a_frontend_rebuild(self):
        new = copy.deepcopy(REGISTER)
        removed = new['frontendBuildFiles'].pop()
        result = plan([('D', 'ops/production-overrides/pro-team/' + removed)], new=new)
        self.assertTrue(result['frontend'])
        self.assertEqual(result['removedFrontendFiles'], [removed])

    def test_unregistered_overlay_is_refused(self):
        with self.assertRaises(fd.Refused) as caught:
            plan([('A', 'ops/production-overrides/pro-team/resources/js/Pages/Dashboard.vue')])
        self.assertEqual(caught.exception.code, 'unregistered-overlay')

    def test_image_baked_php_is_copied_into_the_image(self):
        baked = first(REGISTER['overrides'], delivery='frozen-image', source='ops/production-overrides/BlueskyOAuthClient.php')
        result = plan([('M', baked['source'])])
        self.assertEqual(result['imageFiles'], [{'source': baked['source'], 'container': baked['container']}])
        self.assertEqual(result['migrations'], [])

    def test_image_baked_migration_requires_the_rehearsal(self):
        migration = next(o for o in REGISTER['overrides'] if '/database/migrations/' in o['container'])
        result = plan([('M', migration['source'])])
        self.assertEqual(result['migrations'], [migration['container']])

    def test_mounted_migration_also_requires_the_rehearsal(self):
        migration = next(o for o in REGISTER['overrides']
                         if '/database/migrations/' in o['container'] and o.get('delivery') != 'frozen-image')
        result = plan([('M', migration['source'])])
        self.assertEqual(result['migrations'], [migration['container']])
        self.assertEqual(result['bindChanges'], {migration['container']: migration['source']})

    def test_bind_override_change_is_a_mounted_file_change(self):
        bound = next(o for o in REGISTER['overrides'] if o.get('delivery') != 'frozen-image')
        result = plan([('M', bound['source'])])
        self.assertEqual(result['bindChanges'], {bound['container']: bound['source']})

    def test_startup_guard_and_infrastructure_are_refused(self):
        for path in REGISTER['infrastructureFiles']:
            with self.assertRaises(fd.Refused) as caught:
                plan([('M', path)])
            self.assertEqual(caught.exception.code, 'infrastructure')

    def test_modified_patch_needs_the_already_applied_check(self):
        result = plan([('M', 'ops/production-patches/bluesky-grant-client-7.8.0.patch')])
        self.assertEqual(result['patchChecks'], ['ops/production-patches/bluesky-grant-client-7.8.0.patch'])
        self.assertTrue(result['noop'])

    def test_new_patch_or_patch_tooling_is_refused(self):
        for change in (('A', 'ops/production-patches/bluesky-grant-client-7.8.0.patch'), ('M', 'ops/comment-sync/apply.py')):
            with self.assertRaises(fd.Refused) as caught:
                plan([change])
            self.assertEqual(caught.exception.code, 'image-patch')

    def test_register_structure_change_is_refused(self):
        new = copy.deepcopy(REGISTER)
        new['overrides'][0]['delivery'] = 'frozen-image' if new['overrides'][0].get('delivery') != 'frozen-image' else 'bind'
        with self.assertRaises(fd.Refused) as caught:
            plan([('M', 'docs/customizations/modifications.json')], new=new)
        self.assertEqual(caught.exception.code, 'register-structure')

    def test_mount_set_change_is_refused(self):
        new_manifest = copy.deepcopy(MANIFEST)
        new_manifest['overrides'].pop()
        with self.assertRaises(fd.Refused) as caught:
            plan([], new_manifest=new_manifest)
        self.assertEqual(caught.exception.code, 'mount-set')

    def test_removed_baked_file_is_refused(self):
        baked = first(REGISTER['overrides'], delivery='frozen-image')
        with self.assertRaises(fd.Refused) as caught:
            plan([('D', baked['source'])])
        self.assertEqual(caught.exception.code, 'image-file-removed')

    def test_unregistered_production_override_is_refused(self):
        with self.assertRaises(fd.Refused) as caught:
            plan([('A', 'ops/production-overrides/NewThing.php')])
        self.assertEqual(caught.exception.code, 'unregistered-override')

    def test_tonights_sign_in_change_plans_as_a_frontend_release(self):
        # The diff between the running release (0f1ed63) and main on December 5, 2026.
        changes = [('M', 'docs/customizations/modifications.json'), ('M', 'docs/customizations/xsocial-auth.md'),
                   ('M', 'ops/production-overrides/pro-team/resources/js/Pages/Auth/ForgotPassword.vue'),
                   ('M', 'ops/production-overrides/pro-team/resources/js/Pages/Auth/xsocial/Layout.vue'),
                   ('A', 'ops/production-overrides/pro-team/resources/js/Pages/Auth/xsocial/ducati-x.svg'),
                   ('M', 'ops/production-patches/bluesky-grant-client-7.8.0.patch')]
        result = plan(changes)
        self.assertTrue(result['frontend'])
        self.assertEqual(result['imageFiles'], [])
        self.assertEqual(result['bindChanges'], {})
        self.assertEqual(result['patchChecks'], ['ops/production-patches/bluesky-grant-client-7.8.0.patch'])

    def test_patch_targets_and_path_safety(self):
        text = (ROOT / 'ops/production-patches/bluesky-grant-client-7.8.0.patch').read_text()
        targets = fd.patch_targets(text)
        self.assertTrue(targets)
        self.assertTrue(all(t.startswith('src/') for t in targets))
        for bad in ('/etc/passwd', '../x', ''):
            with self.assertRaises(fd.Refused):
                fd.safe_relative(bad)
        self.assertEqual(fd.safe_relative('src/A.php'), 'src/A.php')

    def test_data_preservation_rules(self):
        worker = fd.Deploy('/tmp/unused-checkpoint')
        before = {'database': {'a': 1}, 'schema': {'a': 'x'}}
        self.assertTrue(worker.data_preserved(before, json.loads(json.dumps(before)), None))
        self.assertFalse(worker.data_preserved(before, {'database': {'a': 2}, 'schema': {'a': 'x'}}, None))
        expected = {'a': 'x', 'b': 'y'}
        grown = {'database': {'a': 1, 'b': 0}, 'schema': expected}
        self.assertTrue(worker.data_preserved(before, grown, expected))
        self.assertFalse(worker.data_preserved(before, {'database': {'a': 2, 'b': 0}, 'schema': expected}, expected))
        self.assertFalse(worker.data_preserved(before, {'database': {'a': 1}, 'schema': {'a': 'x'}}, expected))


if __name__ == '__main__':
    unittest.main()
