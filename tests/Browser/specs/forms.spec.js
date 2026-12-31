import { expect, test } from '../support/desk.js';

test('creates a post, after showing what is missing', async ({ page, desk, problems }) => {
    await desk.open('/posts/create');
    await desk.button('Create post').click();
    await expect(desk.main.getByLabel('Title')).toHaveAttribute('aria-invalid', 'true');
    problems.length = 0;

    await desk.main.getByLabel('Title').fill('Written in a browser');
    await desk.main.getByRole('textbox', { name: 'Text' }).click();
    await page.keyboard.type('Plain and ');
    await page.keyboard.press('Control+b');
    await page.keyboard.type('bold');
    await desk.main.getByRole('radio', { name: 'Active' }).check({ force: true });
    await desk.pick(/^Category/, 'Guides');
    await desk.button('Create post').click();

    await expect(page).toHaveURL(/\/posts\/record\/61/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Written in a browser');
    await desk.open('/posts/record/61');
    await expect(desk.main.locator('strong, b').filter({ hasText: /^bold$/ })).toBeVisible();
    await expect(desk.main.getByRole('link', { name: 'Guides' })).toBeVisible();
});

test('changes a post, and undoes it from the history', async ({ page, desk }) => {
    await desk.open('/posts/record/57/edit');
    await desk.main.getByLabel('Title').fill('Changed title');
    await desk.save();

    await desk.open('/posts/record/57');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Changed title');
    await desk.button('History').click();
    await expect(desk.dialog).toContainText('Post number 57');
    await desk.dialog.getByRole('button', { name: /undo|put back|restore/i }).first().click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Post number 57');
});

test('makes a copy of a post', async ({ page, desk }) => {
    await desk.open('/posts');
    await desk.act('Post number 60', 'Duplicate');
    await expect(desk.main.getByLabel('Title')).toHaveValue(/Post number 60/);
    await desk.main.getByLabel('Title').fill('The copy');
    await desk.button('Create post').click();
    await expect(page).toHaveURL(/\/posts\/record\/61/);
});

test('creates and changes a category in a modal', async ({ page, desk, problems }) => {
    await desk.open('/categories');
    await desk.main.getByRole('link', { name: 'New category' }).click();
    await desk.dialog.getByLabel('Name').fill('News');
    await desk.button('Create category', desk.dialog).click();
    await expect(desk.dialog.getByLabel('Name')).toHaveAttribute('aria-invalid', 'true');
    problems.length = 0;

    await desk.dialog.getByLabel('Name').fill('Recipes');
    await desk.button('Create category', desk.dialog).click();
    await expect(desk.dialog).toHaveCount(0);
    await expect(desk.row('Recipes')).toBeVisible();

    await desk.row('Recipes').hover();
    await desk.main.getByRole('link', { name: 'Edit Recipes' }).click();
    await desk.dialog.getByLabel('Name').fill('Food');
    await page.keyboard.press('Enter');
    await expect(desk.row('Food')).toBeVisible();
});

test('creates a product step by step', async ({ page, desk }) => {
    await desk.open('/products/create');
    await desk.main.getByLabel('Name').fill('Umbrella');
    await desk.button('Add item').click();
    await desk.main.getByRole('group', { name: 'Sizes' }).getByLabel('Name').fill('Large');
    await desk.main.getByRole('group', { name: 'Sizes' }).getByLabel('Amount').fill('3');
    await desk.button('Next').click();
    await desk.main.getByLabel('Price').fill('19.90');
    await desk.main.getByLabel('Stock').fill('7');
    await desk.button('Next').click();
    await desk.main.getByRole('radio', { name: 'Active' }).check({ force: true });
    await desk.button('Next').click();
    await expect(desk.main).toContainText('Umbrella');
    await desk.button('Create product').click();
    await expect(page).toHaveURL(/\/products\/record\/5/);
    await desk.open('/products');
    await expect(desk.row('Umbrella')).toContainText('19.90');
});

test('adds a comment on the page of a post', async ({ desk }) => {
    await desk.open('/posts/record/57');
    await desk.main.getByRole('link', { name: 'New comment' }).click();
    await desk.dialog.getByLabel('Body').fill('Written below the post');
    await desk.button('Create comment', desk.dialog).click();
    await expect(desk.row('Written below the post')).toBeVisible();
    await expect(desk.main.getByRole('link', { name: 'Comments 4' })).toBeVisible();
});

test('saves the settings of a page', async ({ page, desk }) => {
    await desk.open('/shop-settings');
    await desk.main.getByLabel('Shop name').fill('Book shop');
    await desk.save();
    await page.reload();
    await expect(desk.main.getByLabel('Shop name')).toHaveValue('Book shop');
});

test('asks before leaving with unsaved changes', async ({ page, desk }) => {
    await desk.open('/posts/record/57/edit');
    await desk.main.getByLabel('Title').fill('Not saved');
    const asked = page.waitForEvent('dialog');
    page.goto('/desk/posts').catch(() => {});
    const dialog = await asked;
    expect(dialog.type()).toBe('beforeunload');
    await dialog.dismiss();
    await expect(desk.main.getByLabel('Title')).toHaveValue('Not saved');
});

test('runs an action on the page of a post after asking', async ({ desk }) => {
    await desk.open('/posts/record/57');
    await desk.button('Hide').click();
    await expect(desk.question).toContainText('Hide this from the site?');
    await desk.button('Hide', desk.question).click();
    await expect(desk.button('Activate')).toBeVisible();
    await expect(desk.main).toContainText('Draft');
});
