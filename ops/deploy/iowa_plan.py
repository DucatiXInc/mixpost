"""Build an Iowa release request from the exact main checkout and serving commit."""
import base64
import json
import re
import subprocess
import sys

import frozen_deploy as frozen


def git(*args):
    return subprocess.check_output(["git", *args], cwd=frozen.SOURCE)


def request(base, target):
    if not all(re.fullmatch(r"[a-f0-9]{40}", value) for value in (base, target)):
        raise ValueError("Full serving and requested commits required")
    if git("rev-parse", "HEAD").decode().strip() != target:
        raise ValueError("Checkout differs from the requested commit")
    git("merge-base", "--is-ancestor", base, target)
    rows = git("diff", "--name-status", "--no-renames", "-z", base, target).decode().split("\0")
    changes = [(rows[i], rows[i + 1]) for i in range(0, len(rows) - 1, 2) if rows[i]]

    def load(commit, path):
        return json.loads(git("show", f"{commit}:{path}"))

    plan = frozen.classify(changes, load(base, frozen.REGISTER), load(target, frozen.REGISTER),
                           load(base, frozen.MANIFEST), load(target, frozen.MANIFEST))
    if any(plan[k] for k in ("frontend", "imageFiles", "migrations", "patchChecks")):
        raise ValueError("Image, frontend, patch or migration changes require the coordinated Iowa procedure")
    if any(path.startswith(("ops/production-patches/", "ops/comment-sync/")) for path in plan["ignored"]):
        raise ValueError("Production tooling changed. Review the Iowa release procedure.")
    # Send only registered bind bytes, never a checkout or executable deploy script.
    binds = {}
    for destination, path in plan["bindChanges"].items():
        if not destination.endswith(".php") or not path.endswith(".php"):
            raise ValueError("Only existing PHP overrides are eligible on Iowa")
        binds[destination] = base64.b64encode(git("show", f"{target}:{path}")).decode("ascii")
    return {"base": base, "target": target, "binds": binds}


if __name__ == "__main__":
    try:
        print(json.dumps(request(*sys.argv[1:])))
    except (ValueError, frozen.Refused) as exc:
        sys.exit(str(exc))
