#!/usr/bin/env node
"use strict";

// Fleet CI guard from DucatiXInc/Infra at ec96a960. Keep local to avoid cross-repository access.

// Offline check for direct submissions. Inspect each command independently so a
// flag on a second command, or in a comment, cannot satisfy the first one.
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import fs from "node:fs";
import path from "node:path";

const bucket = "gs://asset-assembler-iowa-ci-726324891913";
const flag = "--gcs-source-staging-dir";
const message = "Set " + flag + "=" + bucket + "/<prefix> or use the shared Iowa submission script in Infra for generated arguments.";
const source = /\.(?:bash|sh|zsh|ksh|py|[cm]?[jt]sx?|ya?ml|json|toml|ps1)$|(?:^|\/)(?:Makefile|Dockerfile)(?:\..*)?$/i;
const valueFlags = new Set(["--project", "--region", "--configuration", "--account",
  "--impersonate-service-account", "--billing-project", "--verbosity", "--format", "--access-token-file"]);

function hasStaging(args) {
  const paths = [];
  for (let i = 0; i < args.length; i++) {
    const arg = args[i];
    if (/^(?:\.\.\.|\$|%|\x60)/.test(arg)) return false;
    if (arg === "--" || arg === "--flags-file" || arg.startsWith("--flags-file=")) return false;
    if (arg === flag) paths.push(args[++i]);
    else if (arg.startsWith(flag + "=")) paths.push(arg.slice(flag.length + 1));
  }
  return paths.length === 1 && (paths[0] === bucket || paths[0]?.startsWith(bucket + "/"));
}

function unsafeCommand(words) {
  let k = 0;
  while (words[k]?.startsWith("--")) {
    if (words[k].startsWith("--flags-file")) return true;
    if (valueFlags.has(words[k])) k++;
    k++;
  }
  const group = words[k];
  const operation = words[k + 1];
  if (/^[$%{\x60]/.test(group)) return true;
  if (group !== "builds") return false;
  if (/^[$%{\x60]/.test(operation)) return true;
  return operation === "submit" && !hasStaging(words.slice(k + 2));
}

// Inspect the vector where it is constructed, even if it is executed later.
function checkArrays(text, errors) {
  const argv = /(?:\[\s*|(?:execFile|spawn|run|call)(?:Sync)?\s*\(\s*)["']gcloud["']\s*,\s*(?:\[\s*)?([^\]]*)\](\s*(?:\+|\.concat\s*\())?/g;
  for (const match of text.matchAll(argv)) {
    const args = match[1].split(",").map(arg => arg.trim()).filter(Boolean);
    const words = args.map(arg => {
      const literal = arg.match(/^(["'\x60])(.*)\1$/);
      return literal ? literal[2] : "$dynamic";
    });
    if (match[2]) words.push("$dynamic");
    if (unsafeCommand(words)) errors.push(text.slice(0, match.index).split("\n").length);
  }
  const dynamic = /(?:execFile|spawn)(?:Sync)?\s*\(\s*["']gcloud["']\s*,\s*(?!\s|\[)/g;
  for (const match of text.matchAll(dynamic)) errors.push(text.slice(0, match.index).split("\n").length);
}

function check(text) {
  const errors = [];
  checkArrays(text, errors);
  const lines = text.replace(/\r\n/g, "\n").split("\n");
  for (let i = 0; i < lines.length; i++) {
    const start = i + 1;
    let line = lines[i];
    if (/^\s*-?\s*(?:run|script):\s*>[-+]?\s*$/.test(line)) {
      const indent = lines[i + 1]?.match(/^\s*/)[0].length;
      if (!indent) continue;
      const block = [];
      while (i + 1 < lines.length && lines[i + 1].startsWith(" ".repeat(indent))) {
        block.push(lines[++i].trim());
      }
      if (block.length) errors.push(...check(block.join(" ")).map(n => n + start));
      continue;
    }
    while (/[\\\x60]$/.test(line) && i + 1 < lines.length) {
      line = line.replace(/[\\\x60]$/, "") + lines[++i];
    }
    // A workflow can quote the entire command as a scalar.
    line = line.replace(/^([\s-]*(?:run|script):\s*)(["'])(.*)\2\s*$/, "$1$3");
    line = line.replace(/^\s*(?:\w+\s+)?\w+\s*=\s*f?(["'\x60])(gcloud\s+.*)\1\s*;?$/, "$2");
    const shell = line.match(/(?:exec(?:Sync)?|system|run|call|check_output|check_call)\s*\(\s*f?(["'\x60])(gcloud\s+.*?)\1/);
    if (shell) line = shell[2];
    // Shell separators outside quotes, quoted arguments and comments.
    const tokens = line.match(/(?:[^\s;|&()#"'\\]+|"[^"]*"|'[^']*'|\\.)+|[;|&()]|#.*/g) || [];
    let words = [];
    function inspect() {
      for (let j = 0; j < words.length; j++) {
        if (words[j - 1] === "echo" || words[j - 1] === "printf") continue;
        if (!/(?:^|\/)gcloud(?:\.cmd)?$/.test(words[j])) continue;
        if (unsafeCommand(words.slice(j + 1))) errors.push(start);
      }
      words = [];
    }
    for (const token of tokens) {
      if (token.startsWith("#")) break;
      if (/^[;|&()]$/.test(token)) inspect();
      else words.push(token.replace(/['"]/g, ""));
    }
    inspect();
  }
  return errors.sort((a, b) => a - b);
}

function audit(root) {
  const files = execFileSync("git", ["ls-files", "-z", "--cached", "--others", "--exclude-standard"],
    { cwd: root, encoding: "utf8", maxBuffer: 16 * 1024 * 1024 }).split("\0");
  const findings = [];
  for (const file of files) {
    if (!source.test(file) && !file.startsWith("scripts/")) continue;
    const name = path.join(root, file);
    if (!fs.existsSync(name) || !fs.lstatSync(name).isFile()) continue;
    const text = fs.readFileSync(name, "utf8");
    if (!text.includes("gcloud")) continue;
    for (const line of check(text)) findings.push(file + ":" + line + " " + message);
  }
  return findings;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const findings = audit(path.resolve(process.argv[2] || path.join(path.dirname(fileURLToPath(import.meta.url)), "..")));
  if (findings.length) {
    console.error(findings.join("\n"));
    process.exitCode = 1;
  } else {
    console.log("Iowa Cloud Build source staging OK.");
  }
}

export { check, audit };
