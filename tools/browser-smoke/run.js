'use strict';

// Browser smoke run: a regression net for the AJAX path in assets/js/gbqf-frontend.js
// and the block's editor sidebar.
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

// A same-origin REST call with the logged-in cookie, from whatever page is open.
const restCall = (page, method, path, body) => page.evaluate(async ([m, p, b]) => {
	const nonce = await (await fetch('/wp-admin/admin-ajax.php?action=rest-nonce')).text();
	const res = await fetch('/wp-json/wp/v2/' + p, {
		method: m,
		headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
		body: b && JSON.stringify(b),
	});
	if (!res.ok) {
		throw new Error(m + ' ' + p + ' answered ' + res.status);
	}
	return res.json();
}, [method, path, body]);

const editorReady = (page) => page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId() && window.wp.blocks.getBlockType('gbqf/query-filter'));

const filterAttributes = (page) => page.evaluate(() => wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'gbqf/query-filter')?.attributes);

async function addFromPicker(page, label, term, option) {
	await page.getByRole('combobox', { name: label }).fill(term);
	await page.getByRole('option', { name: option }).click();
	await page.getByRole('button', { name: label }).click();
}

async function login(page) {
	// Land on a light screen: the Dashboard's widgets keep the env's PHP workers busy.
	await page.goto(BASE + '/wp-login.php?redirect_to=' + encodeURIComponent(BASE + '/wp-admin/profile.php'));
	// The login page moves focus here shortly after load; filling before that can lose the password.
	await page.waitForFunction(() => document.activeElement.id === 'user_login');
	await page.fill('#user_login', 'admin');
	await page.fill('#user_pass', 'admin');
	await page.click('#wp-submit');
	await page.waitForURL(/profile\.php$/);
}

// Case J: what is configured in the editor sidebar survives save and reload.
async function caseJ(page) {
	// The editor on this env loads hundreds of scripts, and has taken well over a minute.
	page.context().setDefaultTimeout(180000);
	await login(page);

	// Created over REST so teardown knows the id from the start, with no auto-draft left over.
	const { id } = await restCall(page, 'POST', 'posts', { title: 'GBQF smoke throwaway', status: 'draft' });
	try {
		await page.goto(BASE + '/wp-admin/post.php?action=edit&post=' + id);
		await editorReady(page);
		await page.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));

		await page.getByRole('button', { name: /^(Block Inserter|Toggle block inserter)$/ }).click();
		await page.getByRole('searchbox', { name: /Search/ }).fill('GB Query Filter');
		await page.getByRole('option', { name: 'GB Query Filter' }).click();
		await page.evaluate(() => wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block'));

		await page.getByRole('button', { name: 'Taxonomies', exact: true }).click();
		await addFromPicker(page, 'Add taxonomy', 'categor', /^Categories/);
		await page.getByRole('button', { name: 'Custom Fields', exact: true }).click();
		await addFromPicker(page, 'Add custom field', 'gbqf_size', /gbqf_size/);
		await addFromPicker(page, 'Add custom field', 'gbqf_color', /gbqf_color/);

		await page.getByRole('button', { name: 'Save draft' }).click();
		await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty());
		await page.reload();
		await editorReady(page);
		await page.waitForFunction(() => wp.data.select('core/block-editor').getBlocks().length > 0);

		const saved = await filterAttributes(page);
		check('J: the block is saved', !!saved);
		check('J: taxonomy persisted', JSON.stringify(saved?.taxonomies) === '[{"slug":"category","controlType":"checkboxes"}]', saved?.taxonomies);
		check('J: ACF field persisted', saved?.enableAcfFilter === true && JSON.stringify(saved?.acfFields) === '[{"id":"gbqf_size","controlType":"auto"}]', saved?.acfFields);
		check('J: Meta Box field persisted', saved?.enableMetaBoxFilter === true && JSON.stringify(saved?.metaBoxFields) === '[{"id":"gbqf_color","controlType":"auto"}]', saved?.metaBoxFields);

		await page.evaluate(() => {
			const block = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'gbqf/query-filter');
			wp.data.dispatch('core/block-editor').selectBlock(block.clientId);
			wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
		});
		await page.getByRole('button', { name: 'Remove Categories filter' }).waitFor({ timeout: 5000 });
		await page.getByRole('button', { name: 'Remove GBQF Size field filter' }).waitFor({ timeout: 5000 });
		await page.getByRole('button', { name: 'Remove GBQF Color field filter' }).waitFor({ timeout: 5000 });
	} finally {
		// From a fresh tab: the failure may have left this one off the site or hung.
		const teardown = await page.context().newPage();
		await teardown.goto(BASE + '/wp-admin/admin-ajax.php?action=rest-nonce');
		const trashed = await restCall(teardown, 'DELETE', 'posts/' + id);
		check('J: throwaway post is trashed', trashed.status === 'trash', trashed.status);
	}
}

// Case K: result counts show on load and follow an AJAX update, in every control type.
async function caseK(page) {
	await page.goto(BASE + '/gbqf-counts/');
	const form = '[data-gbqf-target-id="gbqf-loop-cnt-main"]';
	const texts = (slug) => page.$$eval(
		form + ' [data-gbqf-taxonomy="' + slug + '"] :is(option, .gbqf-filter-option input + span)',
		// Other fixtures' terms are listed too, all with no results here.
		(nodes) => nodes.map((n) => n.textContent.trim()).filter((t) => /^(All$|Cnt )/.test(t) || !t.endsWith(' (0)')).join());
	const expect = async (when, category, tag, topic) => {
		for (const [slug, want] of [['category', category], ['post_tag', tag], ['gbqf_topic', topic]]) {
			const got = await texts(slug);
			check('K: ' + slug + ' ' + when, got === want, got);
		}
	};
	const TAGS = 'All,Cnt Blue (3),Cnt Red (2)';

	await expect('on load', 'Cnt Animals (5),Cnt Dogs (3)', TAGS, 'All,Cnt North (5),Cnt Town (3)');

	const categories = await page.textContent(form + ' [data-gbqf-taxonomy="category"]');
	check('K: a term with no results shows (0)', categories.includes('(0)'), categories);

	await mark(page);
	await page.focus(form + ' select[name$="[tag][]"]');
	await page.selectOption(form + ' select[name$="[tag][]"]', { label: 'Cnt Blue (3)' });
	await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', form + ' ' + STATUS, { timeout: 5000 });
	await expect('after an update', 'Cnt Animals (3),Cnt Dogs (2)', TAGS, 'All,Cnt North (3),Cnt Town (2)');
	check('K: focus stays on the select', await page.evaluate(() => document.activeElement.tagName === 'SELECT'));
	check('K: no navigation', await marked(page));
}

// Case L: options with no results are hidden, disabled, or removed (limitOptions).
async function caseL(page) {
	const form = (loop) => '[data-gbqf-target-id="gbqf-loop-cnt-' + loop + '"]';
	const lim = form('limit');
	const field = (slug) => lim + ' [data-gbqf-taxonomy="' + slug + '"]';
	const color = lim + ' select[name$="[gbqf_color]"]';
	// Each option of a field, marked "-" when hidden and "x" when disabled.
	const state = (slug) => page.$$eval(field(slug) + ' :is(option, .gbqf-filter-option input)', (nodes) => nodes.map((n) => {
		const box = n.tagName === 'OPTION' ? n : n.parentNode;
		const mark = box.hidden ? '-' : (n.disabled ? 'x' : '');
		return mark + (n.tagName === 'OPTION' ? n : n.nextElementSibling).textContent.trim();
	}).filter((t) => /^[-x]?(All$|Cnt )/.test(t)).join());
	const expect = async (when, category, tag, topic) => {
		for (const [slug, want] of [['category', category], ['post_tag', tag], ['gbqf_topic', topic]]) {
			const got = await state(slug);
			check('L: ' + slug + ' ' + when, got === want, got);
		}
	};
	// Changes the color without moving focus, and waits for the swap.
	const pick = async (value) => {
		const done = page.waitForResponse((r) => r.url().includes('gbqf-counts'));
		await page.$eval(color, (el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, value);
		await done;
		await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', lim + ' ' + STATUS, { timeout: 5000 });
	};

	await page.goto(BASE + '/gbqf-counts/');
	const full = ['Cnt Animals,-Cnt Dogs', 'All,Cnt Blue,Cnt Red', 'All,Cnt North,-Cnt Town'];
	await expect('on load', ...full);
	check('L: a dropdown with options is enabled', await page.isEnabled(field('post_tag') + ' select'));
	const shown = await page.$$eval(form('empty') + ' [data-gbqf-taxonomy]', (nodes) => nodes.filter((n) => n.offsetParent).length);
	check('L: fields with no applicable term are hidden', shown === 0, shown);

	await pick('red');
	await expect('emptied tag', 'Cnt Animals,-Cnt Dogs', 'All,Cnt Red', 'All,Cnt North,-Cnt Town');
	await pick('');
	await expect('restored', ...full);

	const animals = await page.$eval(field('category') + ' input:visible', (el) => el.value);
	const north = await page.$eval(field('gbqf_topic') + ' input:not([value=""])', (el) => el.value);
	const dogs = await page.$$eval(field('category') + ' label', (labels) => labels.find((l) => l.textContent.trim().startsWith('Cnt Dogs')).querySelector('input').value);

	// Selected options with no results stay usable, one of them never applying.
	const url = new URL(BASE + '/gbqf-counts/');
	url.searchParams.append('gbqf[gbqf-loop-cnt-limit][cat][]', dogs);
	url.searchParams.append('gbqf[gbqf-loop-cnt-limit][tax][gbqf_topic][]', north);
	await page.goto(url.toString());
	await expect('with selections', 'Cnt Animals,Cnt Dogs', 'All', 'All,Cnt North,-Cnt Town');
	const tags = field('post_tag') + ' select';
	check('L: a dropdown with only "All" left is disabled', await page.isDisabled(tags));
	const border = await page.$eval(tags, (el) => getComputedStyle(el).borderTopStyle);
	check('L: a disabled dropdown has a dashed border', border === 'dashed', border);
	check('L: "All" stays enabled', await page.isEnabled(field('gbqf_topic') + ' input[value=""]'));
	const emptyUrl = new URL(BASE + '/gbqf-counts/');
	emptyUrl.searchParams.append('gbqf[gbqf-loop-cnt-empty][cat][]', animals);
	await page.goto(emptyUrl.toString());
	check('L: a selected option keeps its field visible', await page.isVisible(form('empty') + ' [data-gbqf-taxonomy="category"] input:checked'));

	// A dropdown keeps a selected option with no results and drops the other.
	const tag = lim.replace('cnt-limit', 'cnt-empty') + ' [data-gbqf-taxonomy="post_tag"] select';
	await page.goto(BASE + '/gbqf-counts/');
	const red = await page.$eval(form('main') + ' select[name$="[tag][]"]', (el) => [...el.options].find((o) => o.text.startsWith('Cnt Red')).value);
	const tagUrl = new URL(BASE + '/gbqf-counts/');
	tagUrl.searchParams.append('gbqf[gbqf-loop-cnt-empty][tag][]', red);
	await page.goto(tagUrl.toString());
	const options = await page.$$eval(tag + ' option', (nodes) => nodes.map((n) => n.textContent.trim()).join());
	check('L: a dropdown keeps only the selected option of those that never apply', options === 'All,Cnt Red', options);

	await page.goto(BASE + '/gbqf-counts/');
	await mark(page);
	const box = field('category') + ' input[value="' + animals + '"]';
	await page.focus(box);
	// Every option empties while the checkbox has focus.
	const done = page.waitForResponse((r) => r.url().includes('nomatch'));
	await page.$eval(lim + ' form', (f) => { f.querySelector('input[name$="[search]"]').value = 'nomatch'; f.requestSubmit(); });
	await done;
	await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', lim + ' ' + STATUS, { timeout: 5000 });
	check('L: the focused option is not disabled', await page.isEnabled(box));
	await page.focus(lim + ' input[name$="[search]"]');
	await page.waitForFunction((s) => document.querySelector(s).disabled, box, { timeout: 2000 });
	await expect('emptied by search', 'xCnt Animals,-Cnt Dogs', 'All', 'All,xCnt North,-Cnt Town');
	const cue = await page.$eval(box + ' + span', (el) => getComputedStyle(el).textDecorationLine);
	check('L: a disabled option is struck through', cue === 'line-through', cue);
	check('L: no navigation', await marked(page));

	// A dropdown that empties while it has focus is disabled once focus leaves, and comes back.
	const search = async (term) => {
		const answered = page.waitForResponse((r) => r.url().includes('gbqf-counts'));
		await page.$eval(lim + ' form', (f, v) => { f.querySelector('input[name$="[search]"]').value = v; f.requestSubmit(); }, term);
		await answered;
		await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', lim + ' ' + STATUS, { timeout: 5000 });
	};
	await page.goto(BASE + '/gbqf-counts/');
	await page.focus(tags);
	await search('nomatch');
	check('L: the focused dropdown is not disabled', await page.isEnabled(tags) && await page.evaluate((s) => document.activeElement === document.querySelector(s), tags));
	await page.focus(lim + ' input[name$="[search]"]');
	await page.waitForTimeout(300);
	check('L: it is disabled once focus has left', await page.isDisabled(tags));
	await search('');
	check('L: it is enabled when its options return', await page.isEnabled(tags));
}

// Case M: with an Apply button, each change refreshes the options; the results wait.
async function caseM(page) {
	const UPDATED = 'Filter options updated';
	for (const [loop, ajax] of [['apply', true], ['noajax', false]]) {
		const form = '[data-gbqf-target-id="gbqf-loop-cnt-' + loop + '"]';
		const status = form + ' ' + STATUS;
		const color = form + ' select[name$="[gbqf_color]"]';
		const search = form + ' input[name$="[search]"]';
		// Each Cnt option of the form, marked "x" when disabled.
		const state = () => page.$$eval(form + ' [data-gbqf-taxonomy] :is(option, .gbqf-filter-option input)', (nodes) => nodes
			.map((n) => (n.disabled ? 'x' : '') + (n.tagName === 'OPTION' ? n : n.nextElementSibling).textContent.trim())
			.filter((t) => /^x?Cnt /.test(t)).join());
		const expect = async (when, want) => {
			await page.waitForTimeout(1500);
			let got = await state();
			// An uncached render can take longer than that.
			for (let i = 0; got !== want && i < 10; i++) {
				await page.waitForTimeout(500);
				got = await state();
			}
			check('M ' + loop + ': options ' + when, got === want, got);
		};
		const said = async (when, want) => {
			// The message lands a fetch and a delay later.
			await page.waitForFunction(([sel, text]) => !text || document.querySelector(sel)?.textContent === text, [status, want], { timeout: 5000 }).catch(() => {});
			const got = await page.textContent(status);
			check('M ' + loop + ': status ' + when, got === want, got);
		};
		const results = () => page.locator('#gbqf-loop-cnt-' + loop + ' li').count();
		const FULL = 'Cnt Animals (5),Cnt Dogs (3),Cnt Blue (3),Cnt Red (2)';
		const BLUE = 'Cnt Animals (2),Cnt Dogs (1),Cnt Blue (2)';
		let requests = 0;
		const count = (r) => {
			if (r.url().includes('gbqf-counts') && r.resourceType() === 'fetch') {
				requests++;
			}
		};

		await page.goto(BASE + '/gbqf-counts/');
		await mark(page);
		page.on('request', count);
		check('M ' + loop + ': live region on load', await page.locator(status).count() === 1);
		await expect('on load', FULL);

		await page.selectOption(color, 'red');
		await page.selectOption(color, 'blue');
		await expect('after a burst', BLUE);
		check('M ' + loop + ': one request per burst', requests === 1, requests);
		await said('after a burst', UPDATED);
		check('M ' + loop + ': results before Apply', await results() === 5);
		check('M ' + loop + ': URL before Apply', new URL(page.url()).search === '', page.url());
		check('M ' + loop + ': Reset stays hidden', await page.isHidden(form + ' ' + RESET));

		await page.dispatchEvent(color, 'change');
		await expect('with nothing changed', BLUE);
		await said('with nothing changed', '');

		await page.selectOption(color, '');
		await expect('with the color cleared', FULL);

		requests = 0;
		await page.locator(search).pressSequentially('Lima Four');
		await page.waitForTimeout(1000);
		check('M ' + loop + ': no request while typing', requests === 0, requests);
		await page.press(search, 'Tab');
		await expect('after the search is committed', 'Cnt Animals (1),xCnt Dogs (0),Cnt Blue (1)');

		// The older request is held: options are selectable meanwhile, and its late answer is ignored.
		let hold;
		const held = new Promise((resolve) => { hold = resolve; });
		const red = (url) => url.href.includes('gbqf_color%5D=red');
		await page.route(red, (route) => hold(route));
		await page.selectOption(color, 'red');
		const first = await held;
		await expect('while a request runs', 'Cnt Animals (1),Cnt Dogs (0),Cnt Blue (1),Cnt Red (0)');
		await page.fill(search, '');
		await page.selectOption(color, 'blue');
		await expect('after the newer request', BLUE);
		await first.continue().catch(() => {});
		await expect('after the older one answers', BLUE);
		await page.unroute(red);

		// A dropdown with nothing left is disabled, and usable again while newer counts load.
		const tagSelect = form + ' [data-gbqf-taxonomy="post_tag"] select';
		await page.fill(search, 'nomatch');
		await page.press(search, 'Tab');
		const disabled = await page.waitForFunction((s) => document.querySelector(s).disabled, tagSelect, { timeout: 5000 }).then(() => true, () => false);
		check('M ' + loop + ': an emptied dropdown is disabled', disabled);
		await page.fill(search, '');
		await page.dispatchEvent(search, 'change');
		check('M ' + loop + ': it is usable while a request runs', await page.isEnabled(tagSelect));
		await expect('after the search is cleared', BLUE);

		const counts = (url) => url.href.includes('gbqf-counts');
		await page.route(counts, (route) => route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html><p>no loop</p>' }));
		await page.selectOption(color, '');
		await expect('after a failed request', 'Cnt Animals (2),Cnt Dogs (1),Cnt Blue (2),Cnt Red (0)');
		await said('after a failed request', '');
		const tags = await page.$$eval(form + ' [data-gbqf-taxonomy="post_tag"] option', (nodes) => nodes.map((n) => n.textContent.trim()).join());
		check('M ' + loop + ': terms that never apply stay out', tags === 'All,Cnt Blue (2),Cnt Red (0)', tags);
		check('M ' + loop + ': no navigation after a failure', await marked(page));
		await page.unroute(counts);

		// Apply cancels a pending refresh.
		requests = 0;
		await page.selectOption(color, 'red');
		await page.click(form + ' button[type="submit"]');
		await page.waitForURL(/red/);
		await expect('after Apply', 'Cnt Animals (3),Cnt Dogs (2),Cnt Blue (1),Cnt Red (2)');
		check('M ' + loop + ': Apply cancels the refresh', requests === (ajax ? 1 : 0), requests);
		check('M ' + loop + ': results after Apply', await results() === 3);
		await said('after Apply', ajax ? 'Showing 3 results' : '');
		page.off('request', count);
	}

	// An auto-apply form makes its one request and no announcement of its own.
	await page.goto(BASE + '/gbqf-counts/');
	const main = '[data-gbqf-target-id="gbqf-loop-cnt-main"]';
	let requests = 0;
	page.on('request', (r) => {
		if (r.resourceType() === 'fetch') {
			requests++;
		}
	});
	await page.selectOption(main + ' select[name$="[gbqf_color]"]', 'red');
	await page.waitForTimeout(2000);
	check('M auto: one request', requests === 1, requests);
	const text = await page.textContent(main + ' ' + STATUS);
	check('M auto: only the results sentence', text === 'Showing 2 of 3 results', text);
}

// Case N: a taxonomy filter that cannot narrow its loop is hidden (FW-17).
async function caseN(page) {
	const form = (loop) => '[data-gbqf-target-id="gbqf-loop-cnt-' + loop + '"]';
	const idle = form('idle');
	const field = (slug) => idle + ' [data-gbqf-taxonomy="' + slug + '"]';
	const visible = (root) => page.$$eval(root + ' [data-gbqf-taxonomy]', (nodes) => nodes.filter((n) => n.offsetParent).map((n) => n.getAttribute('data-gbqf-taxonomy')).join());
	const expect = async (when, root, want) => {
		const got = await visible(root);
		check('N: fields ' + when, got === want, got);
	};
	const pick = async (root, value) => {
		await page.$eval(root + ' select[name$="[gbqf_color]"]', (el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, value);
		await page.waitForFunction((s) => document.querySelector(s).textContent.trim() !== '', root + ' ' + STATUS, { timeout: 5000 });
	};
	const id = (slug, name) => page.$$eval(field(slug) + ' :is(option, input)', (nodes, text) => nodes.find((n) => (n.tagName === 'OPTION' ? n : n.nextElementSibling).textContent.trim().startsWith(text)).value, name);

	await page.goto(BASE + '/gbqf-counts/');
	await expect('on load', idle, 'post_tag');
	await expect('with a lone term that only some posts have', form('limit'), 'category,post_tag,gbqf_topic');
	const dogs = await id('category', 'Cnt Dogs');
	const town = await id('gbqf_topic', 'Cnt Town');

	// The posts before any filter decide, so filtering neither hides nor shows a field.
	await pick(idle, 'blue');
	await expect('after a filter', idle, 'post_tag');
	await pick(form('limit'), 'red');
	await expect('when a filter leaves only posts with the lone term', form('limit'), 'category,post_tag,gbqf_topic');

	const url = new URL(BASE + '/gbqf-counts/');
	url.searchParams.append('gbqf[gbqf-loop-cnt-idle][cat][]', dogs);
	url.searchParams.append('gbqf[gbqf-loop-cnt-idle][tax][gbqf_topic][]', town);
	await page.goto(url.toString());
	await expect('with a selection', idle, 'category,post_tag,gbqf_topic');
	const box = field('category') + ' input[value="' + dogs + '"]';
	const text = await page.textContent(box + ' + span');
	check('N: a selected option keeps its count', text === 'Cnt Dogs (3)', text);

	await page.uncheck(box);
	await page.waitForURL((u) => !u.search.includes('cat'), { timeout: 5000 });
	await page.waitForTimeout(300);
	await expect('while the cleared field has focus', idle, 'category,post_tag,gbqf_topic');
	await page.focus(idle + ' input[name$="[search]"]');
	await page.waitForTimeout(300);
	await expect('once focus has left', idle, 'post_tag,gbqf_topic');
}

// Case O: PHP's attribute list reaches the editor, and an old block's extra taxonomies list
// neither Categories nor Tags, as the front end renders it (#24).
async function caseO(page) {
	page.context().setDefaultTimeout(180000);
	await login(page);
	const { id } = await restCall(page, 'POST', 'posts', {
		title: 'GBQF smoke throwaway',
		status: 'draft',
		content: '<!-- wp:gbqf/query-filter {"enableExtraTaxonomies":true,"extraTaxonomies":"category, Post_Tag, gbqf_topic"} /-->',
	});
	try {
		await page.goto(BASE + '/wp-admin/post.php?action=edit&post=' + id);
		await editorReady(page);
		await page.waitForFunction(() => wp.data.select('core/block-editor').getBlocks().length > 0);
		await page.evaluate(() => {
			wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
			wp.data.dispatch('core/block-editor').selectBlock(wp.data.select('core/block-editor').getBlocks()[0].clientId);
			wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
		});
		const defaults = await page.evaluate(() => {
			const a = wp.blocks.getBlockType('gbqf/query-filter').attributes;
			return [a.enableSearch?.default, a.enableAjax?.default, a.limitOptions?.default, a.taxonomies?.type];
		});
		check('O: registered defaults', JSON.stringify(defaults) === '[true,true,true,"array"]', defaults);

		// The Taxonomies panel starts open when the block has a taxonomy filter.
		const rows = page.getByRole('button', { name: /^Remove .* filter$/ });
		await rows.first().waitFor({ timeout: 5000 });
		const names = await rows.evaluateAll((nodes) => nodes.map((n) => n.getAttribute('aria-label')));
		check('O: one taxonomy row', names.length === 1 && !/Categories|Tags/.test(names[0]), names);
	} finally {
		const teardown = await page.context().newPage();
		await teardown.goto(BASE + '/wp-admin/admin-ajax.php?action=rest-nonce');
		const trashed = await restCall(teardown, 'DELETE', 'posts/' + id);
		check('O: throwaway post is trashed', trashed.status === 'trash', trashed.status);
	}
}

(async () => {
	const browser = await chromium.launch();
	const all = [caseA, caseB, caseC, caseD, caseE, caseF, caseG, caseH, caseI, caseJ, caseK, caseL, caseM, caseN, caseO];
	// `node run.js D J` runs only those cases.
	const only = process.argv.slice(2).map((letter) => 'case' + letter.toUpperCase());
	if (only.some((name) => !all.some((c) => c.name === name))) {
		console.error('No such case in: ' + process.argv.slice(2).join(' '));
		process.exit(1);
	}
	const cases = only.length ? all.filter((c) => only.includes(c.name)) : all;
	for (const c of cases) {
		const context = await browser.newContext();
		const page = await context.newPage();
		page.on('console', (m) => {
			// The editor logs React development warnings for other plugins' blocks; in J, count only those naming this plugin.
			const foreign = (c === caseJ || c === caseO) && m.text().startsWith('Warning: ') && !m.text().includes('gb-query-filter');
			if (m.type() === 'error' && !foreign) {
				failures.push(c.name + ' console error: ' + m.text() + ' ' + m.location().url);
			}
		});
		page.on('pageerror', (e) => failures.push(c.name + ' page error: ' + e.message));
		try {
			await c(page);
		} catch (e) {
			// The message carries Playwright's call log; add the line in this file that failed.
			const at = e.stack.match(/run\.js:\d+/);
			failures.push(c.name + ' threw' + (at ? ' at ' + at[0] : '') + ': ' + e.message.trim());
		}
		await context.close();
	}
	await browser.close();

	failures.forEach((f) => console.error('FAIL ' + f));
	console.log(cases.length + ' cases, ' + failures.length + ' failed check(s)');
	process.exit(failures.length ? 1 : 0);
})();
