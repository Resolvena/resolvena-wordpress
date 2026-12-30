// The previous brand, and how text written for Resolvena is turned into text
// for it. Used by mirror-old-brand.mjs (the repository in the old brand's
// organization).
//
// This file and check-brand.mjs are the only files in the repository that
// name the old brand (check-brand.mjs enforces it).

export const OLD = { lower: "goya24", title: "Goya24", upper: "GOYA24", org: "Goya-24" };
export const NEW = { lower: "resolvena", title: "Resolvena", upper: "RESOLVENA", org: "Resolvena" };

// This repository, and its copy under the old brand.
export const REPOSITORY = "Resolvena/resolvena-wordpress";
export const MIRROR = "Goya-24/goya24-wordpress";

// Prose writes the old brand in lower case: Markdown and text files, comment
// lines, and package descriptions. Everywhere else (code, config) the name
// keeps its case: ResolvenaMessenger → Goya24Messenger, resolvena → goya24.
const PROSE_FILE = /(\.(md|txt)|^LICENSE)$/;
const PROSE_LINE =
  /^\s*(\*|\/\/|\/\*|#)|"description":|^msgid |\b(__|_e|_x|_n|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(/;
const NOT_PROSE = /Text Domain:|Contributors:|@package/;
const FIRST_ARG = /\b(__|_e|_x|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\( 'Resolvena',/g;
const PROSE_WORD = /(^|[\s>("'])Resolvena(?=[\s,.;!?)<]|:(?!:)|$)/g;
const KEEP_TITLE =
  /(Copyright \([cC]\) \d{4} |© |"author": "|"name": "|Author:\s+|@return |@package )Resolvena\b/g;

const lowerInProse = (line) =>
  line
    .replace(FIRST_ARG, `$1( '${OLD.lower}',`)
    .replace(KEEP_TITLE, `$1${OLD.title}`)
    .replace(PROSE_WORD, `$1${OLD.lower}`);

/** Old-brand text for `text`, the content of the file at `path` if given. */
export function toOldBrand(text, path = "") {
  const prose = PROSE_FILE.test(path.split("/").pop());
  return text
    .replaceAll(REPOSITORY, MIRROR)
    // Sibling repositories and the organization profile.
    .replaceAll(`${NEW.org}/${NEW.lower}-`, `${OLD.org}/${OLD.lower}-`)
    .replaceAll(`${NEW.org}/.github`, `${OLD.org}/.github`)
    .replaceAll(`github.com/${NEW.org}`, `github.com/${OLD.org}`)
    .split("\n")
    .map((line) =>
      !NOT_PROSE.test(line) && (prose || PROSE_LINE.test(line)) ? lowerInProse(line) : line,
    )
    .join("\n")
    .replaceAll(NEW.title, OLD.title)
    .replaceAll(NEW.upper, OLD.upper)
    .replaceAll(NEW.lower, OLD.lower);
}

/** Per-file changes on top of toOldBrand for the mirror's copy. */
export function adjust(path, text) {
  // The copy does not carry the brand check.
  if (path === ".github/workflows/ci.yml") {
    return text.replace("\n      - name: Brand check\n        run: node scripts/check-brand.mjs\n", "");
  }
  // The directory listing and the Plugins screen use the titled name.
  // Prose elsewhere still lower-cases the brand, as this copy always has.
  if (path === "resolvena.php") {
    text = text.replace(/Plugin Name:\s+goya24/, "Plugin Name:       Goya24");
  }
  if (path === "readme.txt") {
    text = text.replace(/^=== goya24 ===/m, "=== Goya24 ===");
  }
  // Persian writes the old brand's name in Persian script.
  if (/\.po$/.test(path)) {
    return text
      .split("\n")
      .map((line) =>
        /[\u0600-\u06FF]/.test(line) || line === 'msgstr "Goya24"'
          ? line.replace(/\bGoya24\b/g, "\u06AF\u0648\u06CC\u0627\u06F2\u06F4")
          : line,
      )
      .join("\n");
  }
  return text;
}

// Files the mirror keeps in its own brand and the sync never overwrites:
// the directory listing's banner, icon and screenshots, and the admin mark.
export const KEEP = new Set([
  ".wordpress-org/banner-1544x500.png",
  ".wordpress-org/banner-772x250.png",
  ".wordpress-org/icon-128x128.png",
  ".wordpress-org/icon-256x256.png",
  ".wordpress-org/icon.svg",
  ".wordpress-org/screenshot-1.png",
  ".wordpress-org/screenshot-2.png",
  ".wordpress-org/screenshot-3.png",
  ".wordpress-org/screenshot-4.png",
  "admin/goya24-mark.svg",
]);

// The compiled translations are rebuilt from the copy's .po files by the
// mirror workflow (msgfmt), not formatted here.
export const FORMAT = null;

// The plugin zip, built in the copy by its own bin/build-zip.sh.
export const ASSETS = (_version, mirror) => [`${mirror}/build/goya24.zip`];
