const { test, expect } = require('../../utils/fixtures');
const { ready, expectToast, choose, chooseAsync, modal, save } = require('../../utils/ui');

test.describe('Attribute quick create: master data reference', () => {
  let type;
  let code;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);
    code = `e2e_ref_${uid}`;
  });

  test.afterEach(async ({ data }) => {
    const found = await attributes(data);

    for (const attribute of found) {
      await data.admin('DELETE', `catalog/attributes/edit/${attribute.attribute_id ?? attribute.id}`);
    }
  });

  async function attributes(data) {
    const response = await data.admin('GET', `catalog/attributes?filters[all][]=${code}`);

    return (await response.json()).records.filter((item) => String(item.code).includes(code));
  }

  async function openQuickCreate(page) {
    /* The first load shows the flash left by the data setup, which covers the create button. */
    await page.goto('admin/catalog/attributes');
    await page.reload();
    await ready(page);
    await page.getByRole('button', { name: 'Create Attribute' }).first().click();

    const dialog = modal(page);

    await dialog.locator('input[name="en_US[name]"]').fill(`E2E reference ${code}`);
    await dialog.locator('input[name="code"]').fill(code);

    return dialog;
  }

  const entitySelect = (page) => page.locator('[aria-label="master_data_entity_type-searchbox"]');

  test('the entity type and selection fields appear only for the reference type', async ({ page }) => {
    const dialog = await openQuickCreate(page);

    await expect(entitySelect(page)).toHaveCount(0);

    await choose(page, 'type', 'Master data reference');

    await expect(entitySelect(page)).toHaveCount(1);
    await expect(dialog.getByText('Single record')).toBeVisible();
    await expect(dialog.getByText('Multiple records')).toBeVisible();
    await expect(dialog.locator('input[name="master_data_selection"][value="single"]')).toBeChecked();

    await choose(page, 'type', /^\s*Text\s*$/);

    await expect(entitySelect(page)).toHaveCount(0);
  });

  test('a reference attribute keeps the chosen entity type and selection', async ({ page, data }) => {
    const dialog = await openQuickCreate(page);

    await choose(page, 'type', 'Master data reference');
    await choose(page, 'master_data_entity_type', type.name);
    await dialog.getByText('Multiple records').click();
    await dialog.getByRole('button', { name: 'Save Attribute' }).click();

    await page.waitForURL(/catalog\/attributes\/edit\/\d+/);
    await ready(page);

    await expect(page.locator('dl').filter({ hasText: type.name })).toBeVisible();
    await expect(page.locator('dl').filter({ hasText: type.name }).getByText('Multiple records')).toBeVisible();
    expect(await attributes(data)).toHaveLength(1);
  });

  test('without an entity type the attribute is not created', async ({ page, data }) => {
    const dialog = await openQuickCreate(page);

    await choose(page, 'type', 'Master data reference');
    await dialog.getByRole('button', { name: 'Save Attribute' }).click();

    await expect(dialog.getByText(/Entity type field is required/i)).toBeVisible();
    expect(await attributes(data)).toHaveLength(0);
  });
});

test.describe('Role form: Master Data Access card', () => {
  let roleName;
  let roleId;
  let record;
  let type;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid, { is_hierarchical: true, is_scoped: true });
    record = await data.record(type.code, `ROOT-${uid}`);
    roleName = `E2E card ${uid}`;

    const response = await data.admin('POST', 'settings/roles/create', {
      name: roleName,
      description: 'Playwright role',
      permission_type: 'custom',
      permissions: ['dashboard'],
    });

    expect(response.ok(), await response.text()).toBeTruthy();
    roleId = await data.gridId('settings/roles', 'name', roleName);
  });

  test.afterEach(async ({ data }) => {
    await data.admin('DELETE', `settings/roles/edit/${roleId}`);
  });

  async function openRole(page) {
    await page.goto(`admin/settings/roles/edit/${roleId}`);
    await ready(page);
  }

  const card = (page) => page.locator('div.box-shadow').filter({ hasText: 'Which records of scoped entity types' }).last();

  async function pickAction(page, label) {
    await choose(page, 'masterdata_access[actions]', label);
    await page.locator('[aria-label="masterdata_access[actions]-searchbox"]').blur();
  }

  async function addGrant(page) {
    await chooseAsync(page, 'masterdata_access[record]', record.code);
    await pickAction(page, 'Edit');
    await save(page);
    await expectToast(page, /Role is updated successfully|updated successfully/i);
  }

  test('a grant added on the card is saved with the role and listed', async ({ page, data }) => {
    await openRole(page);
    await expect(card(page).getByText('This role has no master data access grants yet.')).toBeVisible();

    await addGrant(page);
    await openRole(page);

    const line = card(page).getByRole('row').filter({ hasText: record.code });

    await expect(line).toContainText('Edit');
    await expect(line).toContainText('All scoped entity types');

    const response = await data.admin('GET', `masterdata/access?filters[all][]=${record.code}`);

    expect((await response.json()).records).toHaveLength(1);
  });

  test('ticking Remove and saving drops the grant', async ({ page }) => {
    await openRole(page);
    await addGrant(page);
    await openRole(page);

    await card(page).getByRole('row').filter({ hasText: record.code }).locator('label[for^="masterdata_access_remove_"]').first().click();
    await save(page);
    await expectToast(page, /updated successfully/i);

    await openRole(page);
    await expect(card(page).getByText('This role has no master data access grants yet.')).toBeVisible();
  });

  test('a subtree root without any action is refused', async ({ page }) => {
    await openRole(page);
    await chooseAsync(page, 'masterdata_access[record]', record.code);
    await save(page);

    await expect(card(page).getByText(/Actions field is required/i)).toBeVisible();

    await openRole(page);
    await expect(card(page).getByText('This role has no master data access grants yet.')).toBeVisible();
  });
});

test.describe('Product edit page: master data reference', () => {
  let type;
  let record;
  let attribute;
  let familyId;
  let productId;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);
    record = await data.record(type.code, `REF-${uid}`);
    attribute = await data.attribute(`e2e_ref_${uid}`, 'master_data_reference', {
      master_data_entity_type_id: type.id,
      master_data_selection: 'single',
    });

    const code = `e2e_family_${uid}`;
    const family = await data.admin('POST', 'catalog/attribute-families/create', { code });

    expect(family.ok(), await family.text()).toBeTruthy();
    familyId = Number((await family.json()).data.redirect_url.match(/(\d+)$/)[1]);

    const updated = await data.admin('PUT', `catalog/attribute-families/edit/${familyId}`, {
      code,
      attribute_groups: { general: { code: 'general', position: 1, custom_attributes: [{ id: await data.attributeId('sku') }, { id: attribute.id }] } },
    });

    expect([200, 302]).toContain(updated.status());

    const product = await data.admin('POST', 'catalog/products/create', { type: 'simple', attribute_family_id: familyId, sku: `E2E-${uid}` });

    expect(product.ok(), await product.text()).toBeTruthy();
    productId = Number(JSON.stringify(await product.json()).match(/products\\?\/edit\\?\/(\d+)/)[1]);
  });

  test.afterEach(async ({ data }) => {
    await data.admin('DELETE', `catalog/products/edit/${productId}`);
    await data.admin('DELETE', `catalog/attribute-families/edit/${familyId}`);
    await data.dropAttribute(attribute.id);
  });

  const picker = (page) => page.locator('.multiselect')
    .filter({ has: page.locator(`[aria-label="values[common][${attribute.code}]-searchbox"]`) });

  async function openProduct(page) {
    await page.goto(`admin/catalog/products/edit/${productId}`);
    await ready(page);
  }

  test('a record chosen on a product is saved and shown after a reload', async ({ page }) => {
    await openProduct(page);
    await chooseAsync(page, `values[common][${attribute.code}]`, record.code);
    await save(page);
    await expectToast(page, /updated successfully/i);

    await openProduct(page);

    await expect(picker(page).locator('.multiselect__single')).toContainText(record.code);
  });

  test('only records of the linked entity type are offered', async ({ page, data, uid }) => {
    const other = await data.entityType(`${uid}x`);

    await data.record(other.code, `OTHER-${uid}`);
    await openProduct(page);
    await picker(page).click();

    await expect(picker(page).getByRole('option').filter({ hasText: record.code })).toBeVisible();
    await expect(picker(page).getByRole('option').filter({ hasText: `OTHER-${uid}` })).toHaveCount(0);
  });
});
