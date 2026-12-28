# Browser smoke run (FW-9)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is not corrected when code later moves. Cite it for provenance, never as a statement of how the code works now. For current state read [CONTEXT.md](../../CONTEXT.md), the [ADRs](../adr/), and the code.

**Provenance.** A spec from a 2026-12-21 grilling session and its four tickets, landed by 2026-12-28 (last commit `6488848`). They were private local files; they are lifted here whole, headings demoted one level. Links were repaired when lifted.

---

## Browser smoke run

Status: ready-for-agent

### Problem

The `query-filters` fixtures cover the PHP side over HTTP and keep `enableAjax` false. The AJAX path, `assets/js/gbqf-frontend.js`, and the editor sidebar have no automated coverage. 0.6.0 changed all three, and open bugs #4, #5 and #13 sit in the first two.

### Decisions (grilling session, 2026-12-21)

- **Job:** a regression net. Pass/fail assertions and a non-zero exit code, so a later JS edit that brings back the fetch race, a double announcement, or focus lost to `<body>` fails the run. A hand-run checklist is not enough.
- **Local only.** GitHub-hosted runners cannot reach the WSL/Docker env, and no workflow has a WP stack. A CI run would need its own WP stack, so it is out of scope. Not a release gate: optional, run after any change to `assets/js/` or the editor block. Revisit gating once all four tickets have landed and the run has proven stable.
- **Order:** the #4 announcer and focus cases first (already proven by hand), then front-end basics, then the editor sidebar. FW-9 stays open until all three areas are covered.
- **A flaky case is dropped, not held for.** If a case cannot be made stable, drop it and record why here.
- **Driver:** `playwright` pinned to 1.63.0 (the version sibling plugins already run), a local dev dependency under `tools/browser-smoke/`, a fork-only path. It has its own `package.json` and a committed lockfile; `node_modules` is gitignored; the repo root keeps its no-build-process rule. It reuses the shared browser cache at `%LOCALAPPDATA%\ms-playwright`; if that lacks the build 1.63.0 wants, one `npx playwright install chromium` adds it. `playwright-cli` (global, `npm install -g @playwright/cli@latest`) is optional and for interactive authoring only: it has no documented assertions, exit codes, MutationObserver access, or Node API.
- **Runs on Windows** against `https://testbed.test`: the hosts entry and the mkcert CA are Windows-side, and a browser in WSL has neither. Invoked with `node` from Windows, separate from `run.sh` (WSL-only). It assumes the fixtures are seeded (`run.sh --seed`).
- **Fixtures:** reuse `gbqf-paging` (loop `gbqf-loop-paging`, AJAX on, 4 posts at 1 per page). Add a page only when a case needs different content.
- **Assertions:** the announcer asserts exactly one write to `.gbqf-status` within a 2 s settle window, plus the final text. No millisecond pin on the debounce.
- **Race and no-loop cases use request interception**, not network throttling: hold the first AJAX response until the second has landed; fulfill with HTML lacking the loop and expect a full submit.
- **Editor case** creates its own throwaway post, trashes it in teardown, and logs in as `admin`/`admin` (public on purpose per the env docs). It never touches seeded fixture pages.
- **Docs when ticket 01 lands:** FW-9's `Progress:` says the harness and the #4 cases exist; `CONTEXT.md`'s testing section gets a `[fork]` one-line pointer; the setup details live in `tools/browser-smoke/README.md`.
- **Reset-link focus (ticket 02, 2026-12-28):** activating Reset is a plain navigation, so it has no focus behavior of ours to guard. The case covers Reset hiding while focused instead (focus moves to the form).

### Tickets

1. ticket 01: harness plus the cases proven by hand.
2. ticket 02: Reset-link focus, older-response-last race, no-loop full submit.
3. ticket 03: Apply, auto-apply, Reset, pagination reset, no console errors.
4. ticket 04: insert, configure, save, reload.

### Original sketch (kept for the cases)

- Front end: filter with Apply, auto-apply, Reset, and pagination reset. Assert the rendered rows and the URL, and no console errors.
- Editor: insert the block, add a taxonomy and a custom field, save, reload.
- **First case, from #4 (2026-12-19):** a one-off script proved these by hand against `https://testbed.test/gbqf-paging/`:
  - Set the search input to "Alp", press Enter, 50 ms later set "Bravo" and press Enter. After 2 s the `.gbqf-status` region holds "Showing 1 result", and a MutationObserver on it saw exactly one write, about 700 ms after the last swap lands.
  - The URL carries only the "Bravo" search, and focus is still on the input.
  - Focus a link inside `#gbqf-loop-paging`, search for a nonsense term, and expect "No results found" with `document.activeElement` the loop (`DIV#gbqf-loop-paging`), never `<body>`.

---

## Browser smoke harness and the proven #4 announcer cases

Status: done (659af30, f015ffd)

Blocked by: none

### Context

First slice of the browser smoke run (above); read its Decisions section first. Builds the harness and the cases already proven by hand against `https://testbed.test/gbqf-paging/` (AJAX on, 4 posts at 1 per page).

### Scope

- `tools/browser-smoke/`: `package.json` pinning `playwright` 1.63.0, a committed lockfile, `node_modules` gitignored, a `README.md` (Windows-only, assumes `run.sh --seed`, `admin`/`admin`, the one-time `npx playwright install chromium` if the cache lacks the build).
- A runner that launches Chromium against `https://testbed.test`, runs the cases, prints only failures and a total, and exits 1 on any failure.
- Case A: set the search input to "Alp", press Enter, 50 ms later set "Bravo" and press Enter. After a 2 s settle, `.gbqf-status` holds "Showing 1 result" and a MutationObserver saw exactly one write. The URL carries only the "Bravo" search and focus is still on the input.
- Case B: focus a link inside `#gbqf-loop-paging`, search for a nonsense term, and expect "No results found" with `document.activeElement` the loop (`DIV#gbqf-loop-paging`), never `<body>`.
- Prove the net catches regressions: temporarily break the debounce or focus rescue in `assets/js/gbqf-frontend.js` and confirm the run fails, then revert.

### Acceptance

`node` run from Windows passes on current `main`, fails when the announcer or focus handling is broken, and the docs are updated: FW-9 `Progress:` (harness and the #4 cases exist), a `[fork]` one-line testing pointer in `CONTEXT.md`.

### Comments

Resolution: harness in `tools/browser-smoke/` (`node run.js`), cases A and B pass 3 of 3 runs. Regression proof: disabling the focus rescue fails B (focus on `BODY`); removing the abort and both `clearTimeout(announceTimer)` calls fails A (2 writes, stale URL). Both reverted. Notes: playwright 1.63.0 wanted chromium build 1243, absent from the cache, so `npx playwright install chromium` ran once. Case B submits with `form.requestSubmit()`, because typing in the input would move focus off the loop link.

---

## Browser smoke: announcer edge cases

Status: done (9644c4e)

Blocked by: 01

### Context

Second slice of the browser smoke run (above). These cases were not proven by the hand script. Per the spec, a case that cannot be made stable is dropped and the reason recorded in the spec.

### Scope

- Reset-link focus: activate the Reset link and assert where focus lands.
- Older response last: with request interception, hold the first AJAX response until the second has landed, then assert the results and URL match the final control state.
- No matching loop: fulfill the AJAX request with HTML lacking `#gbqf-loop-paging` and expect a full-page submit.

### Acceptance

All three pass on current `main` and fail when the behavior they guard is broken, or are dropped with the reason in the spec.

### Comments

Resolution: cases C, D and E in `tools/browser-smoke/run.js`; 5 cases pass 3 of 3 runs, and each new one fails with its behavior broken (focus move removed; abort removed; no-loop response ignored). "Activate the Reset link" became "Reset hides while focused": activating it is a plain navigation (see the spec decision). Case D holds the request, not the response, because `route.fetch()` does not trust mkcert.

---

## Browser smoke: front-end basics

Status: done (c3aa749)

Blocked by: 01

### Context

Third slice of the browser smoke run (above). Covers `gbqf-frontend.js` beyond the announcer. Reuse `gbqf-paging`; add a fixture page only where a case needs different content.

### Scope

- Filter with Apply, auto-apply, Reset, and pagination reset (the FW-5 page-key behavior in a real browser).
- Assert the rendered rows and the URL for each, and no console errors across the run.

### Acceptance

Each case passes on current `main`. Any new fixture page is added to `manifest.php` and does not disturb the PHP-side assertions in `verify.php`.

### Comments

**Resolution:** cases F to I in `tools/browser-smoke/run.js` (auto-apply, Apply, Reset, pagination reset), console and page errors fail the run, new `gbqf-basics` fixture page (manifest v14). All 9 cases pass.

---

## Browser smoke: editor sidebar

Status: done (f38d82a, 6488848)

Blocked by: 01

### Context

Last slice of the browser smoke run (above), and the most brittle: it drives the block editor. The editor block is `assets/js/gbqf-query-filter-block.js`.

### Scope

- Log in at `https://testbed.test/wp-admin` as `admin`/`admin`.
- Create a throwaway post, insert the filter block, add a taxonomy and a custom field in the sidebar, save, reload, and assert the settings persisted.
- Trash the post in teardown, including on failure. Never touch the seeded fixture pages.

### Acceptance

Passes on current `main`, leaves no post behind, and a failed run still cleans up.

### Comments

Resolution: case J in `tools/browser-smoke/run.js`; the full run passed twice in a row, and a forced mid-case failure still reached teardown. The custom field is an ACF one (`gbqf_size`): the picker lists no Meta Box fields on the test site, because the plugin reads `$box->fields` from Meta Box's `RW_Meta_Box`, which reads as empty there. The env's page cache can serve the login page without its test cookie, so the case sets that cookie itself.
