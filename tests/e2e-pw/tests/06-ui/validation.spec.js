const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, choose, chooseAsync, agree, save, modal } = require('../../utils/ui');

/**
 * Refused input and refused deletes. Basic empty-form, duplicate entity type / field code and bad
 * entity type code format live in the feature specs and modals.spec.js.
 */

/* A 64x64 black PNG, large enough for the icon size rule, and a 1x1 one that is not. */
const ICON = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAYAAACqaXHeAAAAqElEQVR4nOXOIQEAAAwEoetf+hcDMYGnas/xgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9QB1h88OKlPjZIAAAAAElFTkSuQmCC', 'base64');
const TINY = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');

const NAME = '[name="translations[en_US][name]"]';
const value = (code) => `[name="values[common][${code}]"]`;

/** A write sent past the UI must come back 422 naming the field. */
async function refused(data, path, payload, field, message) {
  const response = await data.send('POST', path, payload);
  const text = await response.text();

  expect(response.status(), `POST ${path}: ${text.slice(0, 500)}`).toBe(422);
  expect(JSON.parse(text).errors?.[field]?.join(' '), text.slice(0, 500)).toMatch(message);
}

/** Submit and require the server itself to answer 422, then show the message. */
async function expectRefusal(page, submit, message) {
  const answered = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/admin/masterdata/'));

  await submit();
  expect((await answered).status()).toBe(422);
  await expect(page.getByText(message).first()).toBeVisible();
}

/** Click a grid row's delete action, agree, and require a refusal that leaves the row in place. */
async function expectDeleteRefused(page, path, text, message) {
  await open(page, path);
  await search(page, text);
  await row(page, text).locator('[title="Delete"]').click();

  const answered = page.waitForResponse((response) => response.request().method() !== 'GET');

  await agree(page);

  const response = await answered;

  expect([400, 422], `${response.url()}: ${response.status()}`).toContain(response.status());
  await expectToast(page, message);

  await open(page, path);
  await search(page, text);
  await expect(row(page, text)).toBeVisible();
}

async function uploadIcon(page, code, buffer) {
  await open(page, 'icons/create');
  await page.locator('input[name="code"]').fill(code);
  await page.locator('input[name="name"]').fill(`E2E Icon ${code}`);

  const chooser = page.waitForEvent('filechooser');

  await page.getByText('Add Image').click();

  /* The widget holds the file back until the upload scan answers. */
  const scanned = page.waitForResponse((response) => response.url().includes('/admin/media/scan'));

  await (await chooser).setFiles({ name: 'icon.png', mimeType: 'image/png', buffer });
  await scanned;
}

test.describe('Entity type validation', () => {
  test('a code longer than 64 characters is refused', async ({ page, uid }) => {
    await open(page, 'entity-types/create');
    await page.locator('input#code').fill(`e2e_${uid}`.padEnd(65, 'a'));
    await page.locator(NAME).fill(`E2E ${uid}`);

    await expectRefusal(page, () => save(page), /code (field )?format is invalid/i);
    await expect(page).toHaveURL(/entity-types\/create/);
  });

  test('a name longer than 255 characters is refused', async ({ page, uid }) => {
    await open(page, 'entity-types/create');
    await page.locator('input#code').fill(`e2e_${uid}`);
    await page.locator(NAME).fill('n'.repeat(256));

    await expectRefusal(page, () => save(page), /may not be greater than 255 characters/i);
    await expect(page).toHaveURL(/entity-types\/create/);
  });

  test('a code pattern without a sequence placeholder is refused', async ({ page, uid }) => {
    await open(page, 'entity-types/create');
    await page.locator('input#code').fill(`e2e_${uid}`);
    await page.locator(NAME).fill(`E2E ${uid}`);
    await choose(page, 'code_strategy', /pattern/i);
    await page.locator('input[name="code_pattern"]').fill('ABC-');

    await expectRefusal(page, () => save(page), /code pattern (field )?format is invalid/i);
  });

  test('a mass delete skips a type that has records and names it', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await data.record(type.code, `REC-${uid}`);
    await open(page, 'entity-types');
    await search(page, type.code);
    await row(page, type.code).locator('label').first().click();
    await page.getByRole('button', { name: 'Select Action' }).click();
    await page.getByTestId('dropdown-panel').getByText('Delete', { exact: true }).last().click();
    await agree(page);

    await expectToast(page, `Not deleted because they are still in use: ${type.code}.`);
    await open(page, 'entity-types');
    await search(page, type.code);
    await expect(row(page, type.code)).toBeVisible();
  });

  test('a type that another type references through a field cannot be deleted', async ({ page, data, uid }) => {
    const target = await data.entityType(`${uid}t`);
    const owner = await data.entityType(`${uid}o`);

    await data.field(owner.id, 'link', 'reference', { reference_entity_type_id: target.id });

    try {
      await expectDeleteRefused(page, 'entity-types', target.code, /cannot be deleted/i);
    } finally {
      await data.dropType(owner.id);
      await data.dropType(target.id);
    }
  });

  test('a type with incoming match rows cannot be deleted', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const system = await data.sourceSystem(uid);

    await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Incoming ${uid}`);

    await expectDeleteRefused(page, 'entity-types', type.code, /cannot be deleted/i);
  });
});

test.describe('Source system validation', () => {
  async function fillSystem(page, code) {
    await open(page, 'source-systems/create');
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="name"]').fill('E2E refused source');
    await choose(page, 'type');
  }

  test('a duplicate source system code is refused', async ({ page, data, uid }) => {
    const system = await data.sourceSystem(uid);

    await fillSystem(page, system.code);

    await expectRefusal(page, () => save(page), /code has already been taken/i);
    await expect(page).toHaveURL(/source-systems\/create/);
  });

  test('a badly formatted source system code is refused', async ({ page, uid }) => {
    await fillSystem(page, `E2E-${uid}`);

    await expectRefusal(page, () => save(page), /code (field )?format is invalid/i);
    await expect(page).toHaveURL(/source-systems\/create/);
  });

  test('a source system with linked source IDs cannot be deleted', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const system = await data.sourceSystem(uid);
    const record = await data.record(type.code, `REC-${uid}`);

    await data.post(`records/record/${record.uuid}/xrefs`, { source_system_id: system.id, external_id: `EXT-${uid}` });

    await expectDeleteRefused(page, 'source-systems', system.code, 'This source system still has cross-references and cannot be deleted.');
  });

  test('a source system with incoming match rows cannot be deleted', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const system = await data.sourceSystem(uid);

    await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Incoming ${uid}`);

    await expectDeleteRefused(page, 'source-systems', system.code, /cannot be deleted/i);
  });

  test('an external ID already linked to another record is refused', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const system = await data.sourceSystem(uid);
    const first = await data.record(type.code, `A-${uid}`);
    const second = await data.record(type.code, `B-${uid}`);

    await data.post(`records/record/${first.uuid}/xrefs`, { source_system_id: system.id, external_id: `EXT-${uid}` });
    await open(page, `records/record/${second.uuid}`);
    await page.getByRole('button', { name: 'Link Source ID' }).click();
    await chooseAsync(page, 'source_system_id', system.name);
    await modal(page).locator('input[name="external_id"]').fill(`EXT-${uid}`);

    await expectRefusal(page, () => modal(page).getByRole('button', { name: 'Link', exact: true }).click(), /is already linked to another record/i);
  });
});

test.describe('Code list and code validation', () => {
  async function addCode(page, code, label = 'Some label') {
    await page.getByRole('button', { name: 'Add Code' }).click();
    await page.locator('input[name="code"]').fill(code);
    await page.locator('input[name="label[en_US]"]').fill(label);
  }

  const saveCode = (page) => () => page.getByRole('button', { name: 'Save Code' }).click();

  test('a duplicate code list code is refused', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, 'code-lists/create');
    await page.locator('input[name="code"]').fill(list.code);
    await page.locator(NAME).fill('Duplicate list');

    await expectRefusal(page, () => save(page), /code has already been taken/i);
  });

  test('a badly formatted code list code is refused', async ({ page, uid }) => {
    await open(page, 'code-lists/create');
    await page.locator('input[name="code"]').fill(`1 bad ${uid}`);
    await page.locator(NAME).fill('Bad list');

    await expectRefusal(page, () => save(page), /code (field )?format is invalid/i);
  });

  test('a code list used by a field cannot be deleted', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const list = await data.codeList(uid);

    await data.field(type.id, 'colour', 'select', { code_list_id: list.id });

    try {
      await expectDeleteRefused(page, 'code-lists', list.code, 'This code list cannot be deleted because a field uses it.');
    } finally {
      await data.dropType(type.id);
    }
  });

  test('a duplicate code within a version is refused', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);
    await addCode(page, 'RED', 'First red');
    await saveCode(page)();
    await expect(row(page, 'First red')).toBeVisible();

    await addCode(page, 'RED', 'Second red');
    await expectRefusal(page, saveCode(page), /code has already been taken/i);
    await expect(row(page, 'Second red')).toHaveCount(0);
  });

  test('a code with spaces or over 128 characters is refused', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);
    await addCode(page, 'not a code');
    await expectRefusal(page, saveCode(page), /code (field )?format is invalid/i);

    await page.locator('input[name="code"]').fill('A'.repeat(129));
    await expectRefusal(page, saveCode(page), /may not be greater than 128 characters/i);
  });

  test('a code cannot end before it starts or sit under a missing parent', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);

    await open(page, `code-lists/${list.id}/edit`);

    const path = await codesPath(page, list.id);
    const base = { code: 'RED', label: { en_US: 'Red' } };

    await refused(data, path, { ...base, effective_from: '2026-05-10', effective_to: '2026-05-01' }, 'effective_to', /after/i);
    await refused(data, path, { ...base, parent_code: 'MISSING' }, 'parent_code', /invalid/i);
    await refused(data, path, { ...base, parent_code: 'RED' }, 'parent_code', /invalid/i);
  });

  test('a published version refuses new codes', async ({ page, data, uid }) => {
    const list = await data.codeList(uid);
    const edit = `code-lists/${list.id}/edit`;

    await open(page, edit);

    const path = await codesPath(page, list.id);

    await data.post(path, { code: 'RED', label: { en_US: 'Red' } });
    await data.post(path.replace(/codes$/, 'publish'), {});
    await open(page, edit);

    await expect(page.getByRole('button', { name: 'New Draft' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Add Code' })).toHaveCount(0);

    const response = await data.send('POST', path, { code: 'BLUE', label: { en_US: 'Blue' } });

    expect(response.status()).toBe(422);
    expect((await response.json()).message).toBe('Codes can only be changed in a draft version.');
  });

  /** The codes endpoint of the version on screen, read from the grid's own request. */
  async function codesPath(page, listId) {
    const request = page.waitForRequest((candidate) => /versions\/\d+\/codes/.test(candidate.url()));

    await page.reload();

    const path = (await request).url().match(/code-lists\/\d+\/versions\/\d+\/codes/)[0];

    expect(path).toContain(`code-lists/${listId}/`);
    await ready(page);

    return path;
  }

  test('an alias term that already exists in the scope is refused', async ({ page, data, uid }) => {
    const term = `dup ${uid}`;

    await data.post('code-lists/aliases', { scope_type: 'global', term, target: 'GREEN' });
    await open(page, 'code-lists/aliases');
    await page.getByRole('button', { name: 'Create Alias' }).click();
    await choose(page, 'scope_type', /global/i);
    await page.locator('input[name="term"]').fill(term.toUpperCase());
    await page.locator('input[name="target"]').fill('BLUE');

    await expectRefusal(page, () => page.getByRole('button', { name: 'Save Alias' }).click(), 'An alias for this term already exists in the same scope and source system.');

    const aliases = await data.send('GET', `code-lists/aliases?filters[all][]=${encodeURIComponent(term)}`);

    const { records } = await aliases.json();

    expect(records).toHaveLength(1);

    const [alias] = records;

    await data.send('DELETE', `code-lists/aliases/${alias.id}`);
  });
});

test.describe('Entity type configuration validation', () => {
  let type;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);

    await data.field(type.id, 'title');
  });

  test.afterEach(async ({ data }) => {
    await data.dropType(type.id);
  });

  async function openWindow(page, tab, button) {
    await open(page, `entity-types/${type.id}/edit?${tab}=1`);
    await page.getByRole('button', { name: button }).click();
  }

  const submit = (page, name) => () => page.getByRole('button', { name }).click();

  test('a field code with capitals and spaces or over 64 characters is refused', async ({ page }) => {
    await openWindow(page, 'fields', 'Add Field');
    await choose(page, 'type', /^Text$/);
    await page.locator('input[name="label[en_US]"]').fill('Refused');

    for (const code of ['Bad Code', 'a'.repeat(65)]) {
      await page.locator('input[name="code"]').fill(code);
      await expectRefusal(page, submit(page, 'Save Field'), /code (field )?format is invalid/i);
    }
  });

  test('a select field without a code list is refused', async ({ page }) => {
    await openWindow(page, 'fields', 'Add Field');
    await page.locator('input[name="code"]').fill('colour');
    await choose(page, 'type', /^Select$/);
    await page.locator('input[name="label[en_US]"]').fill('Colour');
    await page.getByRole('button', { name: 'Save Field' }).click();

    await expect(modal(page).getByText(/code list (field )?is required/i).first()).toBeVisible();
  });

  test('deleting a field of a type with records archives it instead', async ({ page, data, uid }) => {
    await data.record(type.code, `REC-${uid}`, { title: 'Kept' });
    await open(page, `entity-types/${type.id}/edit?fields=1`);
    await row(page, 'title').getByRole('button', { name: 'Delete' }).click();
    await agree(page);

    await expectToast(page, 'The entity type has records, so the field was archived instead of deleted.');
    await expect(row(page, 'title')).toBeVisible();
  });

  test('a duplicate hierarchy code and the reserved primary code are refused', async ({ page, data }) => {
    await data.post(`entity-types/${type.id}/hierarchies`, { code: 'sales', label: { en_US: 'Sales' } });
    await openWindow(page, 'hierarchies', 'Add Hierarchy');
    await page.locator('input[name="label[en_US]"]').fill('Again');
    await page.locator('input[name="code"]').fill('sales');
    await expectRefusal(page, submit(page, 'Save Hierarchy'), 'Another hierarchy of this entity type already uses this code.');

    await page.locator('input[name="code"]').fill('primary');
    await expectRefusal(page, submit(page, 'Save Hierarchy'), /selected code is invalid/i);
  });

  test('a duplicate relation type code is refused', async ({ page, data, uid }) => {
    const code = `rel_${uid}`;

    await data.post(`entity-types/${type.id}/relation-types`, { code, to_entity_type_id: type.id, cardinality: 'many', label: { en_US: 'Linked' } });
    await openWindow(page, 'relations', 'Add Relation Type');
    await page.locator('input[name="code"]').fill(code);
    await chooseAsync(page, 'to_entity_type_id', type.name);
    await choose(page, 'cardinality');
    await page.locator('input[name="label[en_US]"]').fill('Linked again');

    await expectRefusal(page, submit(page, 'Save Relation Type'), /code has already been taken/i);
  });

  test('a match rule weight outside 0.1 to 100 is refused', async ({ page }) => {
    await openWindow(page, 'matching', 'Add Match Rule');
    await choose(page, 'target', /Label title/);
    await choose(page, 'comparator');
    await page.locator('input[name="weight"]').fill('500');

    await page.getByRole('button', { name: 'Save Match Rule' }).click();

    /* The window itself stops this one; no request is sent. */
    await expect(modal(page).getByText('The Weight field must be 100 or less')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Save Match Rule' })).toBeVisible();
  });

  test('a second survivorship rule for the same target is refused', async ({ page, data }) => {
    await data.post(`entity-types/${type.id}/survivorship-rules`, { target: 'title', strategy: 'most_recent' });
    await openWindow(page, 'survivorship', 'Add Survivorship Rule');
    await choose(page, 'target', /Label title/);
    await choose(page, 'strategy');

    await expectRefusal(page, submit(page, 'Save Survivorship Rule'), 'This entity type already has a survivorship rule for this target.');
  });

  test('the same transform twice on a field is refused', async ({ page }) => {
    const add = async () => {
      await page.getByRole('button', { name: 'Add Transform' }).click();
      await choose(page, 'field_id', /Label title/);
      await choose(page, 'transform', 'Trim surrounding spaces');
    };

    await open(page, `entity-types/${type.id}/edit?validation=1`);
    await add();
    await page.getByRole('button', { name: 'Save Transform' }).click();
    await expect(row(page, 'Trim')).toBeVisible();
    await add();

    await expectRefusal(page, submit(page, 'Save Transform'), 'This field already runs this transform.');
  });
});

test.describe('Record value validation', () => {
  let type;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);
  });

  async function newRecord(page, code) {
    await open(page, `records/${type.code}/create`);
    await page.locator('input[name="code"]').fill(code);
    await choose(page, 'status', 'Active');
  }

  async function expectNotSaved(page, data, code) {
    await expect(page).toHaveURL(/\/create/);

    const response = await data.send('GET', `records/${type.code}?filters[all][]=${encodeURIComponent(code)}`);

    expect(response.ok()).toBeTruthy();
    expect((await response.json()).records).toHaveLength(0);
  }

  test('a duplicate record code is refused', async ({ page, data, uid }) => {
    await data.record(type.code, `REC-${uid}`);
    await newRecord(page, `REC-${uid}`);

    await expectRefusal(page, () => save(page), /code has already been taken/i);
    await expect(page).toHaveURL(/\/create/);
  });

  test('a record code over 255 characters is refused', async ({ page, data, uid }) => {
    await newRecord(page, `${uid}`.padEnd(256, 'x'));

    await expectRefusal(page, () => save(page), /may not be greater than 255 characters/i);
    await expectNotSaved(page, data, uid);
  });

  test('a fraction in a whole number field is refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'amount', 'integer');
    await newRecord(page, `REC-${uid}`);
    await page.locator(value('amount')).fill('1.5');

    await expectRefusal(page, () => save(page), /Label amount.*must be an integer/i);
    await expectNotSaved(page, data, uid);
  });

  test('a malformed email and URL are refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'mail', 'email');
    await data.field(type.id, 'site', 'url');
    await newRecord(page, `REC-${uid}`);
    await page.locator(value('mail')).fill('not-an-email');
    await page.locator(value('site')).fill('not a url');

    await expectRefusal(page, () => save(page), /Label mail.*valid email address/i);
    await expect(page.getByText(/Label site.*(valid URL|format is invalid)/i).first()).toBeVisible();
    await expectNotSaved(page, data, uid);
  });

  test('a measurement that is not a number is refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'weight', 'measurement', { measurement_family: await weightFamily(page) });
    await newRecord(page, `REC-${uid}`);
    await page.locator('input[name="values[common][weight][value]"]').fill('heavy');
    await choose(page, 'values[common][weight][unit]');

    await expectRefusal(page, () => save(page), /must have a numeric value and a unit/i);
    await expectNotSaved(page, data, uid);
  });

  /** The first measurement family the field window offers. */
  async function weightFamily(page) {
    await open(page, `entity-types/${type.id}/edit?fields=1`);
    await page.getByRole('button', { name: 'Add Field' }).click();
    await choose(page, 'type', /^Measurement$/);

    const posted = page.waitForRequest((request) => request.method() === 'POST' && request.url().endsWith('/fields'));

    await page.locator('input[name="code"]').fill('Not valid');
    await page.locator('input[name="label[en_US]"]').fill('Probe');
    await choose(page, 'measurement_family');
    await page.getByRole('button', { name: 'Save Field' }).click();

    const body = (await posted).postData();

    return body.match(/name="measurement_family"\r\n\r\n([^\r]+)/)?.[1]
      ?? new URLSearchParams(body).get('measurement_family')
      ?? JSON.parse(body).measurement_family;
  }

  test('text longer than the field maximum length is refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'short', 'text', { validation: { max_length: 5 } });
    await newRecord(page, `REC-${uid}`);
    await page.locator(value('short')).fill('far too long');

    await expectRefusal(page, () => save(page), /Label short.*may not be greater than 5 characters/i);
    await expectNotSaved(page, data, uid);
  });

  test('a number outside the field bounds is refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'ratio', 'decimal', { validation: { min: 1, max: 10 } });
    await newRecord(page, `REC-${uid}`);
    await page.locator(value('ratio')).fill('11');

    await expectRefusal(page, () => save(page), /Label ratio.*may not be greater than 10/i);
    await expectNotSaved(page, data, uid);
  });

  test('a value already held by another record in a unique field is refused', async ({ page, data, uid }) => {
    await data.field(type.id, 'serial', 'text', { is_unique: true });
    await data.record(type.code, `A-${uid}`, { serial: 'SN-1' });
    await newRecord(page, `B-${uid}`);
    await page.locator(value('serial')).fill('SN-1');

    await expectRefusal(page, () => save(page), /Label serial has already been taken by another record/i);
    await expectNotSaved(page, data, `B-${uid}`);
  });

  test('a blocking validation rule stops the save with its own message', async ({ page, data, uid }) => {
    await data.field(type.id, 'title');

    const fields = await (await data.send('GET', `entity-types/${type.id}/fields`)).json();
    const field = fields.records.find((record) => record.code === 'title');
    const message = `Title is too long ${uid}`;

    await data.post(`entity-types/${type.id}/validation-rules`, {
      field_id: field.id,
      type: 'length',
      severity: 'block',
      params: { max: 3 },
      messages: { en_US: message },
    });
    await newRecord(page, `REC-${uid}`);
    await page.locator(value('title')).fill('Longer than three');

    await expectRefusal(page, () => save(page), message);
    await expectNotSaved(page, data, uid);
  });

  /* The widgets for these cannot produce a wrong value, so the endpoint is sent one directly. */
  test('wrong values for date, date time and yes/no fields are refused', async ({ data, uid }) => {
    await data.field(type.id, 'day', 'date');
    await data.field(type.id, 'moment', 'datetime');
    await data.field(type.id, 'flag', 'boolean');

    const post = (common, code, message) => refused(data, `records/${type.code}`, { code: `REC-${uid}`, values: { common } }, `values.common.${code}`, message);

    await post({ day: '31/12/2026' }, 'day', /Label day/i);
    await post({ day: '2026-02-30' }, 'day', /Label day/i);
    await post({ moment: 'yesterday-ish' }, 'moment', /Label moment/i);
    await post({ flag: 'perhaps' }, 'flag', /true or false/i);
  });

  test('values outside the code list and unknown fields are refused', async ({ data, uid }) => {
    const list = await data.codeList(uid);

    await data.field(type.id, 'colour', 'select', { code_list_id: list.id });
    await data.field(type.id, 'tags', 'multiselect', { code_list_id: list.id });

    const path = `records/${type.code}`;
    const code = `REC-${uid}`;

    await refused(data, path, { code, values: { common: { colour: 'NOPE' } } }, 'values.common.colour', /not in its code list/i);
    await refused(data, path, { code, values: { common: { tags: ['NOPE'] } } }, 'values.common.tags', /not in its code list/i);
    await refused(data, path, { code, values: { common: { tags: 'NOPE' } } }, 'values.common.tags', /not in its code list/i);
    await refused(data, path, { code, values: { common: { ghost: 'x' } } }, 'values.common', /./);
  });
});

test.describe('Icon validation', () => {
  test('an image smaller than the minimum size is refused', async ({ page, uid }) => {
    await uploadIcon(page, `e2e_icon_${uid}`, TINY);

    await expectRefusal(page, () => save(page), /invalid image dimensions/i);
    await expect(page).toHaveURL(/icons\/create/);
  });

  test('a duplicate icon code is refused', async ({ page, data, uid }) => {
    const code = `e2e_icon_${uid}`;

    await uploadIcon(page, code, ICON);
    await save(page);
    await expectToast(page, 'Icon created successfully.');

    await uploadIcon(page, code, ICON);
    await expectRefusal(page, () => save(page), /code has already been taken/i);

    const icons = await (await data.send('GET', `icons?filters[all][]=${code}`)).json();

    await data.send('DELETE', `icons/${icons.records.find((record) => record.code === code).id}`);
  });

  test('an icon shown by an entity type cannot be deleted', async ({ page, data, uid }) => {
    const code = `e2e_icon_${uid}`;

    await uploadIcon(page, code, ICON);
    await save(page);
    await expectToast(page, 'Icon created successfully.');

    const icons = await (await data.send('GET', `icons?filters[all][]=${code}`)).json();
    const icon = icons.records.find((record) => record.code === code);
    const type = await data.entityType(uid, { icon: `library:${icon.id}` });

    try {
      await expectDeleteRefused(page, 'icons', code, 'This icon is shown by one entity type and cannot be deleted.');
    } finally {
      await data.dropType(type.id);
      await data.send('DELETE', `icons/${icon.id}`);
    }
  });
});
