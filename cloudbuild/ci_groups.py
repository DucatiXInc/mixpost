"""Select only proven narrow PR changes. Missing history and weekly builds run all."""
import os
from pathlib import Path
import re
import subprocess

ALL = {'youtube', 'content', 'comments', 'twitter'}
RULES = (
    (r"ops/production-overrides/(?:tests/)?YoutubeAudience\w+\.php", {'youtube'}),
    (r"ops/production-overrides/(?:tests/)?(?:ManagesTwitter|Twitter)\w+\.php", {'twitter'}),
    (r"ops/(?:x-reply-sync/.+|production-patches/x-inbox-.+)", {'twitter'}),
    (r"ops/comment-sync/.+", {'comments'}),
    (r"ops/production-overrides/(?:tests/)?(?:PeachyPostVersionContent|PostFailureExplanation)(?:Test)?\.php", {'content'}),
    (r"(?:docs/.+\.md|README\.md)", set()),
)


def select(changes):
    if not changes:
        return ALL
    selected = set()
    for path in changes:
        for pattern, groups in RULES:
            if re.fullmatch(pattern, path):
                selected.update(groups)
                break
        else:
            return ALL
    return selected


def changes():
    if not os.environ["CI_TRIGGER"].endswith("-pr"):
        return []
    try:
        paths = subprocess.check_output(
            ["git", "diff", "--no-renames", "--name-only", "-z", "HEAD^1", "HEAD", "--"]
        ).decode().split("\0")[:-1]
    except (UnicodeError, subprocess.CalledProcessError):
        return []
    return paths if all(Path(p).is_file() for p in paths) else []


if __name__ == "__main__":
    groups = sorted(select(changes()))
    print("Additional suites:", groups)
    Path("/ci-proof/groups").write_text("".join(g + "\n" for g in groups))
