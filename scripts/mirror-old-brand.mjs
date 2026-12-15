// Turns a checkout of this repository into its copy under the previous brand:
// every tracked file, with the brand renamed in its path and its text
// (old-brand.mjs), except what only this repository needs (SKIP).
//
//   node scripts/mirror-old-brand.mjs <checkout> <mirror working tree>
//
// The mirror's working tree is replaced, apart from .git and KEEP: files the
// mirror holds in its own brand and that are never copied over. Prints the
// old-brand text of the checkout's last commit subject, for the sync commit.

import { execFileSync } from "node:child_process";
import {
  cpSync,
  existsSync,
  mkdirSync,
  readdirSync,
  readFileSync,
  rmSync,
  statSync,
  chmodSync,
  writeFileSync,
} from "node:fs";
import { dirname, join, resolve } from "node:path";

import { adjust, FORMAT, KEEP, toOldBrand } from "./old-brand.mjs";

const [src, dst] = process.argv.slice(2).map((path) => path && resolve(path));
if (!src || !dst) throw new Error("usage: mirror-old-brand.mjs <checkout> <mirror>");

// Only this repository publishes, mirrors and checks the brand. The copy runs
// no Actions and takes no dependency updates.
const SKIP = new Set([
  ".github/dependabot.yml",
  ".github/workflows/mirror.yml",
  ".github/workflows/release.yml",
  "scripts/check-brand.mjs",
  "scripts/mirror-old-brand.mjs",
  "scripts/mirror-releases.mjs",
  "scripts/old-brand.mjs",
  "scripts/publish-alias.mjs",
]);

const git = (cwd, args) => execFileSync("git", args, { cwd, encoding: "utf8" });

// Clear the mirror's tree, keeping .git and what it holds in its own brand.
const kept = new Set([...KEEP].filter((path) => existsSync(join(dst, path))));
for (const entry of readdirSync(dst)) {
  if (entry === ".git") continue;
  if ([...kept].some((path) => path.split("/")[0] === entry)) continue;
  rmSync(join(dst, entry), { recursive: true, force: true });
}
for (const path of kept) {
  const folder = dirname(path);
  if (folder === ".") continue;
  for (const entry of readdirSync(join(dst, folder))) {
    const inside = join(folder, entry);
    if (!kept.has(inside)) rmSync(join(dst, inside), { recursive: true, force: true });
  }
}

for (const path of git(src, ["ls-files", "-z"]).split("\0").filter(Boolean)) {
  if (SKIP.has(path)) continue;
  const target = toOldBrand(path);
  if (kept.has(target)) continue;
  mkdirSync(dirname(join(dst, target)), { recursive: true });
  const bytes = readFileSync(join(src, path));
  if (bytes.includes(0)) {
    cpSync(join(src, path), join(dst, target));
    continue;
  }
  const text = adjust(path, toOldBrand(bytes.toString("utf8"), path));
  writeFileSync(join(dst, target), text);
  // Keep the executable bit (bin/ scripts).
  chmodSync(join(dst, target), statSync(join(src, path)).mode);
}

// The new name is a different length: tables and wrapped lines move.
if (FORMAT) {
  const [cmd, ...args] = FORMAT(src);
  execFileSync(cmd, args, { cwd: dst, stdio: ["ignore", "ignore", "inherit"] });
}

console.log(toOldBrand(git(src, ["log", "-1", "--format=%s"]).trim()));
