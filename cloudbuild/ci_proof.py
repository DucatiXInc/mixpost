"""Reuse only a completed Cloud Build check for the exact source under test."""
import json
import os
import re
import subprocess
import sys
import urllib.request
from pathlib import Path
from urllib.parse import parse_qs, quote, urlencode, urlsplit

REPO = "DucatiXInc/mixpost"
CONNECTION = ""
JOBS = ["mixpost-cloud-check"]
STATE = Path("/ci-proof")
BUCKET = "asset-assembler-iowa-ci-726324891913"
BUILD = re.compile(r"/cloud-build/builds;region=us-central1/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})")


def request(url, token, data=None):
    headers = {"Content-Type": "application/json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    with urllib.request.urlopen(urllib.request.Request(url, data, headers), timeout=12) as response:
        return json.load(response)


def access():
    return subprocess.check_output(["gcloud", "auth", "print-access-token"], text=True, timeout=15).strip()


def github(path):
    token = None
    if CONNECTION:
        token = request(f"https://cloudbuild.googleapis.com/v2/{CONNECTION}:accessReadToken", access(), b"{}")["token"]
    return request(f"https://api.github.com/repos/{REPO}/{path}", token)


def proof(job, build, data=None):
    # Immutable objects. The account has access only inside its job's folder.
    name = f"{job}-proofs/{build}.json"
    if data is None:
        path = f"storage/v1/b/{BUCKET}/o/{quote(name, safe='')}?alt=media"
    else:
        query = urlencode(dict(name=name, uploadType="media", ifGenerationMatch=0))
        path = f"upload/storage/v1/b/{BUCKET}/o?{query}"
        data = json.dumps(data).encode()
    return request("https://storage.googleapis.com/" + path, access(), data)


def identity(header, commit, sha, pr):
    # Raw commit headers preserve parents even in a shallow checkout.
    if not re.fullmatch("[0-9a-f]{40}", sha):
        return None
    tree = re.match(r"tree ([0-9a-f]{40})\n", header)
    parents = re.findall(r"^parent ([0-9a-f]{40})$", header, re.M)
    if not tree:
        return None
    if len(parents) != 2 or (parents[1] if pr else commit) != sha:
        return None
    return dict(tree=tree[1], base=parents[0], head=parents[1])


def current(number, head):
    pull = github(f"pulls/{int(number)}")
    latest = pull["head"]["sha"]
    if (pull["number"] == int(number) and pull["state"] == "open"
            and re.fullmatch("[0-9a-f]{40}", latest) and latest != head):
        raise SystemExit(f"Superseded PR #{number}. New head {latest}. No coverage recorded.")


def verified(job, source):
    head = source["head"]
    name = f"{job}-pr (asset-assembler)"
    query = urlencode(dict(check_name=name, filter="latest"))
    checks = github(f"commits/{head}/check-runs?{query}")["check_runs"]
    if len(checks) != 1:
        return None
    check = checks[0]
    if (check["name"] != name or check["app"]["id"] != 10529 or check["head_sha"] != head
            or check["status"] != "completed" or check["conclusion"] != "success"):
        return None
    url = urlsplit(check["details_url"])
    match = BUILD.fullmatch(url.path)
    if (not match or url.scheme != "https" or url.netloc != "console.cloud.google.com"
            or parse_qs(url.query).get("project") not in (["726324891913"], ["asset-assembler"])):
        return None
    build = match[1]
    if proof(job, build) == dict(version=1, job=job, source=source, build=build):
        return build
    return None


def run(action):
    trigger = os.environ["CI_TRIGGER"]
    pr = trigger.endswith("-pr")
    job = trigger[:-3] if pr else trigger
    if job not in JOBS:
        return
    record = STATE / "source.json"
    if action == "publish":
        if pr and record.is_file():
            build = os.environ["CI_BUILD"]
            proof(job, build, dict(version=1, job=job, source=json.loads(record.read_text()), build=build))
            print(f"Recorded PR coverage for {build}.")
        return

    sha = os.environ["CI_HEAD"]
    if pr:
        current(os.environ["CI_PR"], sha)
    elif os.environ.get("CI_BRANCH") != "main":
        return
    source = identity((STATE / "header").read_text(), (STATE / "commit").read_text().strip(), sha, pr)
    if not source:
        return
    if pr:
        record.write_text(json.dumps(source))
        return
    build = verified(job, source)
    if build:
        (STATE / "reuse").write_text(build)
        print(f"Reusing successful PR build {build} for exact tree {source['tree']}.")
    else:
        print("No matching successful PR proof. Running checks.")


if __name__ == "__main__":
    try:
        run(sys.argv[1])
    except (OSError, KeyError, TypeError, ValueError, subprocess.SubprocessError) as error:
        print(f"PR proof unavailable ({type(error).__name__}). No reuse.")
