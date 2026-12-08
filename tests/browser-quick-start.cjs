/*
 * Browser flow: Grid Studio → Create portfolio page → the page opens in the
 * block editor with a live Portfolio block preview. Runs in CI against a
 * disposable wp-env site (default wp-env login).
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');

const base = process.env.WP_BASE_URL || 'http://localhost:8888';

(async () => {
	const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : { channel: 'chromium' });
	const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
	const errors = [];
	page.on('pageerror', (e) => {
		console.log('Page error at', page.url(), '\n', e.stack || e.message);
		// Chromium's cross-document view transition (core admin CSS) reports this,
		// with no script frames, when a navigation cuts it short.
		if (e.message === 'Transition was skipped' && !/\bat\b/.test(e.stack || '')) return;
		errors.push(e.message);
	});
	fs.mkdirSync('browser-results', { recursive: true });
	// Screenshots are for people reading a failed run; they must never fail it.
	const shot = (name) => page.screenshot({ path: 'browser-results/' + name + '.png', fullPage: true, timeout: 5000 }).catch((e) => console.log('Screenshot skipped:', e.message.split('\n')[0]));
	try {
		await page.goto(base + '/wp-login.php');
		await page.locator('#user_login').fill('admin');
		await page.locator('#user_pass').fill('password');
		await Promise.all([page.waitForNavigation(), page.locator('#wp-submit').click()]);

		await page.goto(base + '/wp-admin/edit.php?post_type=ashbpg_project&page=ashbi-portfolio-grid', { waitUntil: 'networkidle' });
		const create = page.getByRole('button', { name: 'Create portfolio page' });
		await create.waitFor();
		// The new page takes the design picked in the Studio.
		await page.locator('#ashbpg-studio [data-key="look"] [data-value="bold"]').click();
		await page.locator('#ashbpg-studio [data-key="layout"] [data-value="bento"]').click();
		await Promise.all([
			page.waitForResponse((r) => r.request().method() === 'GET' && r.url().includes('page=ashbi-portfolio-grid')),
			create.click(),
		]);
		await page.waitForLoadState('networkidle');
		await shot('studio-after-create');

		const edit = page.getByRole('link', { name: 'Edit page' });
		await edit.waitFor();
		// The block editor keeps polling (heartbeat, autosave), so it never goes
		// network-idle; wait for the editor's data store instead.
		await page.goto(await edit.getAttribute('href'), { waitUntil: 'domcontentloaded' });
		await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks().length > 0, null, { timeout: 60000 });
		await page.evaluate(() => {
			const prefs = window.wp && wp.data && wp.data.dispatch('core/preferences');
			if (prefs) prefs.set('core/edit-post', 'welcomeGuide', false);
		});
		const frame = (await page.locator('iframe[name="editor-canvas"]').count())
			? page.frameLocator('iframe[name="editor-canvas"]')
			: page;
		await frame.locator('.wp-block-ashbpg-portfolio .ashbpg-container').first().waitFor({ timeout: 30000 });
		await shot('editor-block');

		const blocks = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks().map((b) => b.name));
		assert.deepEqual(blocks, ['ashbpg/portfolio'], 'the new page holds one Portfolio block');
		const attributes = await page.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes);
		assert.equal(attributes.look, 'bold', 'the block keeps the look picked in Grid Studio');
		assert.equal(attributes.layout, 'bento', 'the block keeps the layout picked in Grid Studio');
		assert.deepEqual(errors, [], 'no browser runtime errors');
		console.log('Browser quick start flow passed.');
	} catch (error) {
		await shot('failure');
		console.error('Original browser failure:', error);
		process.exitCode = 1;
	} finally {
		await browser.close();
	}
})();
