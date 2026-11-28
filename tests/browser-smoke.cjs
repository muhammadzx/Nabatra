const assert = require('node:assert/strict');
const { chromium } = require(process.env.JORDAN_PLAYWRIGHT || 'playwright');
const base = process.env.JORDAN_URL || 'http://127.0.0.1:8765';

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.JORDAN_CHROMIUM || undefined });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('response', response => {
            if (response.url().startsWith(base) && response.status() >= 400 && !response.url().endsWith('/favicon.ico')) {
                errors.push(response.status() + ' ' + response.url());
            }
        });
        const open = async path => {
            const response = await page.goto(base + path, { waitUntil: 'domcontentloaded' });
            assert.equal(response.status(), 200, path);
            await page.locator('main h1').waitFor();
        };

        await open('/');
        assert.equal(await page.locator('#featured .destination').count(), 6, 'Seed the catalog before running this test.');
        const broken = await page.locator('main img').evaluateAll(async images => {
            await Promise.all(images.map(image => { image.loading = 'eager'; return image.decode().catch(() => {}); }));
            return images.filter(image => !image.naturalWidth).map(image => image.src);
        });
        assert.deepEqual(broken, []);

        await page.locator('#featured .destination').first().click();
        await page.getByRole('heading', { name: 'Plan your visit' }).waitFor();
        await open('/marketplace');
        await page.getByRole('textbox', { name: 'Search' }).count().then(async count => {
            if (count) await page.getByRole('textbox', { name: 'Search' }).fill('Sand');
            else await page.getByRole('searchbox', { name: 'Search' }).fill('Sand');
        });
        await page.getByRole('button', { name: 'Apply filters' }).click();
        await page.getByRole('link', { name: 'Sand & Sky Desert Camp' }).click();
        await page.getByRole('heading', { name: 'Book this experience' }).waitFor();

        for (const width of [320, 375, 390, 768, 1024, 1440, 1920]) {
            await page.setViewportSize({ width, height: 864 });
            for (const path of ['/', '/marketplace', '/destinations', '/planner', '/community', '/account/login']) {
                await open(path);
                const widths = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
                assert.ok(widths[0] <= widths[1] + 1, path + ' overflows at ' + width + ': ' + widths);
            }
        }
        await page.setViewportSize({ width: 390, height: 844 });
        await open('/planner');
        await page.getByRole('combobox', { name: 'Planning mode' }).selectOption('ai');
        for (let step = 1; step < 8; step++) {
            assert.equal(await page.locator('[data-plan-progress]').textContent(), 'Step ' + step + ' of 8');
            await page.getByRole('button', { name: 'Continue' }).click();
        }
        await page.getByRole('button', { name: 'Generate itinerary' }).waitFor();
        await open('/');
        const menu = page.getByRole('button', { name: 'Toggle navigation' });
        await menu.click();
        assert.equal(await menu.getAttribute('aria-expanded'), 'true');
        await page.keyboard.press('Escape');
        assert.equal(await menu.getAttribute('aria-expanded'), 'false');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        assert.equal(await page.locator('.hero-image').evaluate(node => getComputedStyle(node).transform), 'none');
        assert.equal(await page.evaluate(() => localStorage.length), 0);
        assert.deepEqual(errors, []);
        console.log('Browser smoke passed: database catalog navigation and search, image loading, seven viewport widths, keyboard menu and reduced motion.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
