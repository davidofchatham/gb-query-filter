# Coding standards

Read before writing code and again at review time by the standards reviewer, on top of `CLAUDE.md` and `CONTEXT.md`. It is an index, not a second rulebook: a rule with an owner is listed here as the consequence a reviewer checks, with a pointer to the owner, and the rule's own text stays there. Written out in full are the code-comment rule, the rules that have no other home, and the judgment checks that no harness can run.

## Text style

Owned outside this repo by the maintainer and copied here verbatim, so edit no line of the list. Check each against the diff.

- Prose in a changed file is one paragraph per line, as are GitHub issue and PR bodies and comments. Table rows and list items keep one line each, and code blocks stay as written. Commit messages, code comments, and docblocks stay wrapped, in the file's existing style or else the language's usual one.
- All prose (docs, comments, commit messages), and every new or renamed identifier, uses American English.
- A list of three or more uses the Oxford comma, in "and" and "or" lists alike.
- New or changed user-facing prose (README, docs, admin help text, and CHANGELOG copy) does not use the em dash as sentence punctuation. "No choice" dropdown options framed like "— Select —" (WordPress style) are allowed. Code comments, commit bodies, and PR bodies are exempt.
- "&" appears only in Title Case or ALL CAPS text; sentence case writes "and".
- These rules apply to text being written or edited anyway; untouched lines are not rewritten for style unless asked.

## Rules owned elsewhere

Check each against the diff. The owner decides what the rule says.

| What the reviewer checks | Owner |
|---|---|
| `composer lint` passes. A failing gate is a blocker, and its checks are not restated here. `tools/hooks/pre-commit` runs it on staged PHP; its header says how to install it. | `phpcs.xml` |
| The three security invariants hold: no privilege leak, no filtering an unconnected loop, and no filtering on a field the block does not own. | `CONTEXT.md` §Security invariants |
| A change to how `Filters` writes query args only narrows the loop, keeps render-surface §11 passing, and adds a §11 row for any new arg. | `CONTEXT.md` §Security invariants (invariant 1), ADR-0004 |
| Any control or output added or modified meets the accessibility gate. A miss is a blocker. | `CONTEXT.md` §Accessibility, ADR-0003 |
| Settings are read through `Settings`, filter params through `Params`, and the targeting decision is made only in `Targeting::match()`. | `CONTEXT.md` §Architecture |
| Block attribute defaults do not change, attributes are registered in PHP only, and the PHP and editor-script translations of old blocks agree. | `CONTEXT.md` §Non-obvious gotchas |
| The upstream PR never carries the update checker. | `CONTEXT.md` §Non-obvious gotchas |
| Fork-only paths are not mixed into a core-path commit, and fork-only lines in shared files carry `[fork]`. | `CLAUDE.md` §Commit hygiene for upstream PRs |
| A change to how a filter control behaves (its choices, counts, empty options, reset, or announcements) follows the shared filter rules. | The maintainer's private shared reference, `practices/filter-controls.md`; without access to it, ADR-0003 |
| Every cited id carries its marker: `FW-n`, `#n`, or `<feature-slug>/NN`. | `docs/agents/issue-tracker.md` |
| A committed file never cites a `.scratch/` or `.claude/` path. | `docs/agents/issue-tracker.md`; `tools/guards/check-private-citations.sh` |
| Committed text passes the PII guard. | `CLAUDE.md` §Spec lifecycle; `tools/guards/check-tracked-pii.sh` |
| `[Unreleased]` in `CHANGELOG.md` is the difference from the last release, not a work log. | `CLAUDE.md` §Working style |
| A new or re-signatured symbol in unreleased work says `@since Unreleased`. | This file, §New code says `@since Unreleased` |

## Rules with no other home

### New code says `@since Unreleased`

A symbol that is new, or whose signature changes, while its release sits under `## [Unreleased]` in `CHANGELOG.md` carries `@since Unreleased`, not a guessed version. The release commit replaces each with the version that section is renamed to. Existing tags are never rewritten. `scripts/check-release.sh`, which `.github/workflows/release.yml` runs, fails a tag build that still has one.

## Code comments

**A comment states the CURRENT rule and its reason, once, as short as it stays true.** Keep every invariant, every "never X, because Y" guard, and anything a doc points at (a "see `fn()`'s PHPDoc" citation makes that docblock load-bearing). Cut what only explains how the code got here: what it replaced, what a draft did, which release fixed what. `git log -S` finds that. The test: would the sentence be true had the instance never happened? Cite `FW-n` or `#n` only where it points to live work or a decision, never as provenance. An id may close a `@since` line, or label a test that guards against a regression, as a lookup key after one clause of what changed; the story behind it stays in the commit and the CHANGELOG. One reason gets stated once; other sites point to it.

**A comment that states a rule another site owns may MOVE to the owner** (an invariant migrates to PHPDoc on the enforcing class, or to a named `CONTEXT.md` anchor), leaving a pointer. Relocation, never duplication. Trim only a comment the diff already touches; whole-file passes only when asked.

## Judgment checks no harness runs

### A change to a shared helper is checked at every function that uses it

Follow a changed helper, constant, or config key into each function that reads it, not only the call site the issue names. A caller the change reaches by a path the issue never mentions is where the regression shows up. The shared pieces are `Params`, `Settings`, `Targeting::match()`, and `Target`. The targeting rule also has a JS copy in `assets/js/gbqf-frontend.js`.

### A change to how filter state is read is checked on every route it arrives by

Name each route the input takes to the changed code and check them all: flat and scoped URL params, full page load and AJAX, Meta Box and ACF fields, the GB 1.x and 2.0+ query hooks, and the no-JavaScript form submit. The usual miss is AJAX, which no fixture covers.

### A change the browser runs is smoke-tested

A change to `assets/js/`, or to the data PHP hands the editor script (its inline `window.GBQF_*` values), records a run of `tools/browser-smoke/` and its result. The PHP harness sees neither. The run's setup and page-cache step are in `tools/browser-smoke/README.md`.

### A claim about runtime behavior rests on a measurement or an assertion

Each sentence the diff adds about what the code does at runtime (in the CHANGELOG, a doc, a PHPDoc, or a test) traces to a run in the change's own record or to a harness assertion. A consequence that only follows from reading the code is flagged: say it was not measured, measure it, or drop it. A known false proof: under wp-cli every "this loop was not filtered" check passes vacuously.

### A `require` or `include` of a `.distignore` path is `file_exists`-guarded

A path `.distignore` excludes is present in the dev checkout and absent from the released ZIP, so an unguarded `require` of it works locally and fatals on every install. The guard carries a comment saying the build strips the path. To sweep: `grep -rnE "'[^']*(scripts|tools|docs|vendor)/" --include=*.php includes gb-query-filter.php` lists every single-quoted path under those roots in shipped PHP, so it finds a path assigned to a variable and required on a later line. Each hit that reaches a `require` or `include`, directly or through a variable, needs its guard; a hit in a comment does not. A double-quoted path, or any other excluded root, needs its own pattern.

### A hand-vendored library lives in `libs/`

A library dropped in by hand, such as Plugin Update Checker, goes in `libs/<lib>/`, never the root `vendor/`, which means Composer-managed. It is runtime-required, so it is never excluded from the build; an exclusion that must spare it is root-anchored.

### A data migration gates on the data, never on the version

A migration runs when the old shape is found, not on a `version_compare` against the stored version. The testbed runs the working copy, whose stored version may already equal the dev version, so a version-gated branch would be skipped there and look dead while it runs in production, or the reverse. Reason about an install upgrading from a released version. There is no upgrade function: the model is the read-time fallback in `Blocks::effective_taxonomies()`.

## Judgment checks owned elsewhere

Each is one line here. The owner holds the rule.

- A new or changed fixture seeds so that a filter silently falling back to "no filter" gives a different row count. Owner: `tools/fixtures/query-filters/README.md` §The fixture.

## Do not flag

A reviewer has flagged each of these wrongly. A new entry needs the same history, one line, and its owner.

- Per-page repetition in the `tools/fixtures/query-filters/` scripts (page lookups, block builders, one section per page) and short names such as `$am`. Each page copies the nearest one on purpose, so a reader can diff two pages, and the smell baseline (Duplicated Code, Mysterious Name) is not applied there. Flagged on the #12 review. Owner: this file.
