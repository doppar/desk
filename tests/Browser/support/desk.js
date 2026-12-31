import { expect, test as base } from 'playwright/test';
import { Shop } from './shop.js';

const PEOPLE = ['admin', 'writer'];

export { expect };

export const test = base.extend({
    teams: [false, { option: true, scope: 'worker' }],

    person: ['admin', { option: true }],

    shop: [async ({ browser, teams }, use) => {
        const shop = new Shop(teams);

        try {
            await shop.open();
            shop.logins = {};

            for (const person of PEOPLE) {
                const context = await browser.newContext({ baseURL: shop.url });
                const page = await context.newPage();
                await logIn(page, person);
                shop.logins[person] = await context.storageState();
                await context.close();
            }

            shop.keep();
            await use(shop);
        } finally {
            shop.close();
        }
    }, { scope: 'worker', timeout: 60000 }],

    baseURL: async ({ shop }, use) => use(shop.url),

    storageState: async ({ shop, person }, use) => use(person ? shop.logins[person] : undefined),

    /** What went wrong behind the page, which fails the test unless it is taken out of the list. */
    problems: [async ({ shop, context }, use) => {
        const problems = [];
        shop.reset();

        context.on('weberror', (error) => problems.push(`Script: ${error.error().stack}`));
        context.on('console', (message) => {
            if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
                problems.push(`Console: ${message.text()}`);
            }
        });
        context.on('response', (response) => {
            if (response.status() >= 400) {
                problems.push(`${response.status()}: ${response.request().method()} ${new URL(response.url()).pathname}`);
            }
        });

        await use(problems);
        expect(problems, shop.log()).toEqual([]);
    }, { auto: true }],

    desk: async ({ page }, use) => use(new Desk(page)),
});

async function logIn(page, person) {
    await fillLogin(page, person);
    await page.waitForURL((url) => !url.pathname.endsWith('/login'));
}

export async function fillLogin(page, person, password = 'password') {
    await page.goto('/desk/login');
    await page.getByLabel('Email address').fill(`${person}@example.com`);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Log in' }).click();
}

class Desk {
    constructor(page) {
        this.page = page;
        this.main = page.getByRole('main');
        this.rows = this.main.locator('tbody tr');
        this.dialog = page.getByRole('dialog');
        this.question = page.getByRole('alertdialog');
        this.search = this.main.getByRole('combobox', { name: /^Search/ });
    }

    async open(path) {
        await this.page.goto(`/desk${path}`);
        await this.page.waitForLoadState('networkidle');
    }

    button(name, within = this.main) {
        return within.getByRole('button', { name, exact: true });
    }

    /** Save the form and wait until the page says that it did. */
    async save() {
        await this.button('Save changes').click();
        await expect(this.page.getByText(/ saved\.$/)).toBeVisible();
        await expect(this.button('Save changes')).toBeDisabled();
    }

    row(name) {
        return this.rows.filter({ has: this.page.getByRole('checkbox', { name: `Select ${name}`, exact: true }) });
    }

    /** Choose an entry of the menu at the end of a row. */
    async act(name, action) {
        await this.button(`Actions for ${name}`).click();
        await this.button(action, this.dialog).click();
    }

    /** Pick an answer of a field that opens a list. */
    async pick(field, answer, within = this.main) {
        await within.getByRole('button', { name: field }).click();
        await this.dialog.getByRole('radio', { name: answer }).or(this.dialog.getByRole('checkbox', { name: answer })).first().click();
    }
}
