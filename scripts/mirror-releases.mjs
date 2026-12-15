// Gives the mirror a GitHub release for every version in its CHANGELOG.md
// that does not have one yet, tagged v<version>, with that version's
// changelog section as the notes. A tag the mirror lacks is made at its main,
// which has just been synced. Only versions this repository has tagged
// (run from its checkout, with tags) are released. Files that
// ASSETS(version) names are attached.
//
//   GH_REPO=owner/name GH_TOKEN=… node scripts/mirror-releases.mjs <mirror working tree> [--dry-run]
//
// Releases are created oldest first, so the newest ends up as "Latest".

import { execFileSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import { join, resolve } from "node:path";

import { ASSETS } from "./old-brand.mjs";

const mirror = resolve(process.argv[2] ?? "");
const DRY_RUN = process.argv.includes("--dry-run");
const gh = (args, input) =>
  execFileSync("gh", args, { encoding: "utf8", input, stdio: ["pipe", "pipe", "inherit"] });

const existing = new Set(
  gh(["api", "--paginate", `repos/${process.env.GH_REPO}/releases?per_page=100`, "--jq", ".[].tag_name"])
    .split("\n")
    .filter(Boolean),
);

const changelog = readFileSync(join(mirror, "CHANGELOG.md"), "utf8");
const sections = changelog
  .split(/^## /m)
  .slice(1)
  .map((part) => {
    const newline = part.indexOf("\n");
    const version = part.slice(0, newline).trim().replace(/^\[?v?([^\]\s]+).*$/, "$1");
    return { version, notes: part.slice(newline + 1).trim() };
  })
  .filter(({ version }) => /^\d+\.\d+\.\d+/.test(version));

const compare = (a, b) => {
  const [x, y] = [a, b].map((v) => v.split(/[.-]/).map((n) => Number(n) || 0));
  for (let i = 0; i < Math.max(x.length, y.length); i++) {
    if ((x[i] ?? 0) !== (y[i] ?? 0)) return (x[i] ?? 0) - (y[i] ?? 0);
  }
  return 0;
};

const tagged = new Set(
  execFileSync("git", ["tag", "-l", "v*"], { encoding: "utf8" }).split("\n").filter(Boolean),
);
const wanted = sections
  .filter(({ version }) => tagged.has(`v${version}`) && !existing.has(`v${version}`))
  .sort((a, b) => compare(a.version, b.version));
for (const { version, notes } of wanted) {
  const tag = `v${version}`;
  console.log(`${DRY_RUN ? "would release" : "release"} ${tag}`);
  if (DRY_RUN) continue;
  const assets = (ASSETS?.(version, mirror) ?? []).filter((file) => existsSync(file));
  // --target only applies when the tag does not exist yet.
  gh(["release", "create", tag, ...assets, "--title", tag, "--target", "main", "--notes-file", "-"], notes);
}
if (wanted.length === 0) console.log("Every version has its release.");
