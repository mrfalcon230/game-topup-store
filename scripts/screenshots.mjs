// Capture the screenshots the README shows, from a freshly seeded store.
//
// Run it against a store you just started, never against one that has been
// clicked around in, so the pictures match what a buyer gets on first boot:
//
//   docker compose up -d
//   npm install --no-save playwright
//   npx playwright install chromium
//   ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD=the-one-the-seeder-printed \
//     node scripts/screenshots.mjs
//
// BASE_URL defaults to http://localhost:8000. LOCALE defaults to ar, because
// the README shows the Arabic interface. Set LOCALE=en for the English set.
//
// The four files it writes are the four the README embeds:
//   docs/screenshots/storefront-home.png
//   docs/screenshots/storefront-grid.png
//   docs/screenshots/cart.png
//   docs/screenshots/admin-dashboard.png

import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.BASE_URL || 'http://localhost:8000';
const locale = process.env.LOCALE || 'ar';
const outDir = process.env.OUT_DIR || 'docs/screenshots';
const width = Number(process.env.WIDTH || 1440);
const height = Number(process.env.HEIGHT || 900);

const email = process.env.ADMIN_EMAIL;
const password = process.env.ADMIN_PASSWORD;

const shot = async (page, name) => {
    const file = path.join(outDir, `${name}.png`);
    await page.screenshot({ path: file, fullPage: false });
    console.log(`${file}  ${width}x${height}`);
};

const settle = async (page) => {
    // Lazy images and the font swap both move the layout after load.
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(400);
};

const run = async () => {
    await mkdir(outDir, { recursive: true });

    const browser = await chromium.launch();
    const context = await browser.newContext({
        viewport: { width, height },
        deviceScaleFactor: 1,
        locale: locale === 'ar' ? 'ar-EG' : 'en-US',
    });
    const page = await context.newPage();

    // 1. The home page.
    await page.goto(`${base}/?lang=${locale}`, { waitUntil: 'domcontentloaded' });
    await settle(page);
    await shot(page, 'storefront-home');

    // 2. The product grid: the home page scrolled to the catalogue.
    const grid = page.locator('.tu-pgrid, #all-cards, [data-products]').first();
    if (await grid.count()) {
        await grid.scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);
        await shot(page, 'storefront-grid');
    } else {
        await page.goto(`${base}/#all-cards`, { waitUntil: 'domcontentloaded' });
        await settle(page);
        await shot(page, 'storefront-grid');
    }

    // 3. The cart, with one product in it. The add button lives on the product
    // page, so open the first card and press it there, the way a shopper does.
    await page.goto(`${base}/?lang=${locale}`, { waitUntil: 'domcontentloaded' });
    await settle(page);
    const card = page.locator('.tu-pcard a').first();
    if (await card.count()) {
        await card.click();
        await page.waitForLoadState('domcontentloaded');
        await settle(page);
        const add = page.locator('[data-add-to-cart]').first();
        if (await add.count()) {
            await add.click();
            await page.waitForTimeout(700);
        }
    }
    await page.goto(`${base}/cart?lang=${locale}`, { waitUntil: 'domcontentloaded' });
    await settle(page);
    await shot(page, 'cart');

    // 4. The admin dashboard. Needs the seeded admin account.
    if (email && password) {
        await page.goto(`${base}/login`, { waitUntil: 'domcontentloaded' });
        await page.fill('input[name="email"]', email);
        await page.fill('input[name="password"]', password);
        await Promise.all([
            page.waitForURL(/\/admin/, { timeout: 20000 }).catch(() => {}),
            page.click('button[type="submit"]'),
        ]);
        if (!page.url().includes('/admin')) {
            throw new Error(`the admin sign-in did not land on /admin, it landed on ${page.url()}`);
        }
        await page.goto(`${base}/admin`, { waitUntil: 'domcontentloaded' });
        await settle(page);
        await shot(page, 'admin-dashboard');
    } else {
        console.log('ADMIN_EMAIL and ADMIN_PASSWORD are not set, so the admin dashboard was skipped');
    }

    await browser.close();
};

run().catch((error) => {
    console.error(error.message);
    process.exit(1);
});
