import { expect, test } from '../support/desk.js';

const PAGES = ['', '/posts', '/posts/create', '/posts/record/57', '/categories', '/products/create', '/shop-settings', '/media', '/roles', '/users', '/account'];

test('finds a row from anywhere', async ({ page, desk }) => {
    await desk.open('');
    await page.keyboard.press('Control+k');
    await page.keyboard.type('number 57');
    await page.keyboard.press('Enter');
    await page.getByRole('option', { name: /Post number 57/ }).click();
    await expect(page).toHaveURL(/\/posts\/record\/57/);
});

test('shows a notice behind the bell', async ({ page, desk }) => {
    await desk.open('/shop-settings');
    await desk.button('Send me a notice').click();
    await desk.dialog.getByLabel('Message').fill('The shop opens at nine');
    await desk.dialog.getByRole('button').last().click();
    await expect(page.getByText('Look at the bell.')).toBeVisible();
    await page.reload();
    await page.getByLabel('Notifications').click();
    await expect(page.locator('header details[open]')).toContainText('The shop opens at nine');
});

test('moves a category by dragging, and with the keyboard', async ({ page, desk }) => {
    await desk.open('/categories');
    await expect(desk.rows).toContainText(['News', 'Guides', 'Stories', 'Events']);

    const from = await desk.button('Move Events').boundingBox();
    const to = await desk.row('News').boundingBox();
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(from.x + from.width / 2, to.y + 20, { steps: 12 });
    await page.mouse.move(from.x + from.width / 2, to.y + 2, { steps: 4 });
    await page.mouse.up();
    await expect(desk.rows).toContainText(['Events', 'News', 'Guides', 'Stories']);
    await page.waitForLoadState('networkidle');
    await page.reload();
    await expect(desk.rows).toContainText(['Events', 'News', 'Guides', 'Stories']);

    await desk.button('Move Events').focus();
    await page.keyboard.press('Alt+ArrowDown');
    await expect(desk.rows).toContainText(['News', 'Events', 'Guides', 'Stories']);
    await page.waitForLoadState('networkidle');
    await page.reload();
    await expect(desk.rows).toContainText(['News', 'Events', 'Guides', 'Stories']);
});

test('gives a role to a person', async ({ page, desk }) => {
    await desk.open('/users/record/3/edit');
    await desk.pick(/^Roles/, 'Writer');
    await page.keyboard.press('Escape');
    await desk.save();
    await desk.open('/users');
    await expect(desk.row('Nora Nobody')).toContainText('Writer');
});

test('speaks another language from right to left', async ({ page, desk }) => {
    await desk.open('/account');
    await desk.button('العربية').click();
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    await desk.open('/posts');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(desk.rows).toHaveCount(25);
});

test('changes the appearance from the menu, and remembers it', async ({ page, desk }) => {
    await desk.open('/posts');
    const paper = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    const light = await paper();
    await page.getByLabel('Your account').click();
    await page.getByText('Appearance').click();
    await page.getByRole('button', { name: 'Dark' }).click();
    await expect.poll(paper).not.toBe(light);
    const dark = await paper();
    await page.reload();
    expect(await paper()).toBe(dark);
});

test('opens the menu on a phone', async ({ page, desk }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await desk.open('');
    const link = page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Products' });
    await expect(link).not.toBeInViewport();
    await page.getByRole('button', { name: 'Open the menu' }).click();
    await link.click();
    await expect(page.getByRole('heading', { name: 'Products' })).toBeVisible();
});

for (const theme of ['light', 'dark']) {
    for (const [device, viewport] of Object.entries({ desktop: { width: 1360, height: 860 }, phone: { width: 375, height: 812 } })) {
        test(`every page fits and is readable, ${theme} on a ${device}`, async ({ page, desk }) => {
            await page.setViewportSize(viewport);
            await page.addInitScript((value) => localStorage.setItem('desk-theme', value), theme);

            for (const path of PAGES) {
                await desk.open(path);
                await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
                const look = await page.evaluate(() => {
                    const brush = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
                    const shade = (color) => {
                        brush.fillStyle = color;
                        brush.fillRect(0, 0, 1, 1);
                        const [red, green, blue] = brush.getImageData(0, 0, 1, 1).data;

                        return (red + green + blue) / 3;
                    };

                    return {
                        tooWide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                        paper: shade(getComputedStyle(document.body).backgroundColor),
                        ink: shade(getComputedStyle(document.querySelector('h1')).color),
                    };
                });

                expect.soft(look.tooWide, `${path} is wider than the screen`).toBeLessThanOrEqual(0);
                expect.soft(theme === 'dark' ? look.ink - look.paper : look.paper - look.ink, `${path} has no contrast`).toBeGreaterThan(120);
            }
        });
    }
}
