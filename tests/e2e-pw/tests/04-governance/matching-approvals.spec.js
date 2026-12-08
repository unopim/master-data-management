const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, chooseAsync, choose, confirm, modal, save } = require('../../utils/ui');
const { pendingChange, restrictedUser } = require('../../utils/restricted');

test.describe('Matching inbox', () => {
  let type;
  let system;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);
    system = await data.sourceSystem(uid);

    await data.post(`entity-types/${type.id}/match-rules`, { target: 'label', comparator: 'exact', weight: 10 });
  });

  async function review(page, externalId) {
    await open(page, 'matching');
    await search(page, externalId);
    await row(page, externalId).locator('[title="Review"]').click();
    await ready(page);
  }

  test('an incoming row is added from the inbox window', async ({ page, uid }) => {
    await open(page, 'matching');
    await page.getByRole('button', { name: 'Add Incoming Row' }).click();
    await chooseAsync(page, 'source_system_id', system.name);
    await choose(page, 'entity_type_id', type.name);
    await page.locator('input[name="external_id"]').fill(`EXT-${uid}`);
    await page.locator('input[name="label"]').fill(`Incoming ${uid}`);
    await page.getByRole('button', { name: 'Add to Inbox' }).click();

    await expectToast(page, 'Incoming row added to the match inbox.');
  });

  test('a suggested record is accepted', async ({ page, data, uid }) => {
    await data.record(type.code, `REC-${uid}`, {}, { label: `Twin ${uid}` });
    await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Twin ${uid}`);

    await review(page, `EXT-${uid}`);
    await confirm(page, page.getByRole('button', { name: 'Accept', exact: true }));
    await expectToast(page, 'Incoming row linked to the record.');
  });

  test('a row with no match becomes a new record', async ({ page, data, uid }) => {
    await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Brand new ${uid}`);

    await review(page, `EXT-${uid}`);
    await page.getByRole('button', { name: /Create/ }).first().click();
    await modal(page).locator('input[name="code"]').fill(`NEW-${uid}`);
    await modal(page).getByRole('button', { name: 'Create and Link' }).click();

    await expectToast(page, 'Record created from the incoming row and linked.');
  });

  test('a row is rejected', async ({ page, data, uid }) => {
    await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Unwanted ${uid}`);

    await review(page, `EXT-${uid}`);
    await confirm(page, page.getByRole('button', { name: 'Reject', exact: true }));
    await expectToast(page, 'Incoming row rejected.');
  });
});

test.describe('Approvals', () => {
  test('a held change is approved and the record appears', async ({ page, browser, data, uid }) => {
    const change = await pendingChange(browser, data, uid);

    await open(page, `approvals/${change.id}`);
    await expect(page.getByText(`Proposed ${uid}`)).toBeVisible();
    await page.getByRole('button', { name: /^Approve/ }).first().click();
    await modal(page).getByRole('button', { name: 'Approve and Apply' }).click();
    await expectToast(page, 'Change approved and applied.');

    await open(page, `records/${change.type.code}`);
    await expect(row(page, change.recordCode)).toBeVisible();
  });

  test('a held change is rejected with a reason and nothing is created', async ({ page, browser, data, uid }) => {
    const change = await pendingChange(browser, data, uid);

    await open(page, `approvals/${change.id}`);
    await page.getByRole('button', { name: /^Reject/ }).first().click();
    await modal(page).locator('textarea[name="comment"]').fill('Not needed');
    await modal(page).getByRole('button', { name: 'Reject Change' }).click();
    await expectToast(page, 'Change rejected.');

    await open(page, `records/${change.type.code}`);
    await expect(page.getByText(change.recordCode)).toHaveCount(0);
  });
});

test.describe('Approvals with files', () => {
  let maker;

  test.afterEach(async () => {
    await maker?.dispose();
  });

  test('the file of a held change can be opened by the approver', async ({ page, browser, data, uid }) => {
    const type = await data.entityType(uid, { approval_required: true });

    await data.field(type.id, 'sheet', 'file');
    maker = await restrictedUser(browser, data, uid, ['masterdata', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.create']);

    const permissions = await data.admin('POST', `masterdata/entity-types/${type.id}/permissions`, {
      _method: 'PUT',
      permissions: { [maker.roleId]: ['view', 'create'] },
    });

    expect(permissions.ok(), await permissions.text()).toBeTruthy();

    await open(maker.page, `records/${type.code}/create`);
    await maker.page.locator('input[name="code"]').fill(`REC-${uid}`);
    await maker.page.locator('input[type="file"]').first().setInputFiles({
      name: 'sheet.pdf',
      mimeType: 'application/pdf',
      buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n'),
    });
    await save(maker.page);
    await expect(maker.page).not.toHaveURL(/\/create$/);

    const response = await data.admin('GET', 'masterdata/approvals');
    const request = (await response.json()).records.sort((a, b) => b.id - a.id)[0];

    await open(page, `approvals/${request.id}`);

    const link = page.locator(`a[href*="/approvals/${request.id}/file/after/sheet"]`);

    await expect(link).toBeVisible();

    const file = await page.request.get(await link.getAttribute('href'));

    expect(file.status()).toBe(200);
    expect(file.headers()['content-type']).toContain('pdf');
  });
});
