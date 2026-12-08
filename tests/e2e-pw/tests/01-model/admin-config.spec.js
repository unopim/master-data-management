const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, choose, chooseAsync, confirm, cancel, agree, save } = require('../../utils/ui');
const { restrictedUser } = require('../../utils/restricted');

/* A 64x64 black PNG, large enough for the icon size rule. */
const ICON = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAYAAACqaXHeAAAAqElEQVR4nOXOIQEAAAwEoetf+hcDMYGnas/xgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9QB1h88OKlPjZIAAAAAElFTkSuQmCC', 'base64');

async function pickIcon(page, trigger) {
  /* The upload widget only keeps files picked through its own button. */
  const chooser = page.waitForEvent('filechooser');

  await trigger.click();
  await (await chooser).setFiles({ name: 'icon.png', mimeType: 'image/png', buffer: ICON });
  /* The file is virus-scanned before the widget holds it. */
  await expect(page.getByText('icon.png')).toBeVisible();
}

const selected = (page, name) => page.locator('.multiselect').filter({ has: page.locator(`[aria-label="${name}-searchbox"]`) });

test.describe('Source systems', () => {
  test('edited source system settings are kept after a reload', async ({ page, data, uid }) => {
    const system = await data.sourceSystem(uid);
    const active = page.locator('input[type="checkbox"][name="is_active"]');

    await open(page, `source-systems/${system.id}/edit`);
    await choose(page, 'type', 'CRM');
    await page.locator('input[name="priority"]').fill('77');
    await page.locator('input[name="contact_owner"]').fill(`Owner ${uid}`);

    const wasActive = await active.isChecked();

    await active.setChecked(! wasActive, { force: true });
    await save(page);
    await expectToast(page, 'Source system updated successfully.');

    await page.reload();
    await ready(page);
    await expect(selected(page, 'type').locator('.multiselect__single')).toHaveText('CRM');
    await expect(page.locator('input[name="priority"]')).toHaveValue('77');
    await expect(page.locator('input[name="contact_owner"]')).toHaveValue(`Owner ${uid}`);
    await expect(active).toBeChecked({ checked: ! wasActive });
  });

  test('a source system is created, edited and deleted', async ({ page, uid }) => {
    const code = `e2e_src_${uid}`;

    await open(page, 'source-systems/create');
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="name"]').fill(`E2E Source ${uid}`);
    await choose(page, 'type');
    await save(page);
    await expect(page).toHaveURL(/source-systems\/\d+\/edit/);

    await page.locator('input[name="name"]').fill(`E2E Source ${uid} renamed`);
    await save(page);
    await expectToast(page, 'Source system updated successfully.');

    await open(page, 'source-systems');
    await search(page, code);
    await confirm(page, row(page, code).locator('[title="Delete"]'));
    await expectToast(page, 'Source system deleted successfully.');
  });

  test('an empty source system is refused', async ({ page }) => {
    await open(page, 'source-systems/create');
    await page.locator('input[name="contact_owner"]').fill('Somebody');
    await save(page);

    await expect(page.getByText(/is required/i).first()).toBeVisible();
    await expect(page).toHaveURL(/source-systems\/create/);
  });
});

test.describe('Icons', () => {
  test('an icon is uploaded and deleted', async ({ page, uid }) => {
    const code = `e2e_icon_${uid}`;

    await open(page, 'icons/create');
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="name"]').fill(`E2E Icon ${uid}`);
    await pickIcon(page, page.getByText('Add Image'));
    await save(page);
    await expectToast(page, 'Icon created successfully.');

    await open(page, 'icons');
    await search(page, code);
    await confirm(page, row(page, code).locator('[title="Delete"]'));
    await expectToast(page, 'Icon deleted successfully.');
  });
});

test.describe('Icon editing', () => {
  test('a renamed icon keeps its name and its file', async ({ page, uid }) => {
    const code = `e2e_icon_${uid}`;

    await open(page, 'icons/create');
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="name"]').fill(`E2E Icon ${uid}`);
    await pickIcon(page, page.getByText('Add Image'));
    await save(page);
    await expect(page).toHaveURL(/icons\/\d+\/edit/);

    const id = page.url().match(/icons\/(\d+)/)[1];

    await ready(page);
    await page.locator('input[name="name"]').fill(`E2E Icon ${uid} renamed`);
    await save(page);
    await expectToast(page, 'Icon updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.locator('input[name="name"]')).toHaveValue(`E2E Icon ${uid} renamed`);
    expect((await page.request.get(`admin/masterdata/icons/${id}/file`)).status()).toBe(200);

    await open(page, 'icons');
    await search(page, code);
    await confirm(page, row(page, code).locator('[title="Delete"]'));
    await expectToast(page, 'Icon deleted successfully.');
  });
});

test.describe('Data access grants', () => {
  let user;

  test.afterEach(async () => {
    await user?.dispose();
  });

  test('an edited grant keeps its new actions', async ({ page, browser, data, uid }) => {
    const type = await data.entityType(uid, { is_hierarchical: true, is_scoped: true });
    const record = await data.record(type.code, `ROOT-${uid}`);
    user = await restrictedUser(browser, data, uid, ['masterdata', 'masterdata.records']);

    await data.post('access', { principal_type: 'role', role_id: user.roleId, record: record.uuid, actions: ['view'] });
    await open(page, 'access');
    await search(page, record.code);
    await row(page, record.code).locator('[title="Edit"]').click();
    await ready(page);

    const actions = selected(page, 'actions');

    await expect(selected(page, 'record')).toContainText(record.code);
    await actions.click();
    await actions.getByRole('option').filter({ hasText: 'Approve' }).click();
    await actions.locator('input.multiselect__input').blur();
    await save(page);
    await expectToast(page, 'Data access grant updated.');

    await page.reload();
    await ready(page);
    await expect(actions.locator('.multiselect__tag')).toHaveText([/View/, /Approve/]);

    await open(page, 'access');
    await search(page, record.code);
    await expect(row(page, record.code)).toContainText('Approve');
    await confirm(page, row(page, record.code).locator('[title="Delete"]'));
    await expectToast(page, 'Data access grant deleted.');
  });

  test('a role is granted a record subtree and the grant is removed', async ({ page, browser, data, uid }) => {
    const type = await data.entityType(uid, { is_hierarchical: true, is_scoped: true });
    const record = await data.record(type.code, `ROOT-${uid}`);
    user = await restrictedUser(browser, data, uid, ['masterdata', 'masterdata.records']);

    await open(page, 'access/create');
    await choose(page, 'role_id', `E2E ${uid}`);
    await chooseAsync(page, 'record', record.code);
    await save(page);
    await expectToast(page, 'Data access grant added.');

    await open(page, 'access');
    await search(page, record.code);
    await confirm(page, row(page, record.code).locator('[title="Delete"]'));
    await expectToast(page, 'Data access grant deleted.');
  });
});

test.describe('Model transfer', () => {
  test('a model export is queued', async ({ page }) => {
    await open(page, 'entity-types');
    await page.getByRole('button', { name: 'Export model' }).click();

    await expectToast(page, 'Model export queued.');
  });

  test('an uploaded model bundle is queued for import', async ({ page }) => {
    await open(page, 'entity-types');
    await page.getByRole('button', { name: 'Import model' }).click();
    await page.locator('input[type="file"][name="file"]').setInputFiles({ name: 'empty.json', mimeType: 'application/json', buffer: Buffer.from('{}') });
    await page.getByRole('button', { name: 'Import', exact: true }).click();

    await expectToast(page, 'Model import queued.');
  });
});

test.describe('Mass actions', () => {
  const action = (page, name) => page.getByTestId('dropdown-panel').getByText(name, { exact: true }).last();

  async function select(page, rows) {
    for (const item of rows) {
      await item.locator('label').first().click();
    }

    await page.getByRole('button', { name: 'Select Action' }).click();
  }

  test('selected entity types are deleted together', async ({ page, data, uid }) => {
    const types = [await data.entityType(`${uid}a`), await data.entityType(`${uid}b`)];

    await open(page, 'entity-types');
    await search(page, uid);
    await select(page, types.map((type) => row(page, type.code)));
    await action(page, 'Delete').click();
    await cancel(page);
    await expect(row(page, types[0].code)).toBeVisible();

    await page.getByRole('button', { name: 'Select Action' }).click();
    await action(page, 'Delete').click();
    await agree(page);

    await expectToast(page, /Entity types deleted: 2/);
  });

  test('selected records are retired together', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const records = [await data.record(type.code, `A-${uid}`), await data.record(type.code, `B-${uid}`)];

    await open(page, `records/${type.code}`);
    await select(page, records.map((record) => row(page, record.code)));
    await action(page, 'Retire').click();
    await agree(page);

    await expectToast(page, '2 record(s) retired.');
  });
});
