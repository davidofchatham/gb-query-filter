'use strict';

// Browser smoke run: a regression net for the AJAX path in assets/js/gbqf-frontend.js.
// Prints only failures and a total; exits 1 on any failure. See README.md.

const { chromium } = require('playwright');

const BASE = 'https://testbed.test';
const PAGE = BASE + '/gbqf-paging/';
const SEARCH = 'input[name="gbqf[gbqf-loop-paging][search]"]';
const STATUS = '.gbqf-status';
const LOOP = '#gbqf-loop-paging';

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

	check('A: status text', (await page.textContent(STATUS)) === 'Showing 1 result', await page.textContent(STATUS));
	check('A: one write to the status region', (await page.evaluate(() => window.__writes)) === 1, await page.evaluate(() => window.__writes));
	const url = new URL(page.url());
	check('A: URL carries only the Bravo search',
		[...url.searchParams.entries()].length === 1 && url.searchParams.get('gbqf[gbqf-loop-paging][search]') === 'Bravo', url.search);
	check('A: focus stays on the input', await page.evaluate((sel) => document.activeElement === document.querySelector(sel), SEARCH));
}

// Case B: focus inside the swapped loop is rescued to the loop, never <body>.
async function caseB(page) {
	await page.goto(PAGE);
	await page.focus(LOOP + ' a');
	// Submit without touching the input: typing into it would move focus off the loop link.
	await page.evaluate((sel) => {
		const input = document.querySelector(sel);
		input.value = 'zzznomatchzzz';
		input.form.requestSubmit();
	}, SEARCH);
	await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', STATUS, { timeout: 5000 }).catch(() => {});
	await page.waitForTimeout(1000);

	check('B: status text', (await page.textContent(STATUS)) === 'No results found', await page.textContent(STATUS));
	const active = await page.evaluate(() => document.activeElement.tagName + '#' + document.activeElement.id);
	check('B: focus rescued to the loop', active === 'DIV#gbqf-loop-paging', active);
}

(async () => {
	const browser = await chromium.launch();
	const cases = [caseA, caseB];
	for (const c of cases) {
		const context = await browser.newContext();
		const page = await context.newPage();
		try {
			await c(page);
		} catch (e) {
			failures.push(c.name + ' threw: ' + e.message.split('\n')[0]);
		}
		await context.close();
	}
	await browser.close();

	failures.forEach((f) => console.error('FAIL ' + f));
	console.log(cases.length + ' cases, ' + failures.length + ' failure(s)');
	process.exit(failures.length ? 1 : 0);
})();
