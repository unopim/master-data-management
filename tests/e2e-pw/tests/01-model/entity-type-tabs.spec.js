const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, row, choose, chooseAsync, confirm, modal, save } = require('../../utils/ui');
const { restrictedUser } = require('../../utils/restricted');

test.describe('Entity type tabs', () => {
  let type;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);

    await data.field(type.id, 'title');
  });

  test.afterEach(async ({ data }) => {
    await data.dropType(type.id);
  });

  const tab = (page, name) => open(page, `entity-types/${type.id}/edit?${name}=1`);

  async function add(page, button, fill, saveButton) {
    await page.getByRole('button', { name: button }).click();
    await fill();
    await page.getByRole('button', { name: saveButton }).click();
    await expect(page.getByRole('button', { name: saveButton })).toBeHidden();
  }

  async function remove(page, text) {
    await confirm(page, row(page, text).getByRole('button', { name: 'Delete' }));
    await expect(row(page, text)).toHaveCount(0);
  }

  const selected = (page, name) => modal(page).locator('.multiselect')
    .filter({ has: page.locator(`[aria-label="${name}-searchbox"]`) }).locator('.multiselect__single');

  /* Open a row's edit window, change it, save, then reload the tab and reopen the window. */
  async function edit(page, tabName, { item, change, saveButton, toast, saved = item }) {
    await row(page, item).getByRole('button', { name: 'Edit' }).click();
    await change();
    await modal(page).getByRole('button', { name: saveButton }).click();
    await expectToast(page, toast);

    await tab(page, tabName);
    await row(page, saved).getByRole('button', { name: 'Edit' }).click();
  }

  test('an edited field keeps its new label and group after a reload', async ({ page }) => {
    await tab(page, 'fields');
    await edit(page, 'fields', {
      item: 'title',
      change: async () => {
        await page.locator('input[name="label[en_US]"]').fill('Headline');
        await page.locator('input[name="group"]').fill('marketing');
      },
      saveButton: 'Save Field',
      toast: 'Field updated successfully.',
    });

    await expect(page.locator('input[name="label[en_US]"]')).toHaveValue('Headline');
    await expect(page.locator('input[name="group"]')).toHaveValue('marketing');
  });

  test('an edited relation type keeps its new label and cardinality', async ({ page, data, uid }) => {
    const code = `rel_${uid}`;

    await data.post(`entity-types/${type.id}/relation-types`, { code, to_entity_type_id: type.id, cardinality: 'one', label: { en_US: 'Linked to' } });
    await tab(page, 'relations');
    await edit(page, 'relations', {
      item: code,
      change: async () => {
        await expect(selected(page, 'to_entity_type_id')).toHaveText(type.name);
        await choose(page, 'cardinality', 'Many records');
        await page.locator('input[name="label[en_US]"]').fill('Supplied by');
      },
      saveButton: 'Save Relation Type',
      toast: 'Relation type updated successfully.',
    });

    await expect(page.locator('input[name="label[en_US]"]')).toHaveValue('Supplied by');
    await expect(selected(page, 'cardinality')).toHaveText('Many records');
    await expect(selected(page, 'to_entity_type_id')).toHaveText(type.name);
  });

  test('an edited match rule keeps its new comparator and weight', async ({ page, data }) => {
    await data.post(`entity-types/${type.id}/match-rules`, { target: 'label', comparator: 'exact', weight: 10 });
    await tab(page, 'matching');
    await edit(page, 'matching', {
      item: 'Exact',
      saved: 'Fuzzy',
      change: async () => {
        await choose(page, 'comparator', 'Fuzzy');
        await page.locator('input[name="weight"]').fill('7');
      },
      saveButton: 'Save Match Rule',
      toast: 'Match rule updated successfully.',
    });

    await expect(selected(page, 'comparator')).toHaveText('Fuzzy');
    await expect(page.locator('input[name="weight"]')).toHaveValue(/^7(\.0+)?$/);
  });

  test('an edited survivorship rule keeps its new strategy', async ({ page }) => {
    await tab(page, 'survivorship');
    await add(page, 'Add Survivorship Rule', async () => {
      await choose(page, 'target', /Label title/);
      await choose(page, 'strategy', 'Most complete');
    }, 'Save Survivorship Rule');
    await tab(page, 'survivorship');
    await edit(page, 'survivorship', {
      item: 'Label title',
      change: () => choose(page, 'strategy', 'Steward decides'),
      saveButton: 'Save Survivorship Rule',
      toast: 'Survivorship rule updated successfully.',
    });

    await expect(selected(page, 'strategy')).toHaveText('Steward decides');
  });

  test('an edited hierarchy keeps its new label', async ({ page, data, uid }) => {
    const code = `tree_${uid}`;

    await data.post(`entity-types/${type.id}/hierarchies`, { code, label: { en_US: 'Sales tree' } });
    await tab(page, 'hierarchies');
    await edit(page, 'hierarchies', {
      item: code,
      change: () => page.locator('input[name="label[en_US]"]').fill('Finance tree'),
      saveButton: 'Save Hierarchy',
      toast: 'Hierarchy updated.',
    });

    await expect(page.locator('input[name="label[en_US]"]')).toHaveValue('Finance tree');
  });

  test('an edited validation rule keeps its new limit and severity', async ({ page }) => {
    await tab(page, 'validation');
    await add(page, 'Add Validation Rule', async () => {
      await choose(page, 'field_id', /Label title/);
      await choose(page, 'type', 'Length');
      await page.locator('input[name="params[max]"]').fill('10');
    }, 'Save Validation Rule');
    await tab(page, 'validation');
    await edit(page, 'validation', {
      item: 'Length',
      change: async () => {
        await page.locator('input[name="params[max]"]').fill('25');
        await choose(page, 'severity', 'Warn');
      },
      saveButton: 'Save Validation Rule',
      toast: 'Validation rule updated successfully.',
    });

    await expect(page.locator('input[name="params[max]"]')).toHaveValue('25');
    await expect(selected(page, 'severity')).toHaveText('Warn');
  });

  test('an edited field transform keeps its new transform', async ({ page }) => {
    await tab(page, 'validation');
    await add(page, 'Add Transform', async () => {
      await choose(page, 'field_id', /Label title/);
      await choose(page, 'transform', 'Trim surrounding spaces');
    }, 'Save Transform');
    await tab(page, 'validation');
    await edit(page, 'validation', {
      item: 'Trim surrounding spaces',
      saved: 'Upper case',
      change: () => choose(page, 'transform', 'Upper case'),
      saveButton: 'Save Transform',
      toast: 'Transform updated successfully.',
    });

    await expect(selected(page, 'transform')).toHaveText('Upper case');
  });

  test('record permissions ticked for a role are saved', async ({ page, browser, data, uid }) => {
    const user = await restrictedUser(browser, data, uid, ['masterdata', 'masterdata.records']);

    try {
      const box = (action) => page.locator(`input[id="permission_${user.roleId}_${action}"]`);
      const tick = (action) => page.locator(`label[for="permission_${user.roleId}_${action}"]`).first().click();

      await tab(page, 'permissions');
      await expect(box('view')).not.toBeChecked();
      await tick('view');
      await tick('create');
      await save(page);
      await expectToast(page, 'Record permissions updated successfully.');

      await page.reload();
      await ready(page);
      await expect(box('view')).toBeChecked();
      await expect(box('create')).toBeChecked();
      await expect(box('delete')).not.toBeChecked();
    } finally {
      await user.dispose();
    }
  });

  test('a field is added, relabelled and deleted', async ({ page }) => {
    await tab(page, 'fields');
    await add(page, 'Add Field', async () => {
      await page.locator('input[name="code"]').fill('colour');
      await choose(page, 'type', /^Text$/);
      await page.locator('input[name="label[en_US]"]').fill('Colour');
    }, 'Save Field');
    await expect(row(page, 'colour')).toBeVisible();

    await row(page, 'colour').getByRole('button', { name: 'Edit' }).click();
    await expect(page.locator('input[name="code"]')).toHaveAttribute('readonly', /.*/);
    await page.locator('input[name="label[en_US]"]').fill('Colour shade');
    await page.getByRole('button', { name: 'Save Field' }).click();
    await expect(row(page, 'Colour shade')).toBeVisible();

    await remove(page, 'colour');
  });

  test('a duplicate field code is rejected inside the window', async ({ page }) => {
    await tab(page, 'fields');
    await page.getByRole('button', { name: 'Add Field' }).click();
    await page.locator('input[name="code"]').fill('title');
    await choose(page, 'type', /^Text$/);
    await page.locator('input[name="label[en_US]"]').fill('Title again');
    await page.getByRole('button', { name: 'Save Field' }).click();

    await expect(page.getByText(/already been taken/i).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save Field' })).toBeVisible();
  });

  test('a reference field keeps the chosen target type', async ({ page, uid }) => {
    const code = `ref_${uid}`;

    await tab(page, 'fields');
    await add(page, 'Add Field', async () => {
      await page.locator('input[name="code"]').fill(code);
      await choose(page, 'type', /Reference/);
      await chooseAsync(page, 'reference_entity_type_id', type.name);
      await page.locator('input[name="label[en_US]"]').fill('Linked record');
    }, 'Save Field');
    await expect(row(page, code)).toBeVisible();

    await tab(page, 'fields');
    await row(page, code).getByRole('button', { name: 'Edit' }).click();
    await expect(selected(page, 'reference_entity_type_id')).toHaveText(type.name);
  });

  test('a relation type is added and deleted', async ({ page, uid }) => {
    const code = `rel_${uid}`;

    await tab(page, 'relations');
    await add(page, 'Add Relation Type', async () => {
      await page.locator('input[name="code"]').fill(code);
      await chooseAsync(page, 'to_entity_type_id', type.name);
      await choose(page, 'cardinality');
      await page.locator('input[name="label[en_US]"]').fill('Linked to');
    }, 'Save Relation Type');
    await expect(row(page, code)).toBeVisible();

    await remove(page, code);
  });

  test('a match rule is added and deleted', async ({ page }) => {
    await tab(page, 'matching');
    await add(page, 'Add Match Rule', async () => {
      await choose(page, 'target', /Label title/);
      await choose(page, 'comparator');
      await page.locator('input[name="weight"]').fill('5');
    }, 'Save Match Rule');
    await expect(row(page, 'Label title')).toBeVisible();

    await remove(page, 'Label title');
  });

  test('a survivorship rule is added and deleted', async ({ page }) => {
    await tab(page, 'survivorship');
    await add(page, 'Add Survivorship Rule', async () => {
      await choose(page, 'target', /Label title/);
      await choose(page, 'strategy');
    }, 'Save Survivorship Rule');
    await expect(row(page, 'Label title')).toBeVisible();

    await remove(page, 'Label title');
  });

  test('a hierarchy is added and deleted', async ({ page, uid }) => {
    const code = `tree_${uid}`;

    await tab(page, 'hierarchies');
    await add(page, 'Add Hierarchy', async () => {
      await page.locator('input[name="code"]').fill(code);
      await page.locator('input[name="label[en_US]"]').fill('Sales tree');
    }, 'Save Hierarchy');
    await expect(row(page, code)).toBeVisible();

    await remove(page, code);
  });

  test('a validation rule is added and deleted', async ({ page }) => {
    await tab(page, 'validation');
    await add(page, 'Add Validation Rule', async () => {
      await choose(page, 'field_id', /Label title/);
      await choose(page, 'type', 'Length');
      await page.locator('input[name="params[max]"]').fill('10');
    }, 'Save Validation Rule');
    await expect(row(page, 'Length')).toBeVisible();

    await remove(page, 'Length');
  });

  test('a field transform is added and deleted', async ({ page }) => {
    await tab(page, 'validation');
    await add(page, 'Add Transform', async () => {
      await choose(page, 'field_id', /Label title/);
      await choose(page, 'transform', 'Trim surrounding spaces');
    }, 'Save Transform');
    await expect(row(page, 'Trim')).toBeVisible();

    await remove(page, 'Trim');
  });

  test('the permissions tab lists custom roles or says there are none', async ({ page }) => {
    await tab(page, 'permissions');

    await expect(page.getByText('Record Permissions')).toBeVisible();
  });
});
