const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, choose, agree, save } = require('../../utils/ui');

test.describe('Entity types', () => {
  test('an admin creates an entity type from the quick create window', async ({ page, uid }) => {
    await open(page, 'entity-types');
    await page.getByRole('button', { name: 'Create Entity Type' }).click();
    await page.locator('[name="translations[en_US][name]"]').fill(`E2E ${uid}`);
    await page.locator('input#code').fill(`e2e_${uid}`);
    await page.getByRole('button', { name: 'Save Entity Type' }).click();

    await expect(page).toHaveURL(/entity-types\/\d+\/edit/);
    await expect(page.locator('input[name="code_display"]')).toHaveValue(`e2e_${uid}`);
  });

  test('an invalid code is rejected with a message under the field', async ({ page, uid }) => {
    await open(page, 'entity-types/create');
    await page.locator('input#code').fill(`Bad Code ${uid}`);
    await page.locator('[name="translations[en_US][name]"]').fill(`E2E ${uid}`);
    await save(page);

    await expect(page.getByText(/code (field )?format is invalid/i).first()).toBeVisible();
    await expect(page).toHaveURL(/entity-types\/create/);
  });

  test('a duplicate code is rejected', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, 'entity-types/create');
    await page.locator('input#code').fill(type.code);
    await page.locator('[name="translations[en_US][name]"]').fill('Duplicate');
    await save(page);

    await expect(page.getByText(/code has already been taken/i).first()).toBeVisible();
    await data.dropType(type.id);
  });

  test('the code pattern field shows only for the pattern strategy', async ({ page }) => {
    await open(page, 'entity-types/create');

    const pattern = page.locator('input[name="code_pattern"]');

    await expect(pattern).toBeVisible();
    await choose(page, 'code_strategy', 'Source ID');
    await expect(pattern).toBeHidden();
  });

  test('an admin renames a type and publishes its schema', async ({ page, data, uid }) => {
    const type = await data.entityType(uid, { status: 'draft' });

    await data.field(type.id, 'title');
    await open(page, `entity-types/${type.id}/edit`);
    await page.locator('[name="translations[en_US][name]"]').fill(`${type.name} renamed`);
    await save(page);
    await expectToast(page, 'Entity type updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.locator('[name="translations[en_US][name]"]')).toHaveValue(`${type.name} renamed`);

    const next = Number((await page.getByText(/Schema v\d+/).first().innerText()).match(/\d+/)[0]) + 1;

    await page.getByRole('button', { name: 'Publish Schema' }).click();
    await agree(page);
    await expectToast(page, `Schema version ${next} published.`);
    await expect(page.getByText(`Schema v${next}`).first()).toBeVisible();

    await data.dropType(type.id);
  });

  test('edited type settings are kept after a reload', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, `entity-types/${type.id}/edit`);
    await page.locator('input[name="sort_order"]').fill('9876');
    await page.locator('[name="translations[en_US][description]"]').fill(`Described ${uid}`);
    await choose(page, 'mastering_style', 'Consolidation');
    await save(page);
    await expectToast(page, 'Entity type updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.locator('input[name="sort_order"]')).toHaveValue('9876');
    await expect(page.locator('[name="translations[en_US][description]"]')).toHaveValue(`Described ${uid}`);
    await expect(page.locator('.multiselect').filter({ has: page.locator('[aria-label="mastering_style-searchbox"]') })
      .locator('.multiselect__single')).toHaveText('Consolidation');

    await data.dropType(type.id);
  });

  test('an admin deletes a type that has no records', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, 'entity-types');
    await search(page, type.code);
    await row(page, type.code).locator('[title="Delete"]').click();
    await agree(page);

    await expectToast(page, 'Entity type deleted successfully.');
    await expect(page.getByText(type.code)).toHaveCount(0);
  });

  test('a type that has records offers no delete action', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await data.record(type.code, `REC-${uid}`);
    await open(page, 'entity-types');
    await search(page, type.code);

    await expect(row(page, type.code).locator('[title="Edit"]')).toBeVisible();
    await expect(row(page, type.code).locator('[title="Delete"]')).toHaveCount(0);
  });
});
