import { readFileSync } from 'node:fs';
import { expect, test } from '../support/desk.js';

const PICTURE = {
    name: 'dot.png',
    mimeType: 'image/png',
    buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64'),
};

async function choose(page, button, file) {
    const chooser = page.waitForEvent('filechooser');
    await button.click();
    await (await chooser).setFiles(file);
}

test('uploads a picture to the library', async ({ page, desk }) => {
    await desk.open('/media');
    await choose(page, desk.button('Upload files'), PICTURE);
    await expect(desk.main.getByRole('group', { name: 'Files' })).toContainText('dot');
    await desk.open('/media');
    await expect(desk.main.getByRole('group', { name: 'Files' })).toContainText('dot');
    await desk.main.getByRole('group', { name: 'View' }).getByRole('button', { name: 'Table' }).click();
    await expect(desk.main).toContainText('dot');
});

test('puts a picture on a post', async ({ page, desk }) => {
    await desk.open('/posts/record/57/edit');
    await choose(page, desk.main.getByRole('button', { name: 'Image', exact: true }), PICTURE);
    await expect(desk.main.locator('img[src]').last()).toBeVisible();
    await desk.save();
    await desk.open('/posts/record/57');
    await expect.poll(() => desk.main.locator('dd img').first().evaluate((image) => image.naturalWidth)).toBe(1);
});

test('exports the rows that are filtered', async ({ page, desk }) => {
    await desk.open('/posts?filter=status:draft');
    await desk.button('Export posts').click();
    await desk.dialog.getByRole('radio', { name: 'CSV' }).check({ force: true });
    const download = page.waitForEvent('download');
    await desk.button('Export', desk.dialog).click();
    const lines = readFileSync(await (await download).path(), 'utf8').trim().split('\n');
    expect(lines).toHaveLength(16);
    expect(lines[0]).toContain('Title');
    expect(lines[1]).toContain('Post number 60');
});

test('imports rows from a file', async ({ page, desk }) => {
    await desk.open('/categories');
    await desk.button('Import categories').click();
    await choose(page, desk.dialog.getByRole('button', { name: /Choose a file/ }), { name: 'categories.csv', mimeType: 'text/csv', buffer: Buffer.from('Name,Active\nMusic,1\nSport,0\n') });
    await desk.button('Check the file', desk.dialog).click();
    await desk.dialog.getByRole('button', { name: /^Import/ }).click();
    await expect(desk.dialog).toContainText(/2 (rows|categories|new)/i);
    await desk.open('/categories');
    await expect(desk.row('Music')).toContainText('Active');
    await expect(desk.row('Sport')).toContainText('Draft');
});

test('refuses a file that is not a picture', async ({ page, desk, problems }) => {
    await desk.open('/posts/record/57/edit');
    await choose(page, desk.main.getByRole('button', { name: 'Image', exact: true }), { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Not a picture') });
    await expect(page.getByText(/Choose a file of the type/)).toBeVisible();
    await expect(desk.button('Save changes')).toBeDisabled();
    problems.length = 0;
});
