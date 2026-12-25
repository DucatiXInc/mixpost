#!/usr/bin/env node
"use strict";

// Fleet CI guard from DucatiXInc/Infra at 40fdc36b. Keep local to avoid cross-repository access.

// Offline check for direct submissions. Inspect each command independently so a
// flag on a second command, or in a comment, cannot satisfy the first one.
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import fs from "node:fs";
import path from "node:path";

const bucket = "gs://asset-assembler-iowa-ci-726324891913";
const flag = "--gcs-source-staging-dir";
const message = "Set " + flag + "=" + bucket + "/<prefix> or use the shared Iowa submission script in Infra.";
const source = /\.(?:bash|sh|zsh|ksh|py|[cm]?[jt]sx?|ya?ml|json|toml|ps1)$|(?:^|\/)(?:Makefile|Dockerfile)(?:\..*)?$/i;

function hasStaging(args) {
  const paths = [];
  for (let i = 0; i < args.length; i++) {
    const arg = args[i];
    if (arg === "--" || arg === "--flags-file" || arg.startsWith("--flags-file=")) return false;
    if (arg === flag) paths.push(args[++i]);
    else if (arg.startsWith(flag + "=")) paths.push(arg.slice(flag.length + 1));
  }
  return paths.length === 1 && (paths[0] === bucket || paths[0]?.startsWith(bucket + "/"));
}

// Match literal argument lists passed to subprocess.run or child_process.
function checkArrays(text, errors) {
  const argv = /(?:execFile|spawn|run|check_call|check_output|Popen|call)(?:Sync)?\s*\(\s*\[?\s*["']gcloud["']\s*,\s*\[?\s*["']builds["']\s*,\s*["']submit["']([^\]]*)\]/g;
  for (const match of text.matchAll(argv)) {
    const args = match[1].split(",").map(arg => arg.trim().replace(/^["'`]|["'`]$/g, ""));
    if (!hasStaging(args)) errors.push(text.slice(0, match.index).split("\n").length);
  }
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
    const shell = line.match(/(?:exec(?:Sync)?|system|run|call|check_output|check_call)\s*\(\s*(["'`])([^"'`]+)\1/);
    if (shell && shell[2].includes("gcloud")) line = shell[2];
    // Shell separators outside quotes, quoted arguments and comments.
    const tokens = line.match(/(?:[^\s;|&()#"'\\]+|"[^"]*"|'[^']*'|\\.)+|[;|&()]|#.*/g) || [];
    let words = [];
    function inspect() {
      for (let j = 0; j < words.length; j++) {
        if (words[j - 1] === "echo" || words[j - 1] === "printf") continue;
        if (!/(?:^|\/)gcloud(?:\.cmd)?$/.test(words[j])) continue;
        let k = j + 1;
        while (words[k]?.startsWith("--")) {
          if (!words[k].includes("=") && words[k + 1] && !words[k + 1].startsWith("-")) k++;
          k++;
        }
        if (words[k] === "builds" && words[k + 1] === "submit" && !hasStaging(words.slice(j + 1))) {
          errors.push(start);
        }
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
    if (!text.includes("gcloud") || !text.includes("submit")) continue;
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
