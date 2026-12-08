#!/usr/bin/env node
// Retake the WordPress.org screenshots in .wordpress-org/ (captions: readme.txt == Screenshots ==).
//
// Starts a throwaway WordPress Playground site (no Docker), installs the built
// plugin ZIP, seeds made-up projects (seed.php) with artwork drawn here (no
// stock photos, no network) and captures each screen with Playwright's Chromium.
//
//   bash scripts/build-plugin.sh
//   npm install --no-save playwright && npx playwright install chromium
//   node scripts/screenshots/capture.js                 # starts and stops Playground itself
//   node scripts/screenshots/capture.js --only=screenshot-3.png
//   node scripts/screenshots/capture.js --only=none --keep    # leave the seeded site running to look at
//
// Needs unzip, and ffmpeg for the demo video (without it the pop-up shot is skipped).
// Not part of the plugin ZIP: .distignore leaves out scripts/.
'use strict';
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawn, execFileSync } = require('node:child_process');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');

const root = path.resolve(__dirname, '../..');
const outDir = path.join(root, '.wordpress-org');
const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split('=')));
const port = Number(args.port || 9472);
const only = args.only ? args.only.split(',') : null;

function builtPlugin() {
	const main = fs.readFileSync(path.join(root, 'ashbi-portfolio-grid.php'), 'utf8');
	const version = main.match(/^ \* Version:\s*(\S+)/m)[1];
	const zip = path.join(root, 'dist', `ashbi-portfolio-grid-${version}.zip`);
	if (!fs.existsSync(zip)) throw new Error(`Missing ${path.relative(root, zip)}. Run bash scripts/build-plugin.sh first.`);
	const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ashbpg-shots-'));
	execFileSync('unzip', ['-q', zip, '-d', dir]);
	return path.join(dir, 'ashbi-portfolio-grid');
}

// Eight abstract "project stills" and a 4-second reel, drawn locally.
const palettes = [
	['#0f2027', '#2c5364', '#f7b267'], ['#1d2671', '#c33764', '#ffd166'], ['#134e5e', '#71b280', '#f4f1de'],
	['#232526', '#414345', '#e76f51'], ['#3a1c71', '#d76d77', '#ffaf7b'], ['#000428', '#004e92', '#a8dadc'],
	['#16222a', '#3a6073', '#e9c46a'], ['#42275a', '#734b6d', '#90e0ef'],
];
async function drawMedia(browser, dir) {
	fs.mkdirSync(dir, { recursive: true });
	const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });
	for (const [i, [a, b, c]] of palettes.entries()) {
		const x = 20 + ((i * 37) % 60), y = 25 + ((i * 23) % 50);
		await page.setContent(`<body style="margin:0;width:1600px;height:1000px;overflow:hidden;background:linear-gradient(${30 + i * 40}deg,${a},${b})">
			<div style="position:absolute;left:${x}%;top:${y}%;width:520px;height:520px;border-radius:50%;transform:translate(-50%,-50%);background:radial-gradient(circle at 35% 35%,${c},transparent 70%);filter:blur(6px);opacity:.85"></div>
			<div style="position:absolute;left:0;right:0;bottom:0;height:38%;background:linear-gradient(180deg,transparent,${a}cc)"></div>
			<div style="position:absolute;left:${100 - x}%;top:${100 - y}%;width:900px;height:2px;background:${c};opacity:.35;transform:rotate(${i * 22}deg)"></div></body>`);
		await page.screenshot({ path: path.join(dir, `project-${i + 1}.jpg`), type: 'jpeg', quality: 86 });
	}
	await page.close();
	try {
		execFileSync('ffmpeg', ['-loglevel', 'error', '-y', '-loop', '1', '-i', path.join(dir, 'project-1.jpg'), '-t', '4', '-vf', 'scale=1280:-2,zoompan=z=\'min(zoom+0.0015,1.2)\':d=100:s=1280x800', '-pix_fmt', 'yuv420p', path.join(dir, 'reel.mp4')]);
	} catch (error) {
		console.warn('ffmpeg not available: no demo video, so the pop-up shot is skipped.');
	}
}

function startPlayground(shotsDir) {
	const child = spawn('npx', [
		'--yes', '@wp-playground/cli@latest', 'server',
		`--port=${port}`,
		`--mount=${builtPlugin()}:/wordpress/wp-content/plugins/ashbi-portfolio-grid`,
		`--mount=${shotsDir}:/ashbpg-shots`,
		`--blueprint=${path.join(__dirname, 'blueprint.json')}`,
		'--login',
	], { stdio: ['ignore', 'pipe', 'pipe'], detached: true });
	return new Promise((resolve, reject) => {
		let log = '';
		const timer = setTimeout(() => reject(new Error('Playground did not start in time:\n' + log)), 5 * 60 * 1000);
		const onData = (chunk) => {
			log += chunk;
			const match = log.match(/running on (http:\/\/[^\s]+)/);
			if (match) {
				clearTimeout(timer);
				resolve({ url: match[1].replace(/\/$/, ''), stop: () => { try { process.kill(-child.pid); } catch (e) {} } });
			}
		};
		child.stdout.on('data', onData);
		child.stderr.on('data', onData);
		child.on('exit', (code) => reject(new Error(`Playground exited (${code}):\n${log}`)));
	});
}

async function save(target, name, options = {}) {
	const file = path.join(outDir, name);
	await target.screenshot({ path: file, animations: 'disabled', ...options });
	console.log(`${name}  ${Math.round(fs.statSync(file).size / 1024)} KB`);
}

async function signedIn(browser, base, width, height, extra = {}) {
	const context = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1, ...extra });
	const page = await context.newPage();
	await page.goto(base + '/wp-admin/'); // Playground's --login signs in on the first request.
	return page;
}

// Front-end shots: hide floating widgets that aren't part of the plugin
// (the theme's sticky search button).
async function tidyFrontEnd(page) {
	await page.evaluate(() => {
		document.querySelectorAll('body *').forEach((el) => {
			if (['fixed', 'sticky'].includes(getComputedStyle(el).position) && !el.closest('.ashbpg-ui')) el.style.setProperty('display', 'none', 'important');
		});
	});
}

const studio = '/wp-admin/edit.php?post_type=ashbpg_project&page=ashbi-portfolio-grid';
const shots = {
	// 1. Grid Studio: settings beside the live preview.
	async 'screenshot-1.png'(browser, base) {
		const page = await signedIn(browser, base, 1440, 960);
		await page.goto(base + studio);
		await page.waitForLoadState('networkidle');
		await page.locator('.ashbpg-ui .ashbpg-item').first().waitFor();
		await page.waitForTimeout(500);
		await save(page, 'screenshot-1.png');
	},
	// 2. Bento layout, Glass look, dark theme, on a dark page.
	async 'screenshot-2.png'(browser, base) {
		const page = await signedIn(browser, base, 1280, 900);
		await page.goto(base + '/showcase/', { waitUntil: 'load' });
		await page.locator('.ashbpg-container img').first().waitFor();
		await tidyFrontEnd(page);
		const grid = page.locator('.ashbpg-container').first();
		await grid.scrollIntoViewIfNeeded();
		await page.waitForTimeout(400);
		await save(page, 'screenshot-2.png', { clip: await clipAround(page, '.wp-block-group.alignfull', 1280, 900) });
	},
	// 3. Project pop-up with the video and credits.
	async 'screenshot-3.png'(browser, base) {
		const page = await signedIn(browser, base, 1280, 1000, { reducedMotion: 'reduce' });
		await page.goto(base + '/work/', { waitUntil: 'load' });
		await page.locator('.ashbpg-container img').first().waitFor();
		await tidyFrontEnd(page);
		const open = page.locator('.ashbpg-container [data-video^="http"]').first();
		if (!(await open.count())) { console.warn('No project video: screenshot-3.png skipped.'); return; }
		await open.click();
		await page.locator('.ashbpg-modal video, .ashbpg-modal iframe').first().waitFor();
		// Show a real frame, not the loading spinner: play to 1.5s, then pause.
		await page.evaluate(() => new Promise((resolve) => {
			const v = document.querySelector('.ashbpg-modal video');
			if (!v) return resolve();
			v.muted = true;
			v.addEventListener('timeupdate', function onTime() {
				if (v.currentTime >= 1.5) { v.removeEventListener('timeupdate', onTime); v.pause(); resolve(); }
			});
			v.play().catch(resolve);
			setTimeout(resolve, 10000);
		}));
		await page.mouse.move(5, 5); // Hide the player's hover controls.
		await page.waitForTimeout(800);
		await save(page, 'screenshot-3.png');
	},
	// 4. Sort Order: drag-and-drop with Move up / Move down buttons.
	async 'screenshot-4.png'(browser, base) {
		const page = await signedIn(browser, base, 1280, 860);
		await page.goto(base + '/wp-admin/edit.php?post_type=ashbpg_project&page=ashbpg-sort');
		await page.waitForLoadState('networkidle');
		await save(page, 'screenshot-4.png');
	},
};

// A viewport-sized clip that starts at an element (for pages where the shot is below the header).
async function clipAround(page, selector, width, height) {
	const box = await page.locator(selector).first().boundingBox();
	const top = Math.max(0, Math.round(box.y + (await page.evaluate(() => scrollY)) - 24));
	await page.evaluate((y) => scrollTo(0, y), top);
	await page.waitForTimeout(300);
	return { x: 0, y: 0, width, height };
}

(async () => {
	const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
	const shotsDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ashbpg-seed-'));
	fs.copyFileSync(path.join(__dirname, 'seed.php'), path.join(shotsDir, 'seed.php'));
	await drawMedia(browser, path.join(shotsDir, 'media'));
	const server = args.url ? { url: args.url.replace(/\/$/, ''), stop() {} } : await startPlayground(shotsDir);
	try {
		for (const [name, shot] of Object.entries(shots)) {
			if (!only || only.includes(name)) await shot(browser, server.url);
		}
	} finally {
		await browser.close();
		if (args.keep) console.log('Site kept running at ' + server.url + ' (stop it with Ctrl+C).');
		else server.stop();
	}
})().catch((error) => {
	console.error(error);
	process.exit(1);
});
