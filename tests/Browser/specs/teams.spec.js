import { expect, test } from '../support/desk.js';

test.use({ teams: true });

test('a company only sees its own rows, and switching shows the other', async ({ page, desk }) => {
    await desk.open('');
    await expect(page).toHaveURL(/\/desk\/team\/1/);
    await desk.open('/team/1/posts');
    await expect(desk.main).toContainText('of 57');
    await expect(desk.row('Post number 60')).toHaveCount(0);

    const switcher = page.getByRole('complementary').locator('[data-team]');
    await switcher.locator('summary').click();
    await switcher.getByText('Globex').click();
    await expect(page).toHaveURL(/\/desk\/team\/2/);
    await desk.open('/team/2/posts');
    await expect(desk.rows).toHaveCount(3);
    await expect(desk.row('Post number 60')).toBeVisible();
});

test('a row of another company cannot be opened', async ({ page, problems }) => {
    const answer = await page.goto('/desk/team/2/posts/record/57');
    expect(answer.status()).toBe(404);
    problems.length = 0;
});
