"""Fail before reuse if a new test falls outside this repository's runners."""
import re
import subprocess
import unittest

TEST = re.compile(r"(?:\.(?:test|spec)\.[cm]?[jt]sx?|Test\.(?:php|mjs|py)|(?:^|/)test_\w+\.py|[-_]test\.py)$")
RUNNERS = re.compile(
    r"cloudbuild/test_ci_\w+\.py|"
    r"tests/.+Test\.php|ops/deploy/tests/test_\w+\.py|ops/x-reply-sync/next-check\.test\.mjs|"
    r"ops/production-overrides/tests/PageViewTrackingTest\.mjs"
)


PORTABLE = {
    "ops/comment-sync/tests/SnapshotTest.php",
    "ops/production-overrides/tests/BlueskyPatchApplicationTest.py",
    "ops/production-overrides/tests/CustomizationRegisterTest.py",
    "ops/production-overrides/tests/FrozenUploadReleaseGateTest.py",
    "ops/production-overrides/tests/HealthEndpointTest.php",
    "ops/production-overrides/tests/ManagesTwitterResourcesTest.php",
    "ops/production-overrides/tests/PeachyPostVersionContentTest.php",
    "ops/production-overrides/tests/PostFailureExplanationTest.php",
    "ops/production-overrides/tests/TwitterAnalyticsCadenceTest.php",
    "ops/production-overrides/tests/TwitterMediaPatchApplicationTest.py",
    "ops/production-overrides/tests/YoutubeAudienceQueueHookTest.php",
    "ops/production-overrides/tests/YoutubeAudienceReportTest.php",
    "ops/production-overrides/tests/YoutubeAudienceSnapshotTest.php",
}

# Require an exact Pro frontend, installed dependencies or a specific release
# rehearsal (including historical version compatibility). Never glob-exempt
# this directory. Every additional test needs an explicit decision.
CANDIDATE_ONLY = {
    "ops/comment-sync/tests/BroadcastTest.mjs",
    "ops/comment-sync/tests/DatabaseTest.php",
    "ops/comment-sync/tests/ReplyTargetTest.mjs",
    "ops/production-overrides/tests/BlueskyClientTransitionTest.php",
    "ops/production-overrides/tests/BlueskyPublishingResilienceTest.php",
    "ops/production-overrides/tests/ChunkedUploadRecoveryTest.php",
    "ops/production-overrides/tests/FacebookInsightsBigIntTest.php",
    "ops/production-overrides/tests/FacebookPostInsightsTest.php",
    "ops/production-overrides/tests/GoogleStorageDiskTest.php",
    "ops/production-overrides/tests/ImportedThumbnailReuseTest.php",
    "ops/production-overrides/tests/InstagramContainerTest.php",
    "ops/production-overrides/tests/InstagramPublishingRecoveryIntegrationTest.php",
    "ops/production-overrides/tests/InstagramPublishingRecoveryTest.php",
    "ops/production-overrides/tests/InstagramStoryCaptureIntegrationTest.php",
    "ops/production-overrides/tests/InstagramStoryCaptureMySqlTest.php",
    "ops/production-overrides/tests/InstagramStoryCaptureTest.php",
    "ops/production-overrides/tests/LocalMediaStagingIntegrationTest.php",
    "ops/production-overrides/tests/LocalMediaStagingTest.php",
    "ops/production-overrides/tests/MediaTemporaryPermissionsTest.php",
    "ops/production-overrides/tests/PostFailureNotificationTest.php",
    "ops/production-overrides/tests/Pro753CompatibilityTest.php",
    "ops/production-overrides/tests/Pro760CompatibilityTest.php",
    "ops/production-overrides/tests/Pro770CollaboratorValidationTest.php",
    "ops/production-overrides/tests/Pro780CompatibilityTest.php",
    "ops/production-overrides/tests/SocialVideoDurationTest.php",
    "ops/production-overrides/tests/SocialVideoPreflightTest.php",
    "ops/production-overrides/tests/ThreadsManagesContainerTest.php",
    "ops/production-overrides/tests/TwitterMediaReadCostTest.php",
    "ops/production-overrides/tests/TwitterMediaReadIntegrationTest.php",
    "ops/production-overrides/tests/TwitterProcessingRecoveryIntegrationTest.php",
    "ops/production-overrides/tests/TwitterProcessingRecoveryTest.php",
    "ops/production-overrides/tests/TwitterUsageControlsTest.php",
    "ops/production-overrides/tests/V7PublishingCompatibilityTest.php",
    "ops/production-overrides/tests/VideoDisplayAspectRatioTest.php",
    "ops/production-overrides/tests/VideoDisplayUploadIntegrationTest.php",
    "ops/production-overrides/tests/VideoUploadAssetsTest.mjs",
    "ops/production-overrides/tests/VideoUploadNetworkErrorsTest.mjs",
    "ops/production-overrides/tests/VideoUploadQueueRecoveryTest.mjs",
    "ops/production-overrides/tests/WorkspaceSwitchTest.php",
    "ops/production-overrides/tests/XSocialAppleRoutesTest.php",
    "ops/production-overrides/tests/XSocialAppleSignInTest.php",
    "ops/production-overrides/tests/XSocialRootPathsTest.php",
}

class Inventory(unittest.TestCase):
    def test_tracked_suites_have_a_runner(self):
        paths = subprocess.check_output(["git", "ls-files", "-z"]).decode().split("\0")
        from pathlib import Path
        scripts = "\n".join(Path("cloudbuild", name).read_text()
                            for name in ("portable.sh", "frozen.sh"))
        for test in PORTABLE:
            self.assertIn(Path(test).name, scripts)
            self.assertIn(test, paths)
        paths = set(paths) - PORTABLE - CANDIDATE_ONLY
        missing = sorted(p for p in paths if TEST.search(p) and not RUNNERS.fullmatch(p))
        self.assertEqual(missing, [], "Wire each new test into CI or document its separate runner")
