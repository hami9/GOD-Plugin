/* Live WordPress checks. Requires Playwright and a disposable test administrator.
 * GOD_TEST_URL=http://localhost:8089 GOD_TEST_USER=... GOD_TEST_PASSWORD=... node tests/browser/test-admin-ui.js
 * Optional GOD_TEST_SCREENSHOTS points to a screenshot output directory.
 */
'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const { chromium } = require('playwright');

(async () => {
	assert(process.env.GOD_TEST_USER && process.env.GOD_TEST_PASSWORD, 'Set test administrator credentials.');
	const base = process.env.GOD_TEST_URL || 'http://localhost:8089';
	const browser = await chromium.launch({ channel: process.env.GOD_TEST_BROWSER || 'chrome', headless: true });
	const page = await browser.newPage({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
	const errors = [];
	page.on('pageerror', (error) => errors.push(error.message));
	const visit = async (query) => {
		await page.goto(base + '/wp-admin/admin.php?' + query);
		await page.locator('.god-shell').waitFor();
	};
	const tool = async (view, focus) => page.locator('[data-tool-view="' + view + '"]' + (focus ? '[data-god-focus="' + focus + '"]' : '')).first().getAttribute('data-tool-index');
	try {
		await page.goto(base + '/wp-login.php');
		await page.locator('#user_login').fill(process.env.GOD_TEST_USER);
		await page.locator('#user_pass').fill(process.env.GOD_TEST_PASSWORD);
		await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
		await visit('page=god-seo-titles');
		assert.equal(await page.locator('#toplevel_page_god-seo .wp-submenu a').count(), 9);
		for (const slug of ['god-statistics', 'god-seo-snippets', 'god-seo-speed-doctor']) {
			assert.equal(await page.locator('#toplevel_page_god-seo .wp-submenu a[href*="page=' + slug + '"]').count(), 1, 'Missing dedicated product entry: ' + slug);
		}
		assert.equal(await page.locator('.god-shell-nav a').count(), 6);
		assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), 'seo');
		assert.equal(await page.locator('.god-product-nav > [data-god-product]').count(), 6);
		assert.equal(await page.locator('.god-product-upcoming').count(), 2);
		assert.equal(await page.locator('.god-product-upcoming a, a.god-product-upcoming').count(), 0, 'Upcoming products must not have fake destinations');
		const registry = await page.locator('[data-god-view][data-god-focus]').evaluateAll((links) => links.map((link) => ({ view: link.dataset.godView, focus: link.dataset.godFocus })).filter((item) => item.focus));
		for (const item of registry) {
			assert.equal(await page.locator('#' + item.focus).count(), 1, 'Missing catalog target ' + item.focus);
		}
		await page.locator('input[name="home_title"]').fill('Unsaved UI test');
		await page.locator('#god-tool-select').selectOption(await tool('titles', 'god-seo-card-sitemap-settings'));
		assert(await page.locator('#god-seo-card-sitemap-settings').isVisible());
		assert(!(await page.locator('#god-seo-card-titles-meta').isVisible()));
		await page.goBack();
		assert(await page.locator('#god-seo-card-titles-meta').isVisible());
		assert.equal(await page.locator('input[name="home_title"]').inputValue(), 'Unsaved UI test');
		await page.locator('.god-shell-search').click();
		await page.locator('#god-tool-search').fill('404');
		assert.equal(await page.locator('.god-tool-results a:visible').count(), 1);
		await page.locator('#god-tool-search').press('Enter');
		assert(await page.locator('#god-seo-card-404-monitor').isVisible());
		assert(!(await page.locator('.god-tool-dialog').isVisible()));
		await page.locator('.god-shell-search').click();
		await page.locator('#god-tool-search').fill('نام ابزار ناموجود');
		assert(await page.locator('.god-tool-empty').isVisible());
		await page.keyboard.press('Escape');
		await page.waitForFunction(() => document.activeElement === document.querySelector('.god-shell-search'));
		assert.equal(await page.locator('.god-shell-search').evaluate((el) => el === document.activeElement), true);
		console.log('PASS menus, catalog targets, search, keyboard, history and unsaved forms');

		await visit('page=god-seo-speed');
		for (const focus of ['god-seo-card-speed-cache', 'god-seo-card-speed-media', 'god-seo-card-speed-cdn']) {
			await page.locator('#god-tool-select').selectOption(await tool('speed', focus));
			assert(await page.locator('#' + focus).isVisible());
			assert(await page.locator('#god-seo-view-speed form button[type="submit"]').isVisible(), 'Speed save hidden: ' + focus);
		}
		console.log('PASS speed settings always have a visible save action');
		for (const [route, focus] of [['god-seo-sitemap', 'god-seo-card-sitemap-settings'], ['god-seo-schema', 'god-seo-card-schema-templates'], ['god-seo-404-monitor', 'god-seo-card-404-monitor'], ['god-seo-role-manager', 'god-seo-card-role-manager']]) {
			await visit('page=' + route);
			assert(await page.locator('#' + focus).isVisible(), 'Legacy route denied/hidden: ' + route);
		}
		console.log('PASS hidden legacy routes still render their tool');
		await page.setViewportSize({ width: 375, height: 900 });
		await visit('page=god-seo');
		const directory = page.locator('.god-tool-directory');
		assert(await directory.isVisible(), 'The overview must show all tools without opening a dialog');
		assert.equal(await directory.locator('a:visible').count(), await page.locator('.god-tool-results a').count(), 'Every catalog tool must have a visible directory link');
		assert(await directory.locator('[data-god-growth="statistics"]').isVisible(), 'GOD Statistics must be visible on the overview');
		assert(await directory.locator('[data-god-growth="snippets"]').isVisible(), 'GOD Coder must be visible on the overview');
		assert(await directory.locator('[data-god-growth="speed"]').isVisible(), 'Rocket Doctor must be visible on the overview');
		await directory.locator('[data-god-growth="statistics"]').click();
		await page.locator('#gsg-main[aria-busy="false"]').waitFor({ timeout: 60000 });
		assert.equal(await page.locator('.god-shell').getAttribute('data-view'), 'growth:statistics');
		assert(await page.locator('#gsg-main').getByRole('heading', { level: 2 }).filter({ hasText: 'GOD Statistics' }).isVisible(), 'Statistics report must load from its directory link');
		await visit('page=god-seo');
		console.log('PASS every tool is visible on the overview; Statistics opens directly');
		assert(await page.locator('.god-seo-module-settings').evaluate((el) => el.open), 'Modules must be visible by default');
		assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Expanded modules overflow on mobile');
		await page.locator('.god-seo-module-toggle[data-module-id="sitemap"]').locator('..').locator('..').locator('[data-target-focus]').click();
		assert(await page.locator('#god-seo-card-sitemap-settings').isVisible(), 'Module shortcut must open the exact tool');
		for (const item of registry) {
			await page.locator('.god-shell-search').click();
			await page.locator('.god-tool-results [data-tool-view="' + item.view + '"][data-god-focus="' + item.focus + '"]').first().click();
			assert(await page.locator('#' + item.focus).isVisible(), 'Tool hidden on mobile: ' + item.focus);
			assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Tool overflow on mobile: ' + item.focus);
		}
		console.log('PASS every core tool and module shortcuts on mobile');

		await visit('page=god-statistics');
		await page.locator('#gsg-main[aria-busy="false"]').waitFor({ timeout: 60000 });
		assert.equal(await page.locator('script[src*="/assets/js/admin.js"]').count(), 0);
		assert.equal(await page.locator('.god-shell').getAttribute('data-view'), 'growth:statistics');
		const secondary = page.locator('.gsg-section-details').nth(1);
		assert.equal(await secondary.getAttribute('open'), null);
		await secondary.locator('summary').click();
		assert.equal(await secondary.evaluate((el) => el.open), true);
		await page.locator('.god-shell-search').click();
		await page.locator('#god-tool-search').fill('مصرف');
		await page.locator('#god-tool-search').press('Enter');
		assert.equal(await page.locator('.god-shell').getAttribute('data-view'), 'growth:ai-usage');
		await page.goBack();
		assert.equal(await page.locator('.god-shell').getAttribute('data-view'), 'growth:statistics');
		console.log('PASS growth aliases, bundle isolation and Back navigation');

		await visit('page=god-seo');
		await page.evaluate(() => { window.godBrandProbe = true; });
		await page.locator('.god-product-nav a[data-god-product="seo"]').click();
		assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), 'seo');
		const seoColor = await page.locator('.god-shell-head').evaluate((el) => getComputedStyle(el).backgroundImage);
		await page.locator('.god-product-nav a[data-god-product="rocket"]').click();
		assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), 'rocket');
		assert.equal(await page.evaluate(() => window.godBrandProbe), true, 'Core product switching should preserve the current page');
		assert.notEqual(await page.locator('.god-shell-head').evaluate((el) => getComputedStyle(el).backgroundImage), seoColor, 'The header color must change with the product');
		await page.goBack();
		assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), 'seo');
		console.log('PASS product branding changes locally and restores with browser Back');

		const brandRoutes = [['god-seo', 'plugins'], ['god-seo-titles', 'seo'], ['god-seo-speed', 'rocket'], ['god-seo-snippets', 'coder'], ['god-statistics', 'statistics']];
		for (const width of [375, 768, 1280]) {
			await page.setViewportSize({ width, height: 900 });
			for (const [route, brand] of brandRoutes) {
				await visit('page=' + route);
				assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), brand, route + ': wrong brand');
				assert.equal(await page.locator('.god-shell').locator('..').getAttribute('data-brand'), brand);
				assert(await page.locator('.god-shell a[data-god-product="' + brand + '"][aria-current="page"]').isVisible());
				await page.waitForFunction(() => Array.from(document.querySelectorAll('.god-shell img')).every((img) => img.complete && img.naturalWidth > 0));
				assert.equal(await page.locator('.god-brand-logo img').getAttribute('alt'), brand === 'plugins' ? 'GOD Plugins' : 'GOD ' + (brand === 'seo' ? 'SEO' : brand[0].toUpperCase() + brand.slice(1)));
				assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), route + ': brand header overflows at ' + width);
				if (process.env.GOD_TEST_SCREENSHOTS) {
					fs.mkdirSync(process.env.GOD_TEST_SCREENSHOTS, { recursive: true });
					await page.locator('.god-shell').screenshot({ path: path.join(process.env.GOD_TEST_SCREENSHOTS, 'brand-' + brand + '-' + width + '.png') });
				}
			}
		}
		console.log('PASS five live brand headers and two upcoming products at every viewport');

		for (const width of [375, 768, 1280]) {
			await page.setViewportSize({ width, height: 900 });
			for (const query of ['page=god-seo', 'page=god-seo-titles', 'page=god-seo-speed', 'page=god-statistics']) {
				await visit(query);
				if (query.includes('statistics')) await page.locator('#gsg-main[aria-busy="false"]').waitFor({ timeout: 60000 });
				const sizes = await page.evaluate(() => ({ page: document.documentElement.scrollWidth, viewport: window.innerWidth }));
				assert(sizes.page <= sizes.viewport + 1, query + ' overflows at ' + width + ': ' + JSON.stringify(sizes));
				if (process.env.GOD_TEST_SCREENSHOTS) {
					fs.mkdirSync(process.env.GOD_TEST_SCREENSHOTS, { recursive: true });
					await page.screenshot({ path: path.join(process.env.GOD_TEST_SCREENSHOTS, query.replace('page=', '') + '-' + width + '.png'), fullPage: true });
				}
			}
		}
		assert.deepEqual(errors, [], 'Browser errors');
		console.log('PASS RTL layouts at 375, 768 and 1280px without page overflow or script errors');
	} finally {
		await browser.close();
	}
})().catch((error) => { console.error(error); process.exit(1); });
