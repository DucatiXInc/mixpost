import unittest
from ci_groups import ALL, select


class Selection(unittest.TestCase):
    def test_uncertainty_requires_full_coverage(self):
        for change in ([], ["future/file"], ["package-lock.json"], ["cloudbuild/check.yaml"]):
            self.assertEqual(select(change), ALL)

    def test_focused_and_mixed_changes(self):
        self.assertEqual(select(['ops/comment-sync/src/foo.php']), {'comments'})
        self.assertEqual(select(['ops/x-reply-sync/file', 'ops/production-overrides/YoutubeAudienceReport.php']), {'youtube', 'twitter'})
