/* Live WordPress checks. Requires Playwright and a disposable administrator.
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
	const reportRequests = [];
	page.on('pageerror', (error) => errors.push(error.message));
	page.on('request', (request) => {
		if (/growth(?:\/|%2F)report(?:\/|%2F)/.test(request.url())) reportRequests.push(request.url());
	});
	const visit = async (query) => {
		await page.goto(base + '/wp-admin/admin.php?' + query);
		await page.locator('.god-workspace-nav').waitFor();
	};
	const workspace = () => page.locator('.god-shell').getAttribute('data-workspace');
	const ownLink = (view, focus) => page.locator('.god-workspace-nav ' + (view.startsWith('growth:')
		? '[data-god-growth="' + view.slice(7) + '"]'
		: '[data-god-view="' + view + '"]' + (focus ? '[data-god-focus="' + focus + '"]' : ''))).first();
	const allVisible = async (ids) => {
		for (const id of ids) assert(await page.locator('#' + id).isVisible(), 'Related tool must remain visible: ' + id);
	};
	const waitReport = () => page.locator('#gsg-main[aria-busy="false"]').waitFor({ timeout: 60000 });
	const noOverflow = async (label) => assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), label + ' overflows');
	const capture = async (name) => {
		if (!process.env.GOD_TEST_SCREENSHOTS) return;
		fs.mkdirSync(process.env.GOD_TEST_SCREENSHOTS, { recursive: true });
		await page.screenshot({ path: path.join(process.env.GOD_TEST_SCREENSHOTS, name + '.png'), fullPage: true });
	};
	try {
		await page.goto(base + '/wp-login.php');
		await page.locator('#user_login').fill(process.env.GOD_TEST_USER);
		await page.locator('#user_pass').fill(process.env.GOD_TEST_PASSWORD);
		await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
		await visit('page=god-seo-titles');
		assert.equal(await page.locator('#toplevel_page_god-seo .wp-submenu a').count(), 6);
		assert.equal(await page.locator('.god-shell-nav, #god-tool-select, .god-seo-tool-picker').count(), 0);
		assert.equal(await page.locator('.god-product-nav > [data-god-product]').count(), 6);
		assert.equal(await page.locator('.god-product-upcoming').count(), 1);
		assert.equal(await page.locator('.god-product-upcoming a, a.god-product-upcoming').count(), 0);
		assert.equal(await workspace(), 'seo');
		const seoCards = ['god-seo-card-titles-meta', 'god-seo-card-general-wc', 'god-seo-card-schema-templates', 'god-seo-card-sitemap-settings', 'god-seo-card-local-seo', 'god-seo-card-instant-indexing'];
		await allVisible(seoCards);
		const seoNav = page.locator('[data-workspace-panel="seo"]');
		for (const view of ['titles', 'links-redirects', 'content-ai', 'llms-txt', 'seo-audit']) assert(await seoNav.locator('[data-god-view="' + view + '"]').count() > 0, 'SEO tool missing: ' + view);
		for (const tab of ['keywords', 'page-audit', 'geo', 'performance']) assert.equal(await seoNav.locator('[data-god-growth="' + tab + '"]').count(), 1, 'SEO report missing: ' + tab);
		for (const tab of ['statistics', 'snippets', 'speed', 'assets', 'security', 'security-login', 'security-staff', 'security-ips', 'security-headers', 'security-seo', 'security-audit']) assert.equal(await seoNav.locator('[data-god-growth="' + tab + '"]').count(), 0, 'Other product mixed into SEO navigation: ' + tab);
		const registry = await page.locator('.god-tool-results [data-god-view][data-god-focus]').evaluateAll((links) => links.map((link) => ({ view: link.dataset.godView, focus: link.dataset.godFocus })).filter((item) => item.focus));
		for (const item of registry) assert.equal(await page.locator('#' + item.focus).count(), 1, 'Missing target: ' + item.focus);
		console.log('PASS five product workspaces, complete SEO navigation and related settings visible together');

		await page.locator('input[name="home_title"]').fill('Unsaved workspace test');
		await ownLink('titles', 'god-seo-card-sitemap-settings').click();
		await allVisible(seoCards);
		assert.equal(new URL(page.url()).searchParams.get('focus'), 'god-seo-card-sitemap-settings');
		assert.equal(await page.locator('input[name="home_title"]').inputValue(), 'Unsaved workspace test');
		await ownLink('content-ai', 'god-seo-card-ai-chat').click();
		await allVisible(['god-seo-card-ai-settings', 'god-seo-card-ai-chat', 'god-seo-card-ai-keywords']);
		assert.equal(await workspace(), 'seo');
		await page.goBack();
		await allVisible(seoCards);
		assert.equal(await page.locator('input[name="home_title"]').inputValue(), 'Unsaved workspace test');
		await ownLink('links-redirects', 'god-seo-card-404-monitor').click();
		await allVisible(['god-seo-lg-card-main', 'god-seo-card-redirections', 'god-seo-card-404-monitor']);
		await page.locator('.god-shell-search').click();
		await page.locator('#god-tool-search').fill('404');
		assert.equal(await page.locator('.god-tool-results a:visible').count(), 1);
		await page.locator('#god-tool-search').press('Enter');
		await allVisible(['god-seo-card-redirections', 'god-seo-card-404-monitor']);
		await page.locator('.god-shell-search').click();
		await page.locator('#god-tool-search').fill('ابزار ناموجود');
		assert(await page.locator('.god-tool-empty').isVisible());
		await page.keyboard.press('Escape');
		await page.waitForFunction(() => document.activeElement === document.querySelector('.god-shell-search'));
		console.log('PASS focus links, continuous settings, keyboard search, browser Back and unsaved values');

		await visit('page=god-seo-audit');
		await allVisible(['god-seo-card-site-audit', 'god-seo-card-analytics', 'god-seo-card-robots']);
		assert(!(await page.locator('#god-seo-card-role-manager').isVisible()));
		await visit('page=god-seo&tab=seo-audit&focus=god-seo-card-role-manager');
		assert.equal(await workspace(), 'plugins');
		await allVisible(['god-seo-card-role-manager', 'god-seo-card-status-tools', 'god-seo-card-system']);
		assert(!(await page.locator('#god-seo-card-site-audit').isVisible()));
		for (const [route, focus, owner] of [['god-seo-sitemap', 'god-seo-card-sitemap-settings', 'seo'], ['god-seo-schema', 'god-seo-card-schema-templates', 'seo'], ['god-seo-404-monitor', 'god-seo-card-404-monitor', 'seo'], ['god-seo-role-manager', 'god-seo-card-role-manager', 'plugins']]) {
			await visit('page=' + route);
			assert(await page.locator('#' + focus).isVisible(), route + ' must still open its tool');
			assert.equal(await workspace(), owner);
		}
		await visit('page=god-seo-speed');
		await allVisible(['god-seo-card-speed-cache', 'god-seo-card-speed-media', 'god-seo-card-speed-cdn']);
		assert(await page.locator('#god-seo-view-speed form button[type="submit"]').isVisible());
		console.log('PASS legacy routes, shared system separation and complete Rocket settings with Save');

		await visit('page=god-seo-growth&tab=geo');
		await waitReport();
		await page.locator('#gsg-refresh').click();
		await waitReport();
		const geoChecks = page.locator('.gsg-sec-checks').filter({ has: page.getByRole('heading', { name: 'زیرساخت GEO', exact: true }) });
		assert.equal(await geoChecks.locator('.gsg-check-actions a').count(), 4);
		const aeoLink = geoChecks.locator('a[href="#gsg-geo-content"]');
		const geoRequests = reportRequests.length;
		await aeoLink.click();
		await page.waitForLoadState('networkidle');
		assert.equal(reportRequests.length, geoRequests, 'AEO anchor must not reload its report');
		assert.equal(await page.evaluate(() => document.activeElement.id), 'gsg-geo-content');
		await page.reload();
		await waitReport();
		assert.equal(await page.evaluate(() => document.activeElement.id), 'gsg-geo-content', 'Direct fragment must focus after report rendering');
		await ownLink('growth:keywords').click();
		await waitReport();
		assert.equal(new URL(page.url()).hash, '', 'Switching reports must clear the old fragment');
		await page.goBack();
		await waitReport();
		assert.equal(await page.evaluate(() => document.activeElement.id), 'gsg-geo-content', 'Back must restore the content anchor');
		const settingsLinks = await geoChecks.locator('a:not([href^="#"])').evaluateAll((links) => links.map((link) => ({ label: link.textContent, url: link.href })));
		for (const link of settingsLinks) {
			await visit('page=god-seo-growth&tab=geo');
			await waitReport();
			await page.getByRole('link', { name: link.label, exact: true }).click();
			const target = new URL(link.url).hash;
			await page.locator(target).waitFor();
			const bounds = await page.locator(target).boundingBox();
			assert(bounds.y < 900 && bounds.y + bounds.height > 0, link.label + ' must open its exact settings card');
		}
		console.log('PASS GEO action links, exact settings targets, AEO anchor, reload and history');

		await visit('page=god-seo-titles');
		const reportCount = reportRequests.length;
		const connections = page.locator('[data-connection-workspace="seo"]');
		assert.equal(await connections.locator('a:visible').count(), 3);
		await page.waitForLoadState('networkidle');
		assert.equal(reportRequests.length, reportCount, 'Related widgets must not fetch other product reports');
		await connections.locator('[data-god-growth="speed"]').click();
		await waitReport();
		assert.equal(await workspace(), 'rocket');
		assert.equal(await page.locator('script[src*="/assets/js/admin.js"]').count(), 0);
		assert.equal(await page.locator('.gsg-section-details').count(), 0, 'Report sections must not be forcibly collapsed');
		await ownLink('growth:assets').click();
		await waitReport();
		assert.equal(await workspace(), 'rocket');
		await page.goBack();
		await waitReport();
		assert.equal(new URL(page.url()).searchParams.get('tab'), 'speed');
		await page.locator('[data-connection-workspace="rocket"] [data-god-growth="page-audit"]').click();
		await waitReport();
		assert.equal(await workspace(), 'seo');
		assert(await ownLink('titles', 'god-seo-card-sitemap-settings').isVisible());
		await ownLink('titles', 'god-seo-card-sitemap-settings').click();
		await page.locator('.god-seo-admin-wrap #god-seo-view-titles.active').waitFor();
		await allVisible(seoCards);
		assert.equal(await workspace(), 'seo');
		console.log('PASS related-product widgets, report ownership, cross-renderer links and no eager report loading');

		await visit('page=god-statistics');
		await waitReport();
		assert.equal(await workspace(), 'statistics');
		assert(await page.locator('#gsg-main').getByRole('heading', { level: 2 }).filter({ hasText: 'GOD Statistics' }).isVisible());
		assert.equal(await page.locator('[data-connection-workspace="statistics"] a:visible').count(), 2);
		await visit('page=god-seo');
		assert.equal(await page.locator('.god-tool-directory a:visible').count(), await page.locator('.god-tool-results a').count());
		assert(await page.locator('.god-seo-module-settings').evaluate((el) => el.open));
		await page.locator('.god-seo-module-toggle[data-module-id="sitemap"]').locator('..').locator('..').locator('[data-target-focus]').click();
		await allVisible(seoCards);
		assert.equal(await workspace(), 'seo');
		console.log('PASS Statistics, all available directory tools and direct module settings');

		const routes = [['god-seo', 'plugins'], ['god-seo-titles', 'seo'], ['god-seo-speed', 'rocket'], ['god-seo-snippets', 'coder'], ['god-statistics', 'statistics'], ['god-security', 'security']];
		for (const width of [375, 768, 1280]) {
			await page.setViewportSize({ width, height: 900 });
			for (const [route, owner] of routes) {
				await visit('page=' + route);
				if (owner === 'coder' || owner === 'statistics' || owner === 'security') await waitReport();
				assert.equal(await workspace(), owner);
				assert.equal(await page.locator('.god-shell').getAttribute('data-brand'), owner);
				await page.waitForFunction(() => Array.from(document.querySelectorAll('.god-shell img')).every((img) => img.complete && img.naturalWidth > 0));
				await noOverflow(route + ' at ' + width);
				await capture('workspace-' + owner + '-' + width);
			}
			await visit('page=god-seo-titles');
			for (const item of registry) {
				await page.locator('.god-shell-search').click();
				await page.locator('.god-tool-results [data-tool-view="' + item.view + '"][data-god-focus="' + item.focus + '"]').click();
				assert(await page.locator('#' + item.focus).isVisible(), item.focus);
				await noOverflow(item.focus + ' at ' + width);
			}
		}
		assert.deepEqual(errors, []);
		console.log('PASS every core tool, product header and RTL layout at 375, 768 and 1280px');
	} finally {
		await browser.close();
	}
})().catch((error) => { console.error(error); process.exit(1); });
