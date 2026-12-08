const { test, expect } = require('../../utils/fixtures');
const { open, ready, row, modal, closeModal, cancel } = require('../../utils/ui');
const { pendingChange } = require('../../utils/restricted');

/**
 * Every Master Data modal window: it opens, closes without saving, and, where it has
 * required inputs, stays open and names them when saved empty. Successful saves live
 * in the spec of each feature.
 */

const typeTab = (tab) => async ({ data, uid }) => {
  const type = await data.entityType(uid);

  await data.field(type.id, 'title');

  return `entity-types/${type.id}/edit?${tab}=1`;
};

const recordOf = async ({ data, uid }, overrides = {}) => {
  const type = await data.entityType(uid, overrides);

  return { type, record: await data.record(type.code, `REC-${uid}`) };
};

const WINDOWS = [
  { name: 'quick create entity type', path: async () => 'entity-types', button: 'Create Entity Type', submit: 'Save Entity Type', required: true },
  { name: 'install template', path: async () => 'entity-types', button: 'Install Template', submit: 'Install', required: true },
  { name: 'import model', path: async () => 'entity-types', button: 'Import model', submit: 'Import', required: true },
  { name: 'field', path: typeTab('fields'), button: 'Add Field', submit: 'Save Field', required: true },
  { name: 'relation type', path: typeTab('relations'), button: 'Add Relation Type', submit: 'Save Relation Type', required: true },
  { name: 'match rule', path: typeTab('matching'), button: 'Add Match Rule', submit: 'Save Match Rule', required: true },
  { name: 'survivorship rule', path: typeTab('survivorship'), button: 'Add Survivorship Rule', submit: 'Save Survivorship Rule', required: true },
  { name: 'hierarchy', path: typeTab('hierarchies'), button: 'Add Hierarchy', submit: 'Save Hierarchy', required: true },
  { name: 'validation rule', path: typeTab('validation'), button: 'Add Validation Rule', submit: 'Save Validation Rule', required: true },
  { name: 'field transform', path: typeTab('validation'), button: 'Add Transform', submit: 'Save Transform', required: true },
  {
    name: 'code',
    path: async ({ data, uid }) => `code-lists/${(await data.codeList(uid)).id}/edit`,
    button: 'Add Code',
    submit: 'Save Code',
    required: true,
  },
  { name: 'alias', path: async () => 'code-lists/aliases', button: 'Create Alias', submit: 'Save Alias', required: true },
  { name: 'incoming match row', path: async () => 'matching', button: 'Add Incoming Row', submit: 'Add to Inbox', required: true },
  {
    name: 'link source ID',
    path: async (fixtures) => `records/record/${(await recordOf(fixtures)).record.uuid}`,
    button: 'Link Source ID',
    submit: 'Link',
    required: true,
  },
  {
    name: 'change parent',
    path: async (fixtures) => `records/record/${(await recordOf(fixtures, { is_hierarchical: true })).record.uuid}`,
    button: 'Change Parent',
    submit: 'Save',
  },
  {
    name: 'place in alternate hierarchy',
    path: async ({ data, uid }) => {
      const type = await data.entityType(uid);

      await data.post(`entity-types/${type.id}/hierarchies`, { code: `tree_${uid}`, label: { en_US: 'Sales tree' } });

      return `records/record/${(await data.record(type.code, `REC-${uid}`)).uuid}`;
    },
    tab: 'Hierarchies',
    button: 'Place',
    submit: 'Save',
  },
  {
    name: 'create record from match',
    path: async ({ data, uid, page }) => {
      const type = await data.entityType(uid);
      const system = await data.sourceSystem(uid);

      await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Incoming ${uid}`);
      await open(page, 'matching');
      await row(page, `EXT-${uid}`).locator('[title]').last().click();
      await ready(page);

      return null;
    },
    button: /Create .*Record|Create and Link/,
    submit: 'Create and Link',
  },
  {
    name: 'approve change',
    path: async ({ browser, data, uid }) => `approvals/${(await pendingChange(browser, data, uid)).id}`,
    button: /^Approve/,
    submit: 'Approve and Apply',
  },
  {
    name: 'reject change',
    path: async ({ browser, data, uid }) => `approvals/${(await pendingChange(browser, data, uid)).id}`,
    button: /^Reject/,
    submit: 'Reject Change',
    required: true,
  },
];

test.describe('Modal windows', () => {
  for (const window of WINDOWS) {
    test.describe(window.name, () => {
      async function openWindow(fixtures) {
        const { page } = fixtures;
        const path = await window.path(fixtures);

        if (path) {
          await open(page, path);
        }

        if (window.tab) {
          await page.getByText(window.tab, { exact: true }).last().click();
        }

        await page.getByRole('button', { name: window.button, exact: typeof window.button === 'string' }).first().click();

        const submit = modal(page).getByRole('button', { name: window.submit, exact: true });

        await expect(submit).toBeVisible();

        return submit;
      }

      test(`the ${window.name} window closes without saving`, async ({ page, browser, data, uid }) => {
        const submit = await openWindow({ page, browser, data, uid });
        const writes = [];

        page.on('request', (request) => request.method() !== 'GET' && writes.push(request.url()));
        await closeModal(page);

        await expect(submit).toBeHidden();
        expect(writes).toEqual([]);
      });

      if (window.required) {
        test(`the ${window.name} window refuses an empty save`, async ({ page, browser, data, uid }) => {
          const submit = await openWindow({ page, browser, data, uid });

          await submit.click();

          await expect(modal(page).getByText(/(is|field is) required/i).first()).toBeVisible();
          await expect(submit).toBeVisible();
        });
      }
    });
  }
});

/* Every confirm window must leave things untouched when it is cancelled. */
test.describe('Confirm windows', () => {
  async function expectCancelKeeps(page, trigger) {
    const writes = [];

    page.on('request', (request) => request.method() !== 'GET' && writes.push(request.url()));
    await trigger.click();
    await cancel(page);

    await expect(page.getByRole('button', { name: /^(Cancel|Disagree)$/ })).toBeHidden();
    await expect(trigger).toBeVisible();
    expect(writes).toEqual([]);
  }

  test('cancelling publish schema publishes nothing', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, `entity-types/${type.id}/edit`);
    await expectCancelKeeps(page, page.getByRole('button', { name: 'Publish Schema' }));
  });

  test('cancelling an entity type delete keeps it', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, `entity-types`);
    await page.locator('input[name="search"]').first().fill(type.code);
    await page.keyboard.press('Enter');
    await expect(row(page, type.code)).toBeVisible();
    await expectCancelKeeps(page, row(page, type.code).locator('[title="Delete"]'));
  });

  test('cancelling a field delete keeps it', async ({ page, data, uid }) => {
    await open(page, await typeTab('fields')({ data, uid }));
    await expectCancelKeeps(page, row(page, 'title').getByRole('button', { name: 'Delete' }));
  });

  test('cancelling a record retire keeps it active', async ({ page, data, uid }) => {
    const { record } = await recordOf({ data, uid });

    await open(page, `records/record/${record.uuid}`);
    await expectCancelKeeps(page, page.getByRole('button', { name: 'Retire', exact: true }));
  });
});
