"""Offline tests for the exact source and completed-check requirements."""
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import ci_proof as ci

JOB = ci.JOBS[0]
BUILD = "42a1210d-f1d7-4f73-95cf-53f30367f052"
BASE, HEAD, TREE, MAIN = (c * 40 for c in "abcd")
HEADER = f"tree {TREE}\nparent {BASE}\nparent {HEAD}\n"
SOURCE = ci.identity(HEADER, MAIN, MAIN, False)
CHECK = dict(name=JOB+"-pr (asset-assembler)", app=dict(id=10529), head_sha=HEAD,
             status="completed", conclusion="success",
             details_url=f"https://console.cloud.google.com/cloud-build/builds;region=us-central1/{BUILD}?project=726324891913")


class ProofTest(unittest.TestCase):
    def test_matching_source(self):
        self.assertEqual(ci.identity(HEADER, MAIN, HEAD, True), SOURCE)
        self.assertIsNone(ci.identity(HEADER, MAIN, HEAD, False))
        self.assertIsNone(ci.identity(HEADER.split("parent")[0], MAIN, MAIN, False))
        self.assertIsNone(ci.identity(HEADER + f"parent {MAIN}\n", MAIN, MAIN, False))
        self.assertNotEqual(ci.identity(HEADER.replace(TREE, HEAD), MAIN, MAIN, False), SOURCE)

    def test_check_and_proof_must_both_match(self):
        def lookup(checks, **changes):
            obj = dict(version=1, source=SOURCE, build=BUILD, job=JOB)
            with patch.object(ci, "github", return_value=dict(check_runs=checks)), \
                    patch.object(ci, "proof", return_value={**obj, **changes}):
                return ci.verified(JOB, SOURCE)
        self.assertEqual(lookup([CHECK]), BUILD)
        for changes in (dict(name="other"), dict(head_sha=MAIN), dict(app=dict(id=1)),
                        dict(conclusion="failure"), dict(status="in_progress"),
                        dict(details_url=CHECK["details_url"].replace("726324891913", "other"))):
            self.assertIsNone(lookup([{**CHECK, **changes}]))
        self.assertIsNone(lookup([]))
        self.assertIsNone(lookup([CHECK, CHECK]))
        for key in SOURCE:
            self.assertIsNone(lookup([CHECK], source={**SOURCE, key: "wrong"}))
        self.assertIsNone(lookup([CHECK], build="wrong"))
        self.assertIsNone(lookup([CHECK], job="wrong"))

    def test_stale_open_head(self):
        with patch.object(ci, "github", return_value=dict(number=5, state="open", head=dict(sha=HEAD))):
            ci.current("5", HEAD)
            with self.assertRaises(SystemExit):
                ci.current("5", MAIN)

    def test_main_only_and_miss(self):
        with tempfile.TemporaryDirectory() as directory, patch.object(ci, "STATE", Path(directory)), \
                patch.dict(os.environ, CI_TRIGGER=JOB, CI_HEAD=MAIN, CI_BRANCH="other", CI_BEFORE=BASE), \
                patch.object(ci, "verified", return_value=None) as verify:
            (ci.STATE / "header").write_text(HEADER)
            (ci.STATE / "commit").write_text(MAIN)
            ci.run("plan")
            verify.assert_not_called()
            os.environ["CI_BRANCH"] = "main"
            ci.run("plan")
            self.assertFalse((ci.STATE / "reuse").exists())
            verify.return_value = BUILD
            ci.run("plan")
            self.assertEqual((ci.STATE / "reuse").read_text(), BUILD)


if __name__ == "__main__":
    unittest.main()
