const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, choose, chooseAsync, confirm, modal } = require('../../utils/ui');

test.describe('Record links', () => {
  let type;
  let parent;
  let child;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid, { is_hierarchical: true });

    await data.field(type.id, 'title');

    parent = await data.record(type.code, `PARENT-${uid}`, { title: 'Parent title' });
    child = await data.record(type.code, `CHILD-${uid}`, { title: 'Child title' });
  });

  test('a parent is set from the record and shown in the tree and graph', async ({ page }) => {
    await open(page, `records/record/${child.uuid}`);
    await page.getByRole('button', { name: 'Change Parent' }).click();
    await chooseAsync(page, 'parent', parent.code);
    await modal(page).getByRole('button', { name: 'Save', exact: true }).click();
    await expectToast(page, 'Parent changed.');

    await open(page, `records/record/${parent.uuid}`);
    await expect(page.getByRole('link', { name: child.code })).toBeVisible();

    await page.getByText('Graph', { exact: true }).click();
    await expect(page.getByText(child.code).last()).toBeVisible();

    await open(page, `records/${type.code}/tree`);
    await expect(page.getByText(parent.code).first()).toBeVisible();
  });

  test('a changed parent replaces the old one', async ({ page, data, uid }) => {
    const other = await data.record(type.code, `OTHER-${uid}`);

    const move = async (target) => {
      await open(page, `records/record/${child.uuid}`);
      await page.getByRole('button', { name: 'Change Parent' }).click();
      await chooseAsync(page, 'parent', target.code);
      await modal(page).getByRole('button', { name: 'Save', exact: true }).click();
      await expectToast(page, 'Parent changed.');
    };

    await move(parent);
    await move(other);

    await open(page, `records/record/${other.uuid}`);
    await expect(page.getByRole('link', { name: child.code })).toBeVisible();

    await open(page, `records/record/${parent.uuid}`);
    await expect(page.getByRole('link', { name: child.code })).toHaveCount(0);
  });

  test('an alternate hierarchy placement is moved to another parent', async ({ page, data, uid }) => {
    const other = await data.record(type.code, `OTHER-${uid}`);

    await data.post(`entity-types/${type.id}/hierarchies`, { code: `tree_${uid}`, label: { en_US: 'Sales tree' } });

    const reopen = async () => {
      await open(page, `records/record/${child.uuid}`);
      await page.getByText('Hierarchies', { exact: true }).click();
    };

    const place = async (button, target) => {
      await reopen();
      await page.getByRole('button', { name: button, exact: true }).last().click();
      await chooseAsync(page, 'parent', target.code);
      await modal(page).getByRole('button', { name: 'Save', exact: true }).click();
      await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeHidden();
    };

    await place('Place', parent);
    await place('Change Parent', other);

    await reopen();
    await expect(page.getByRole('link', { name: other.code })).toBeVisible();
    await expect(page.getByRole('link', { name: parent.code })).toHaveCount(0);
  });

  test('a record is placed in an alternate hierarchy and removed again', async ({ page, data, uid }) => {
    await data.post(`entity-types/${type.id}/hierarchies`, { code: `tree_${uid}`, label: { en_US: 'Sales tree' } });

    await open(page, `records/record/${child.uuid}`);
    await page.getByText('Hierarchies', { exact: true }).click();
    await page.getByRole('button', { name: 'Place', exact: true }).click();
    await chooseAsync(page, 'parent', parent.code);
    await modal(page).getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeHidden();

    const reopen = async () => {
      await open(page, `records/record/${child.uuid}`);
      await page.getByText('Hierarchies', { exact: true }).click();
    };
    const remove = page.getByRole('button', { name: 'Remove', exact: true });

    await reopen();
    await confirm(page, remove);
    await expect(remove).toHaveCount(0);

    await reopen();
    await expect(page.getByRole('button', { name: 'Place', exact: true })).toBeVisible();
  });

  test('a source ID is linked, found in the crosswalk and unlinked', async ({ page, data, uid }) => {
    const system = await data.sourceSystem(uid);

    await open(page, `records/record/${child.uuid}`);
    await page.getByRole('button', { name: 'Link Source ID' }).click();
    await chooseAsync(page, 'source_system_id', system.name);
    await page.locator('input[name="external_id"]').fill(`EXT-${uid}`);
    await modal(page).getByRole('button', { name: 'Link', exact: true }).click();
    await expectToast(page, 'Source ID linked to this record.');
    await expect(page.getByText(`EXT-${uid}`).first()).toBeVisible();

    await open(page, 'crosswalk');
    await chooseAsync(page, 'source_system_id', system.name);
    await choose(page, 'entity_type_id', type.name);
    await page.locator('input[name="external_id"]').fill(`EXT-${uid}`);
    await page.getByRole('button', { name: 'Look Up' }).click();
    await expect(page.getByText(child.code).first()).toBeVisible();

    await open(page, `records/record/${child.uuid}`);
    await confirm(page, page.getByRole('button', { name: 'Unlink' }));
    await expectToast(page, 'Source ID unlinked.');
  });

  test('a duplicate is merged and unmerged', async ({ page }) => {
    await open(page, `records/record/${parent.uuid}`);
    await page.getByRole('link', { name: 'Merge Duplicate' }).click();
    await ready(page);
    await chooseAsync(page, 'with', child.code);
    await page.getByRole('button', { name: 'Compare' }).click();
    await expect(page.getByText('Child title')).toBeVisible();

    /* Nothing on the comparison is dirty until a side is picked, so submit the form itself. */
    await page.locator('#record-merge-form').evaluate((form) => form.requestSubmit());
    await expectToast(page, `Record ${child.code} was merged into this record.`);

    await page.getByText(/^Merged Records/).click();
    await confirm(page, page.getByRole('button', { name: 'Unmerge' }));
    await expectToast(page, `Record ${child.code} was unmerged.`);
  });
});
