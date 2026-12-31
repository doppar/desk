import { expect, fillLogin, test } from '../support/desk.js';

test.describe('a guest', () => {
    test.use({ person: null });

    test('has to log in, and comes back to the page they asked for', async ({ page }) => {
        await page.goto('/desk/products');
        await expect(page).toHaveURL(/\/desk\/login/);
        await page.getByLabel('Email address').fill('admin@example.com');
        await page.getByLabel('Password', { exact: true }).fill('password');
        await page.keyboard.press('Enter');
        await expect(page.getByRole('heading', { name: 'Products' })).toBeVisible();
    });

    test('sees why a wrong password does not work', async ({ page, problems }) => {
        await fillLogin(page, 'admin', 'wrong');
        await expect(page.getByText('The email address or password is not correct.')).toBeVisible();
        await expect(page).toHaveURL(/\/desk\/login/);
        problems.length = 0;
    });

    test('is refused without a role', async ({ page, problems }) => {
        await fillLogin(page, 'nobody');
        await expect(page.getByRole('main')).toContainText(/access|allowed/);
        await page.goto('/desk/posts');
        await expect(page).toHaveURL(/\/desk\/login/);
        problems.length = 0;
    });
});

test('a person can log out', async ({ page, desk }) => {
    await desk.open('');
    await desk.button('Log out').click();
    await expect(page).toHaveURL(/\/desk\/login/);
    await page.goto('/desk/posts');
    await expect(page).toHaveURL(/\/desk\/login/);
});

test.describe('a writer', () => {
    test.use({ person: 'writer' });

    test('only gets what the role allows', async ({ page, desk, problems }) => {
        await desk.open('/posts');
        await expect(desk.rows).toHaveCount(25);
        await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Products' })).toHaveCount(0);
        await expect(desk.main.getByRole('link', { name: 'New post' })).toHaveCount(0);
        await desk.button('Actions for Post number 60').click();
        await expect(desk.button('Edit', desk.dialog)).toBeVisible();
        await expect(desk.button('Delete', desk.dialog)).toHaveCount(0);

        const answer = await page.goto('/desk/products');
        expect(answer.status()).toBe(403);
        problems.length = 0;
    });
});
