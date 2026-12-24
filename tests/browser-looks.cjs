/*
 * Browser check of every look (Minimal, Editorial, Bold, Glass, Glow, Brutal, Aura) in every
 * theme (light, dark, auto), with the visitor's system set to light and to
 * dark. Needs the Looks page from tests/integration/looks-fixture.php.
 *
 * - axe finds no colour-contrast failures in any grid;
 * - Dark paints its own dark panel, so it reads on a light page; Auto does
 *   that only when the visitor's system is dark;
 * - Glass gives each project a card (background and shadow), unlike Minimal;
 * - the keyboard focus ring (projects and filters) has at least 3:1 contrast
 *   with what is behind it, also on light accents, a dark page and grey text.
 *
 * Runs logged out, as a visitor sees the page.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const axePath = require.resolve(process.env.AXE_PATH || 'axe-core');

const base = (process.env.WP_BASE_URL || 'http://localhost:8888').replace(/\/$/, '');

function parse(color) {
	const srgb = color.match(/color\(srgb ([^)]+)\)/);
	if (srgb) {
		const [r, g, b, a = 1] = srgb[1].split(/[ /]+/).filter(Boolean).map(Number);
		return { r: r * 255, g: g * 255, b: b * 255, a };
	}
	const m = color.match(/rgba?\(([^)]+)\)/);
	if (!m) return null;
	const [r, g, b, a = 1] = m[1].split(/[ ,/]+/).filter(Boolean).map(Number);
	return { r, g, b, a };
}
function luminance({ r, g, b }) {
	const c = [r, g, b].map((v) => {
		v /= 255;
		return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
	});
	return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}
function contrast(a, b) {
	const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
	return (hi + 0.05) / (lo + 0.05);
}
const transparent = (c) => !c || c.a === 0;

(async () => {
	const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : { channel: 'chromium' });
	fs.mkdirSync('browser-results', { recursive: true });
	const failures = [];
	try {
		// The active filter's focus ring against what sits right behind it.
		const checkPill = async (box, name, behind, which = 'true') => {
			const pill = box.locator(`.ashbpg-filter-btn[aria-pressed="${which}"]`).first();
			await pill.evaluate((el) => el.focus({ focusVisible: true }));
			const p = await pill.evaluate(async (el) => {
				// Let a theme's focus transition finish before reading the ring.
				await Promise.all(el.getAnimations().map((a) => a.finished.catch(() => {})));
				const s = getComputedStyle(el);
				return { style: s.outlineStyle, color: s.outlineColor, offset: parseFloat(s.outlineOffset), bg: s.backgroundColor };
			});
			if (p.style === 'none') return failures.push(`${name}: the filter button must show a focus ring`);
			const own = parse(p.bg);
			const against = p.offset < 0 && !transparent(own) ? own : behind;
			const ratio = contrast(parse(p.color), against);
			if (ratio < 3) failures.push(`${name}: filter focus ring contrast ${ratio.toFixed(2)}:1 is under 3:1 (${JSON.stringify(p)})`);
		};
		const checkItem = async (box, name, behind) => {
			const item = box.locator('.ashbpg-item').first();
			await item.evaluate((el) => el.focus({ focusVisible: true }));
			const focus = await item.evaluate((el) => ({ style: getComputedStyle(el).outlineStyle, color: getComputedStyle(el).outlineColor, visible: el.matches(':focus-visible') }));
			if (!focus.visible || focus.style === 'none') failures.push(`${name}: keyboard focus must show a ring, got ${JSON.stringify(focus)}`);
			const ratio = contrast(parse(focus.color), behind);
			if (ratio < 3) failures.push(`${name}: focus ring contrast ${ratio.toFixed(2)}:1 is under 3:1`);
		};
		for (const scheme of ['light', 'dark']) {
			const context = await browser.newContext({ colorScheme: scheme, viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
			const page = await context.newPage();
			// ?pagename works with plain links (wp-env) and pretty links alike.
			await page.goto(base + '/?pagename=looks', { waitUntil: 'load' });
			await page.locator('.ashbpg-case-minimal-light').waitFor();
			await page.screenshot({ path: `browser-results/looks-${scheme}.png`, fullPage: true }).catch(() => {});

			await page.addScriptTag({ path: axePath });
			const axe = await page.evaluate(async () => {
				const result = await window.axe.run({ include: [['.ashbpg-container']] }, { runOnly: ['color-contrast'] });
				return result.violations.flatMap((v) => v.nodes.map((n) => `${n.target.join(' ')}: ${n.failureSummary.replace(/\s+/g, ' ')}`));
			});
			axe.forEach((line) => failures.push(`[${scheme}] contrast: ${line}`));

			for (const look of ['minimal', 'editorial', 'bold', 'glass', 'glow', 'brutal', 'aura']) {
				for (const theme of ['light', 'dark', 'auto']) {
					const box = page.locator(`.ashbpg-case-${look}-${theme}`);
					const name = `[${scheme}] ${look}/${theme}`;
					const panel = parse(await box.evaluate((el) => getComputedStyle(el).backgroundColor));
					const paints = theme === 'dark' || (theme === 'auto' && scheme === 'dark');
					if (paints && (transparent(panel) || luminance(panel) > 0.05)) failures.push(`${name}: must paint a dark panel, got ${JSON.stringify(panel)}`);
					if (!paints && !transparent(panel)) failures.push(`${name}: must leave the page background alone, got ${JSON.stringify(panel)}`);

					const card = await box.locator('.ashbpg-item-inner').first().evaluate((el) => {
						const s = getComputedStyle(el);
						return { bg: s.backgroundColor, shadow: s.boxShadow };
					});
					if (['glow', 'brutal', 'aura'].includes(look) && transparent(parse(card.bg))) failures.push(`${name}: ${look} must give each project a card, got ${JSON.stringify(card)}`);
					if (look === 'glass' && (transparent(parse(card.bg)) || card.shadow === 'none')) failures.push(`${name}: Glass must give each project a card, got ${JSON.stringify(card)}`);
					if (look === 'minimal' && !transparent(parse(card.bg))) failures.push(`${name}: Minimal must not draw a card, got ${JSON.stringify(card)}`);

					// Focus ring against the panel behind the item (or the white page).
					const behind = paints ? panel : { r: 255, g: 255, b: 255 };
					await checkItem(box, name, behind);
					await checkPill(box, name, behind);
				}
			}
			for (const [cls, behind] of [['orange', { r: 255, g: 255, b: 255 }], ['green', { r: 255, g: 255, b: 255 }], ['darkpage', { r: 20, g: 22, b: 28 }], ['greytext', { r: 255, g: 255, b: 255 }]]) {
				await checkPill(page.locator(`.ashbpg-case-${cls}`), `[${scheme}] ${cls}`, behind);
			}
			// Brutal and Aura on a dark page with "Match page": the unchosen pills too (axe covers their labels).
			for (const look of ['brutal', 'aura']) {
				await checkPill(page.locator(`.ashbpg-case-darkpage-${look}`), `[${scheme}] darkpage ${look} unchosen`, { r: 20, g: 22, b: 28 }, 'false');
			}
			// Kit 1.1.0: a very light accent on the new looks (axe above covers their text).
			for (const look of ['glow', 'brutal', 'aura']) {
				for (const theme of ['light', 'dark']) {
					const box = page.locator(`.ashbpg-case-${look}-yellow-${theme}`);
					const panel = parse(await box.evaluate((el) => getComputedStyle(el).backgroundColor));
					await checkPill(box, `[${scheme}] ${look}/${theme} #ffd400`, theme === 'dark' ? panel : { r: 255, g: 255, b: 255 });
				}
			}
			// Kit 1.2.0: every Shadow and Font on every look (axe above covers their text).
			for (const look of ['minimal', 'editorial', 'bold', 'glass', 'glow', 'brutal', 'aura']) {
				for (const theme of ['light', 'dark']) {
					for (const shadow of ['none', 'soft', 'hard']) {
						const box = page.locator(`.ashbpg-case-style-${look}-${theme}-${shadow}`);
						const behind = theme === 'dark' ? parse(await box.evaluate((el) => getComputedStyle(el).backgroundColor)) : { r: 255, g: 255, b: 255 };
						const name = `[${scheme}] ${look}/${theme} shadow ${shadow}`;
						await checkItem(box, name, behind);
						await checkPill(box, name, behind);
						// The shadow is on the card, or on the image where the look has no card.
						const card = ['bold', 'glass', 'glow', 'brutal', 'aura'].includes(look) ? '.ashbpg-item-inner' : '.ashbpg-media';
						const drawn = await box.locator(card).first().evaluate((el) => getComputedStyle(el).boxShadow);
						const visible = drawn !== 'none' && !/^rgba\(0, 0, 0, 0\) 0px 0px 0px 0px$/.test(drawn);
						if (visible !== (shadow !== 'none')) failures.push(`${name}: the shadow must ${shadow === 'none' ? 'be gone' : 'show'}, got ${drawn}`);
						if (shadow === 'hard' && !/4px 4px 0px 0px/.test(drawn)) failures.push(`${name}: Hard must be a solid offset, got ${drawn}`);
						if (['bold', 'glass'].includes(look)) {
							const image = await box.locator('.ashbpg-media').first().evaluate((el) => getComputedStyle(el).boxShadow);
							if (image !== 'none') failures.push(`${name}: the image inside the card must not cast a second shadow, got ${image}`);
						}
					}
				}
			}
			// A chosen font wins over the theme's; without one the theme's stays.
			await page.addStyleTag({ content: 'body,h2,h3,button{font-family:Papyrus}' });
			for (const part of ['.ashbpg-title', '.ashbpg-filter-btn']) {
				for (const [cls, want] of [['style-minimal-light-hard', /^ui-monospace/], ['minimal-light', /^"?Papyrus/]]) {
					const font = await page.locator(`.ashbpg-case-${cls} ${part}`).first().evaluate((el) => getComputedStyle(el).fontFamily);
					if (!want.test(font)) failures.push(`[${scheme}] ${cls} ${part}: font must match ${want}, got ${font}`);
				}
			}
			// Corners win over a look's own corners.
			for (const [cls, want] of [['corners-round', '24px'], ['corners-sharp', '0px']]) {
				const radius = await page.locator(`.ashbpg-case-${cls} .ashbpg-item-inner`).first().evaluate((el) => getComputedStyle(el).borderTopLeftRadius);
				if (radius !== want) failures.push(`[${scheme}] ${cls}: project card radius must be ${want}, got ${radius}`);
			}
			await context.close();
		}
	} finally {
		await browser.close();
	}
	assert.deepEqual(failures, [], 'looks are readable in every theme');
	console.log('OK: every look reads in light, dark and auto, on light and dark systems');
})().catch((error) => {
	console.error(error.message || error);
	process.exit(1);
});
