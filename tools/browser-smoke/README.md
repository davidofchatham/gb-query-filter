# Browser smoke run

A local regression net for the AJAX path in `assets/js/gbqf-frontend.js` and the block's editor sidebar: Playwright drives Chromium against the seeded test site and exits non-zero when a case fails. Fork-only, not shipped, not a release gate. Run it after any change to `assets/js/` or the editor block.

## Setup

- Windows only. It needs the `testbed.test` hosts entry and the mkcert CA, which live on the Windows side; a browser inside WSL has neither.
- The fixtures must be seeded (`run.sh --seed` in the test env). The cases use the `gbqf-paging` page (AJAX on, 4 posts at 1 per page), the `gbqf-basics` page (an auto-apply block and an Apply-button block), and the `gbqf-counts` page (result counts).
- After changing plugin PHP or reseeding, purge the page cache (`bash ./bin/purge-cache.sh testbed` in the env root): the browser gets cached pages, which `run.sh` does not clear.
- `npm install` in this directory. `playwright` is pinned to 1.63.0 and reuses the shared browser cache at `%LOCALAPPDATA%\ms-playwright`. If the cache lacks the Chromium build 1.63.0 wants, run `npx playwright install chromium` once.

## Run

```
node run.js        # every case
node run.js J      # only the named cases
```

It prints only failures and a total; a case that threw shows the failing line and Playwright's call log. Exit code 1 means a failure.

## Cases

- A: a burst of two searches is announced once, with the URL and focus left on the last one.
- B: focus inside the swapped loop is rescued to the loop, never `<body>`. It submits with `form.requestSubmit()`, because typing in the input would move focus off the loop link.
- C: Reset hides while focused, so focus moves to the form. It empties the search and calls `form.requestSubmit()` with focus on Reset; activating Reset itself is a plain navigation, with no plugin focus handling to guard.
- D: the older request, held until the newer one has landed, changes neither the results nor the URL.
- E: a response without the loop falls back to a full-page submit.
- F: auto-apply filters on a select change, without a navigation.
- G: with an Apply button, a change does nothing until the click.
- H: after both blocks filter, one block's Reset clears its own filter and keeps the other's and unrelated params.
- I: a filter change on page 3 drops the Query's pagination key (FW-5).
- J: a taxonomy, an ACF field, and a Meta Box field added in the editor sidebar survive save and reload. It logs in as `admin`/`admin`, creates its own draft post, and trashes it even when the case fails.
- K: result counts show on load and follow an AJAX update in checkboxes, a dropdown, and buttons, with focus left in place.
- L: with options limited, each control type hides terms that never apply, disables or removes emptied ones, and restores them; selected options stay, and a focused one is not disabled until focus leaves it. A dropdown with only "All" left is disabled, under the same focus rule.
- M: with an Apply button, AJAX on and off, each change refreshes the options while the results, URL, and Reset wait; a burst makes one request and one announcement, out-of-order and failed refreshes are ignored, Apply cancels a pending one, and an auto-apply form makes no extra request.
- N: a filter whose every term is on every post is hidden, label included, and stays visible while it has a selection or focus; filtering the loop does not change which filters those are.
- O: the editor gets the attribute defaults from PHP, and an old block with `category` and `post_tag` among its extra taxonomies lists neither. It creates and trashes its own draft post, as J does.

A console error or an uncaught page error in any case fails the run, except that J and O ignore React development warnings that do not name this plugin.

A case that cannot be made stable is dropped, not retried; the reason goes in the spec.
