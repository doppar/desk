import { expect, test } from '../support/desk.js';

test.beforeEach(async ({ desk }) => desk.open('/posts'));

test('searches when Enter is pressed, and never while typing', async ({ page, desk }) => {
    const requests = [];
    page.on('request', (request) => requests.push(request.url()));

    await page.keyboard.press('/');
    await expect(desk.search).toBeFocused();
    await desk.search.pressSequentially('number 57', { delay: 20 });
    await page.waitForTimeout(500);
    expect(requests).toEqual([]);

    await page.keyboard.press('Enter');
    await expect(desk.rows).toHaveCount(1);
    await expect(desk.row('Post number 57')).toBeVisible();
    await expect(page).toHaveURL(/filter=number\+57/);

    await desk.button('Clear the search').click();
    await expect(desk.rows).toHaveCount(25);
});

test('filters by a column from the menu, and keeps the filter in the address', async ({ page, desk }) => {
    await desk.button('Filter').click();
    await desk.button('Status', desk.dialog).click();
    await desk.dialog.getByRole('checkbox', { name: 'Draft' }).click();
    await expect(page).toHaveURL(/status/);
    await page.keyboard.press('Escape');
    await expect(desk.main).toContainText('1–15 of 15');

    await page.reload();
    await expect(desk.main).toContainText('1–15 of 15');
    await desk.button('Remove Status').click();
    await expect(desk.main).toContainText('1–25 of 60');
});

test('opens a view, and saves a new one', async ({ page, desk }) => {
    const views = desk.main.getByRole('navigation', { name: 'Views' });
    await views.getByRole('button', { name: /^Drafts/ }).click();
    await expect(desk.main).toContainText('1–15 of 15');
    await desk.search.fill('number 4');
    await page.keyboard.press('Enter');
    await expect(desk.main).toContainText('1–5 of 5');

    await desk.button('Save as view').click();
    await desk.dialog.getByRole('textbox').first().fill('Fours');
    await page.keyboard.press('Enter');
    await expect(views.getByRole('button', { name: /^Fours/ })).toBeVisible();

    await desk.open('/posts');
    await views.getByRole('button', { name: /^Fours/ }).click();
    await expect(desk.main).toContainText('1–5 of 5');
});

test('sorts by a heading', async ({ desk }) => {
    await desk.button('Views').click();
    await expect(desk.rows.first()).toContainText('Post number 1');
    await expect(desk.rows.nth(1)).toContainText('Post number 2');
    await desk.button('Views').click();
    await expect(desk.rows.first()).toContainText('Post number 60');
});

test('turns pages and changes how many rows show', async ({ desk }) => {
    await desk.button('Next page').click();
    await expect(desk.main).toContainText('26–50 of 60');
    await desk.main.getByLabel('Rows per page').selectOption('100');
    await expect(desk.rows).toHaveCount(60);
});

test('hides a column, and remembers it', async ({ page, desk }) => {
    const heading = desk.main.getByRole('columnheader', { name: /^Author/ });
    await desk.button('Menu of Author').click();
    await desk.button('Hide column', desk.dialog).click();
    await expect(heading).toBeHidden();
    await page.reload();
    await expect(desk.rows).toHaveCount(25);
    await expect(heading).toBeHidden();

    await desk.button('Display').click();
    await desk.dialog.getByRole('switch', { name: 'Author' }).click();
    await expect(heading).toBeVisible();
});

test('changes a total under a column', async ({ page, desk }) => {
    await expect(desk.button('Views, Sum')).toContainText('18,300');
    await desk.button('Views, Sum').click();
    await desk.dialog.getByRole('radio', { name: 'Highest' }).click();
    await expect(desk.button('Views, Highest')).toContainText('600');
    await expect(page).toHaveURL(/totals=/);
});

test('changes a value inside the grid', async ({ page, desk }) => {
    await desk.row('Post number 60').getByRole('button', { name: 'Change Title' }).click();
    await desk.dialog.getByRole('textbox').fill('A better title');
    await page.keyboard.press('Enter');
    await expect(desk.row('A better title')).toBeVisible();

    await desk.row('A better title').getByRole('button', { name: 'Change Status' }).click();
    await desk.dialog.getByRole('radio', { name: 'Active' }).click();
    await expect(desk.row('A better title')).toContainText('Active');
    await page.reload();
    await expect(desk.row('A better title')).toContainText('Active');
});

test('refuses a wrong value inside the grid', async ({ page, desk, problems }) => {
    await desk.row('Post number 60').getByRole('button', { name: 'Change Title' }).click();
    await desk.dialog.getByRole('textbox').fill('ab');
    await page.keyboard.press('Enter');
    await expect(page.getByText(/at least 3/)).toBeVisible();
    await page.reload();
    await expect(desk.row('Post number 60')).toBeVisible();
    problems.length = 0;
});

test('runs an action on several rows', async ({ page, desk }) => {
    for (const number of [60, 56]) {
        await desk.main.getByRole('checkbox', { name: `Select Post number ${number}` }).check();
    }

    await expect(page.getByText('2 selected')).toBeVisible();
    await page.getByRole('button', { name: 'Activate', exact: true }).click();
    await expect(desk.row('Post number 60')).toContainText('Active');
    await expect(desk.row('Post number 56')).toContainText('Active');
    await expect(desk.main.getByRole('button', { name: /^Drafts/ })).toContainText('13');
});

test('deletes a row after asking, and brings it back', async ({ desk }) => {
    await desk.act('Post number 60', 'Delete');
    await desk.button('Delete', desk.question).click();
    await expect(desk.row('Post number 60')).toHaveCount(0);

    await desk.open('/posts:deleted');
    await desk.act('Post number 60', 'Restore');
    await expect(desk.row('Post number 60')).toHaveCount(0);
    await desk.open('/posts');
    await expect(desk.row('Post number 60')).toBeVisible();
});

test('says so when nothing matches', async ({ page, desk }) => {
    await desk.search.fill('nothing is called this');
    await page.keyboard.press('Enter');
    await expect(desk.rows.locator('input[type=checkbox]')).toHaveCount(0);
    await expect(desk.main.getByRole('heading', { level: 2 })).toBeVisible();
});
