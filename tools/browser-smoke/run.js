'use strict';

// Browser smoke run: a regression net for the AJAX path in assets/js/gbqf-frontend.js.
// Prints only failures and a total; exits 1 on any failure. See README.md.

const { chromium } = require('playwright');

const BASE = 'https://testbed.test';
const PAGE = BASE + '/gbqf-paging/';
const SEARCH = 'input[name="gbqf[gbqf-loop-paging][search]"]';
const STATUS = '.gbqf-status';
const LOOP = '#gbqf-loop-paging';
const RESET = '.gbqf-filter-reset';
const BASICS = BASE + '/gbqf-basics/';
const AUTO = 'gbqf-loop-basics-auto';
const APPLY = 'gbqf-loop-basics-apply';
const COLOR = (loop) => 'select[name="gbqf[' + loop + '][meta][gbqf_color]"]';
const PAGE_KEY = 'query-gbqfpag0-page';
const ALL = ['Alpha', 'Bravo', 'Charlie', 'Delta'];

const failures = [];
const check = (name, ok, detail) => {
	if (!ok) {
		failures.push(name + (detail === undefined ? '' : ': ' + JSON.stringify(detail)));
	}
};

async function submit(page, term) {
	await page.fill(SEARCH, term);
	await page.press(SEARCH, 'Enter');
}

// Submit without touching the input: typing into it would move focus off the focused element.
const submitInPlace = (page, term) => page.evaluate(([sel, value]) => {
	const input = document.querySelector(sel);
	input.value = value;
	input.form.requestSubmit();
}, [SEARCH, term]);

// Case A: a burst of two searches is announced once, after the last one lands.
async function caseA(page) {
	await page.goto(PAGE);
	await page.evaluate((sel) => {
		window.__writes = 0;
		new MutationObserver((records) => { window.__writes += records.length; })
			.observe(document.querySelector(sel), { childList: true, characterData: true, subtree: true });
	}, STATUS);

	await submit(page, 'Alp');
	await page.waitForTimeout(50);
	await submit(page, 'Bravo');
	await page.waitForTimeout(2000);

	const text = await page.textContent(STATUS);
	const writes = await page.evaluate(() => window.__writes);
	check('A: status text', text === 'Showing 1 result', text);
	check('A: one write to the status region', writes === 1, writes);
	const url = new URL(page.url());
	check('A: URL carries only the Bravo search',
		[...url.searchParams.entries()].length === 1 && url.searchParams.get('gbqf[gbqf-loop-paging][search]') === 'Bravo', url.search);
	check('A: focus stays on the input', await page.evaluate((sel) => document.activeElement === document.querySelector(sel), SEARCH));
}

// Case B: focus inside the swapped loop is rescued to the loop, never <body>.
async function caseB(page) {
	await page.goto(PAGE);
	await page.focus(LOOP + ' a');
	await submitInPlace(page, 'zzznomatchzzz');
	await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', STATUS, { timeout: 5000 }).catch(() => {});
	await page.waitForTimeout(1000);

	const text = await page.textContent(STATUS);
	check('B: status text', text === 'No results found', text);
	const active = await page.evaluate(() => document.activeElement.tagName + '#' + document.activeElement.id);
	check('B: focus rescued to the loop', active === 'DIV#gbqf-loop-paging', active);
}

// Case C: Reset hides while it has focus, so focus moves to the form, never <body>.
// Activating Reset is a plain navigation; the plugin's own focus handling is this path.
async function caseC(page) {
	await page.goto(PAGE);
	await submit(page, 'Bravo');
	await page.waitForURL(/Bravo/);
	await page.focus(RESET);
	await submitInPlace(page, '');
	await page.waitForURL((url) => url.search === '', { timeout: 5000 });

	check('C: Reset is hidden', await page.isHidden(RESET));
	const active = await page.evaluate(() => document.activeElement.tagName + '.' + document.activeElement.className);
	check('C: focus moves to the form', active === 'FORM.gbqf-filter-form', active);
}

// Case D: the older response arrives after the newer one and changes nothing.
async function caseD(page) {
	await page.goto(PAGE);
	// Hold the request itself: route.fetch() would use Node's TLS, which does not trust mkcert.
	let hold;
	const held = new Promise((resolve) => { hold = resolve; });
	await page.route((url) => url.href.includes('Alp'), (route) => {
		hold(route);
	});

	await submit(page, 'Alp');
	const first = await held;
	await submit(page, 'Bravo');
	await page.waitForURL(/Bravo/);
	check('D: the held request is the AJAX one', !first.request().isNavigationRequest());
	// Fails to continue when the page has aborted it. Otherwise wait for it to answer.
	await first.continue().catch(() => {});
	await first.request().response();
	await page.waitForTimeout(1000);

	const rows = await page.textContent(LOOP);
	check('D: results match the last search', rows.includes('Bravo') && !rows.includes('Alp'), rows.trim().slice(0, 200));
	check('D: URL matches the last search', page.url().includes('Bravo') && !page.url().includes('Alp'), page.url());
}

// Case E: a response without the loop falls back to a full-page submit.
async function caseE(page) {
	await page.goto(PAGE);
	let faked = false;
	await page.route((url) => url.href.includes('Bravo'), (route) => {
		if (route.request().isNavigationRequest()) {
			return route.continue();
		}
		faked = true;
		return route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html><p>no loop</p>' });
	});

	const navigation = page.waitForRequest((r) => r.isNavigationRequest() && r.url().includes('Bravo'), { timeout: 5000 });
	await submit(page, 'Bravo');
	// The response's load, not the old document's.
	await (await (await navigation).response()).finished();
	await page.waitForLoadState();
	check('E: the AJAX request got the loop-less response', faked);

	const rows = await page.textContent(LOOP);
	check('E: the full submit shows the results', rows.includes('Bravo'), rows.trim().slice(0, 200));
}

// The post titles a loop shows, without the fixture's marker and "GBQF " prefixes.
const titles = (page, loop) => page.$$eval('#' + loop + ' li', (items) => items.map((li) => li.textContent.trim().split('GBQF ').pop()));

function checkRows(name, actual, expected) {
	check(name, actual.join() === expected.join(), actual);
}

// Survives an AJAX swap and not a navigation.
const mark = (page) => page.evaluate(() => { window.__mark = true; });
const marked = (page) => page.evaluate(() => window.__mark === true);

// Case F: auto-apply filters on change, without a navigation.
async function caseF(page) {
	await page.goto(BASICS);
	await mark(page);
	await page.selectOption(COLOR(AUTO), 'red');
	await page.waitForURL(/red/);

	checkRows('F: rows', await titles(page, AUTO), ['Alpha', 'Charlie']);
	checkRows('F: the other loop is unchanged', await titles(page, APPLY), ALL);
	const params = [...new URL(page.url()).searchParams];
	check('F: URL carries only the color', params.join() === 'gbqf[' + AUTO + '][meta][gbqf_color],red', params);
	check('F: no navigation', await marked(page));
}

// Case G: with an Apply button, a change waits for the click.
async function caseG(page) {
	await page.goto(BASICS);
	await mark(page);
	await page.selectOption(COLOR(APPLY), 'blue');
	await page.waitForTimeout(1000);
	checkRows('G: rows before Apply', await titles(page, APPLY), ALL);
	check('G: URL before Apply', new URL(page.url()).search === '', page.url());

	await page.click('button[type="submit"]');
	await page.waitForURL(/blue/);

	checkRows('G: rows', await titles(page, APPLY), ['Bravo', 'Delta']);
	checkRows('G: the other loop is unchanged', await titles(page, AUTO), ALL);
	const params = [...new URL(page.url()).searchParams];
	check('G: URL carries only the color', params.join() === 'gbqf[' + APPLY + '][meta][gbqf_color],blue', params);
	check('G: no navigation', await marked(page));
}

// Case H: after AJAX filters, one block's Reset clears its own filter and keeps the rest.
async function caseH(page) {
	await page.goto(BASICS + '?keep=1');
	// The other block filters second, so this Reset href carries it only if that swap refreshed it.
	await page.selectOption(COLOR(AUTO), 'red');
	await page.waitForURL(/red/);
	await page.selectOption(COLOR(APPLY), 'blue');
	await page.click('button[type="submit"]');
	await page.waitForURL(/blue/);
	await page.click('form:has(' + COLOR(AUTO) + ') ' + RESET);
	await page.waitForURL((url) => !url.search.includes('red'), { timeout: 5000 });
	await page.waitForLoadState();

	const params = [...new URL(page.url()).searchParams].join();
	check('H: URL keeps the rest', params === 'keep,1,gbqf[' + APPLY + '][meta][gbqf_color],blue', params);
	checkRows('H: rows', await titles(page, AUTO), ALL);
	checkRows('H: the other filter stays', await titles(page, APPLY), ['Bravo', 'Delta']);
	check('H: select is cleared', await page.inputValue(COLOR(AUTO)) === '');
}

// Case I: a filter change on page 3 drops the Query's page key (FW-5).
async function caseI(page) {
	await page.goto(PAGE + '?' + PAGE_KEY + '=3');
	await mark(page);
	checkRows('I: rows on page 3', await titles(page, 'gbqf-loop-paging'), ['Charlie']);
	await submit(page, 'Bravo');
	await page.waitForURL(/Bravo/);

	checkRows('I: rows', await titles(page, 'gbqf-loop-paging'), ['Bravo']);
	check('I: URL drops the page key', !new URL(page.url()).searchParams.has(PAGE_KEY), page.url());
	// A full submit would drop the key too, without running the script's removal.
	check('I: no navigation', await marked(page));
}

(async () => {
	const browser = await chromium.launch();
	const cases = [caseA, caseB, caseC, caseD, caseE, caseF, caseG, caseH, caseI];
	for (const c of cases) {
		const context = await browser.newContext();
		const page = await context.newPage();
		page.on('console', (m) => {
			if (m.type() === 'error') {
				failures.push(c.name + ' console error: ' + m.text() + ' ' + m.location().url);
			}
		});
		page.on('pageerror', (e) => failures.push(c.name + ' page error: ' + e.message));
		try {
			await c(page);
		} catch (e) {
			failures.push(c.name + ' threw: ' + e.message.split('\n')[0]);
		}
		await context.close();
	}
	await browser.close();

	failures.forEach((f) => console.error('FAIL ' + f));
	console.log(cases.length + ' cases, ' + failures.length + ' failed check(s)');
	process.exit(failures.length ? 1 : 0);
})();
