const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, choose, agree, save } = require('../../utils/ui');

test.describe('Records', () => {
  let type;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);

    await data.field(type.id, 'title', 'text', { is_required: true });
    await data.field(type.id, 'amount', 'integer');
  });

  test('an admin creates a record and finds it in the list', async ({ page, uid }) => {
    await open(page, `records/${type.code}`);
    await page.getByRole('link', { name: 'Create Record' }).click();
    await ready(page);
    await page.locator('input[name="code"]').fill(`REC-${uid}`);
    await page.locator('input[name="values[common][title]"]').fill('First title');
    await page.locator('input[name="values[common][amount]"]').fill('12');
    await choose(page, 'status', 'Active');
    await save(page);

    await expect(page).toHaveURL(/records\/record\/[0-9a-f-]{36}/);
    await expect(page.locator('input[name="values[common][title]"]')).toHaveValue('First title');

    await open(page, `records/${type.code}`);
    await search(page, `REC-${uid}`);
    await expect(row(page, `REC-${uid}`)).toBeVisible();
  });

  test('a missing required value keeps the admin on the form', async ({ page, uid }) => {
    await open(page, `records/${type.code}/create`);
    await page.locator('input[name="code"]').fill(`REC-${uid}`);
    await save(page);

    await expect(page.getByText(/Label title field is required/i).first()).toBeVisible();
    await expect(page).toHaveURL(/\/create/);
  });

  test('an edit is saved and shown after reload', async ({ page, data, uid }) => {
    const record = await data.record(type.code, `REC-${uid}`, { title: 'Before' });

    await open(page, `records/record/${record.uuid}`);
    await page.locator('input[name="values[common][title]"]').fill('After');
    await save(page);
    await expectToast(page, 'Record updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.locator('input[name="values[common][title]"]')).toHaveValue('After');
  });

  test('a record is retired, becomes read only and is reactivated', async ({ page, data, uid }) => {
    const record = await data.record(type.code, `REC-${uid}`, { title: 'Lifecycle' });

    await open(page, `records/record/${record.uuid}`);
    await page.getByRole('button', { name: 'Retire', exact: true }).click();
    await agree(page);
    await expect(page.getByText('This record is Retired and can no longer be changed.')).toBeVisible();
    await expect(page.locator('#record-edit-form')).toHaveCount(0);

    await page.getByRole('button', { name: 'Reactivate' }).click();
    await agree(page);
    await expectToast(page, 'Record reactivated.');
    await expect(page.locator('#record-edit-form')).toBeVisible();
  });

  test('a retired record is erased permanently', async ({ page, data, uid }) => {
    const record = await data.record(type.code, `REC-${uid}`, { title: 'Erase me' });

    await open(page, `records/record/${record.uuid}`);
    await page.getByRole('button', { name: 'Retire', exact: true }).click();
    await agree(page);
    await page.getByRole('button', { name: 'Erase Permanently' }).click();
    await agree(page);

    await expectToast(page, 'Record erased permanently.');
    await expect(page.getByText('Erase me')).toHaveCount(0);
  });

  test('an uploaded file is stored and linked on the record', async ({ page, data, uid }) => {
    await data.field(type.id, 'sheet', 'file');
    const record = await data.record(type.code, `REC-${uid}`, { title: 'With file' });

    await open(page, `records/record/${record.uuid}`);
    await page.locator('input[type="file"]').first().setInputFiles({
      name: 'sheet.pdf',
      mimeType: 'application/pdf',
      buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n'),
    });
    await save(page);
    await expectToast(page, 'Record updated successfully.');

    await page.reload();
    await ready(page);
    await expect(page.getByText('sheet.pdf').first()).toBeVisible();

    const file = await page.request.get(`admin/masterdata/records/record/${record.uuid}/file/sheet`);

    expect(file.status()).toBe(200);
  });
});

test.describe('Records overview cards', () => {
  test('search narrows the cards and a card opens the record list', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, 'records');
    await page.getByRole('searchbox', { name: /search/i }).fill(type.name);

    const card = page.locator(`a[href$="/records/${type.code}"]`);

    await expect(card).toBeVisible();
    await card.click();
    await expect(page).toHaveURL(new RegExp(`records/${type.code}$`));

    await data.dropType(type.id);
  });

  test('scrolling loads the next batch of cards', async ({ page, data, uid }) => {
    test.setTimeout(150_000);

    const types = [];

    /* One more than a batch holds. */
    for (let index = 0; index < 25; index++) {
      types.push(await data.entityType(`${uid}${String(index).padStart(2, '0')}`));
    }

    await open(page, 'records');
    await page.getByRole('searchbox', { name: /search/i }).fill(uid);

    const cards = page.locator(`a[href*="/records/e2e_${uid}"]`);

    await expect(cards).toHaveCount(24);
    await cards.last().scrollIntoViewIfNeeded();
    await page.mouse.wheel(0, 2000);
    await expect(cards).toHaveCount(25);

    for (const type of types) {
      await data.dropType(type.id);
    }
  });

  test('a search with no match says so', async ({ page, uid }) => {
    await open(page, 'records');
    await page.getByRole('searchbox', { name: /search/i }).fill(`nothing-${uid}`);

    await expect(page.getByText(/no .*match/i)).toBeVisible();
  });
});
