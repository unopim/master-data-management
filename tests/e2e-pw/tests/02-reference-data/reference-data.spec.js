const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, choose, chooseAsync, confirm, save, modal } = require('../../utils/ui');

test.describe('Reference data', () => {
  test('a code list is created, renamed and deleted', async ({ page, uid }) => {
    const code = `e2e_list_${uid}`;

    await open(page, 'code-lists/create');
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="translations[en_US][name]"]').fill(`E2E List ${uid}`);
    await save(page);
    await expect(page).toHaveURL(/code-lists\/\d+\/edit/);

    await page.locator('input[name="translations[en_US][name]"]').fill(`E2E List ${uid} renamed`);
    await save(page);
    await expectToast(page, 'Code list updated successfully.');

    await open(page, 'code-lists');
    await search(page, code);
    await confirm(page, row(page, code).locator('[title="Delete"]'));
    await expectToast(page, 'Code list deleted successfully.');
  });

  test('a code list without a code or name is refused', async ({ page }) => {
    await open(page, 'code-lists/create');
    await page.locator('input[name="owner"]').fill('Somebody');
    await save(page);

    await expect(page.getByText(/is required/i).first()).toBeVisible();
    await expect(page).toHaveURL(/code-lists\/create/);
  });

  test('an edited code list keeps its owner and description', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);
    await page.locator('input[name="owner"]').fill(`Owner ${uid}`);
    await page.locator('[name="translations[en_US][description]"]').fill(`Described ${uid}`);
    await save(page);
    await expectToast(page, 'Code list updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.locator('input[name="owner"]')).toHaveValue(`Owner ${uid}`);
    await expect(page.locator('[name="translations[en_US][description]"]')).toHaveValue(`Described ${uid}`);
  });

  test('an edited code keeps its new label and sort order', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);
    await page.getByRole('button', { name: 'Add Code' }).click();
    await page.locator('input[name="code"]').fill('RED');
    await page.locator('input[name="label[en_US]"]').fill('Colour RED');
    await page.getByRole('button', { name: 'Save Code' }).click();

    await row(page, 'Colour RED').getByRole('button', { name: 'Edit' }).click();
    await expect(page.locator('input[name="code"]')).toHaveAttribute('readonly', /.*/);
    await page.locator('input[name="label[en_US]"]').fill('Crimson');
    await page.locator('input[name="sort"]').fill('42');
    await modal(page).getByRole('button', { name: 'Save Code' }).click();
    await expectToast(page, 'Code updated successfully.');

    await page.reload();
    await ready(page);
    await row(page, 'Crimson').getByRole('button', { name: 'Edit' }).click();
    await expect(page.locator('input[name="label[en_US]"]')).toHaveValue('Crimson');
    await expect(page.locator('input[name="sort"]')).toHaveValue('42');
  });

  test('an edited alias keeps its new target', async ({ page, data, uid }) => {
    const term = `aka ${uid}`;

    await data.post('code-lists/aliases', { scope_type: 'global', term, target: 'OLD' });
    await open(page, 'code-lists/aliases');
    await search(page, term);
    await row(page, term).getByRole('button', { name: 'Edit' }).click();
    await page.locator('input[name="target"]').fill(`NEW-${uid}`);
    await modal(page).getByRole('button', { name: 'Save Alias' }).click();
    await expectToast(page, 'Alias updated successfully.');

    await open(page, 'code-lists/aliases');
    await search(page, term);
    await expect(row(page, term)).toContainText(`NEW-${uid}`);
    await row(page, term).getByRole('button', { name: 'Edit' }).click();
    await expect(page.locator('input[name="target"]')).toHaveValue(`NEW-${uid}`);
  });

  test('codes are added, published as a version and drafted again', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);

    for (const code of ['RED', 'BLUE']) {
      await page.getByRole('button', { name: 'Add Code' }).click();
      await page.locator('input[name="code"]').fill(code);
      await page.locator('input[name="label[en_US]"]').fill(`Colour ${code}`);
      await page.getByRole('button', { name: 'Save Code' }).click();
      await expect(row(page, `Colour ${code}`)).toBeVisible();
    }

    await confirm(page, row(page, 'Colour BLUE').getByRole('button', { name: 'Delete' }));
    await expect(row(page, 'Colour BLUE')).toHaveCount(0);

    await confirm(page, page.getByRole('button', { name: 'Publish', exact: true }));
    await expectToast(page, 'Version 1 published successfully.');
    await expect(page.getByRole('button', { name: 'Add Code' })).toHaveCount(0);

    await page.getByRole('button', { name: 'New Draft' }).click();
    await ready(page);
    await expect(page.getByRole('button', { name: 'Add Code' })).toBeVisible();
  });

  test('an alias is created, resolves its term and is deleted', async ({ page, data, uid }) => {
    const term = `grn ${uid}`;

    await open(page, 'code-lists/aliases');
    await page.getByRole('button', { name: 'Create Alias' }).click();
    await choose(page, 'scope_type', /global/i);
    await page.locator('input[name="term"]').fill(term);
    await page.locator('input[name="target"]').fill('GREEN');
    await page.getByRole('button', { name: 'Save Alias' }).click();
    await expectToast(page, 'Alias created successfully.');

    await page.locator('input[name="resolve_term"]').fill(term);
    await page.getByRole('button', { name: 'Resolve', exact: true }).click();
    await expect(page.getByText('GREEN').first()).toBeVisible();

    await search(page, term);
    await confirm(page, row(page, term).getByRole('button', { name: 'Delete' }));
    await expect(row(page, term)).toHaveCount(0);
  });
});

test.describe('Code list attribute sync', () => {
  let attribute;

  test.beforeEach(async ({ data, uid }) => {
    attribute = await data.attribute(`e2e_sync_${uid}`, 'select', { swatch_type: 'text' });
  });

  test.afterEach(async ({ data }) => {
    await data.dropAttribute(attribute.id);
  });

  test('a published code list fills the options of its linked attribute', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);
    await page.getByRole('button', { name: 'Add Code' }).click();
    await page.locator('input[name="code"]').fill('RED');
    await page.locator('input[name="label[en_US]"]').fill('Colour RED');
    await page.getByRole('button', { name: 'Save Code' }).click();
    await expect(row(page, 'Colour RED')).toBeVisible();
    await confirm(page, page.getByRole('button', { name: 'Publish', exact: true }));
    await expectToast(page, 'Version 1 published successfully.');

    await open(page, `code-lists/${list.id}/edit`);
    await chooseAsync(page, 'attribute_id', attribute.code);
    await save(page);
    await expectToast(page, 'Code list updated successfully.');

    await open(page, `code-lists/${list.id}/edit`);
    await page.getByRole('button', { name: 'Sync now' }).click();
    await expectToast(page, 'Option sync queued.');

    await expect(async () => {
      await open(page, `code-lists/${list.id}/edit`);
      await expect(page.getByText(/Last sync .* 1 options/)).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 60_000, intervals: [3000] });

    const options = await data.admin('GET', `catalog/attributes/${attribute.id}/options`);

    expect(await options.text()).toContain('RED');
  });
});
