const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, agree } = require('../../utils/ui');

/*
 * Datagrid search, filters, sorting, pagination and mass actions. The install is shared,
 * so every grid is narrowed to the test's own data before anything is asserted.
 */

const escape = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/** What the rows on screen hold of the test's own data, in screen order. */
async function listed(page, pattern) {
  const texts = await page.locator('div.row.grid').allInnerTexts();

  return texts.map((text) => text.match(pattern)?.[0]).filter(Boolean);
}

const expectListed = (page, pattern, expected) => expect.poll(() => listed(page, pattern)).toEqual(expected);

/** The grid request that carries the given query parameter. */
const gridResponse = (page, parameter) => page.waitForResponse((response) => decodeURIComponent(response.url()).includes(parameter));

/** Click a column header and return the direction the grid asked for. */
async function sortBy(page, column) {
  const response = gridResponse(page, `sort[column]=${column}`);

  await page.locator(`[data-grid-column="${column}"]`).click();

  const order = new URL((await response).url()).searchParams.get('sort[order]');

  await ready(page);

  return order;
}

/** Sort twice on a column and check both directions against the ascending list. */
async function expectSortable(page, column, pattern, ascending) {
  const descending = [...ascending].reverse();
  const first = await sortBy(page, column);

  await expectListed(page, pattern, first === 'asc' ? ascending : descending);

  const second = await sortBy(page, column);

  expect(second).not.toBe(first);
  await expectListed(page, pattern, second === 'asc' ? ascending : descending);
}

const option = (page, text) => page.locator('[data-testid="dropdown-panel"]:visible').getByText(text, { exact: true }).last();

/** Open the filter drawer on one column, adding the column first when it is not offered yet. */
async function filterOn(page, column, label) {
  await page.locator('[data-grid-filter]').click();
  await expect(page.getByRole('button', { name: 'Apply', exact: true })).toBeVisible();

  const block = page.locator(`[data-datagrid-filter="${column}"]`);

  if (! await block.count()) {
    await page.getByRole('button', { name: 'Add Filter' }).click();
    await page.locator('p.cursor-pointer:not([data-grid-column])').filter({ hasText: new RegExp(`^\\s*${escape(label)}\\s*$`) }).click();
  }

  const toggle = block.locator('[data-filter-toggle]');

  if (await toggle.getAttribute('aria-expanded') !== 'true') {
    await toggle.click();
  }

  return block;
}

async function apply(page, parameter) {
  const response = gridResponse(page, parameter);

  await page.getByRole('button', { name: 'Apply', exact: true }).click();
  await response;
  await ready(page);
}

/** Filter a dropdown or boolean column on one of its options. */
async function pickFilter(page, column, choice) {
  const block = await filterOn(page, column);

  await block.getByText('Select', { exact: true }).first().click();
  await option(page, choice).click();
  await apply(page, `filters[${column}]`);
}

async function textFilter(page, column, value) {
  const block = await filterOn(page, column);
  const input = block.locator('input').first();

  await input.fill(value);
  await input.press('Enter');
  await apply(page, `filters[${column}]`);
}

/** Filter a column that offers comparison operators. */
async function compare(page, column, operator, value, value2, label) {
  const block = await filterOn(page, column, label);

  await block.locator('[data-filter-operator]').click();
  await option(page, operator).click();
  await block.locator('[data-filter-value]').fill(String(value));

  if (value2 !== undefined) {
    await block.locator('[data-filter-value2]').fill(String(value2));
  }

  await apply(page, `filters[${column}]`);
}

async function clearFilters(page) {
  await page.locator('[data-grid-filter]').click();

  const response = page.waitForResponse((answer) => answer.url().includes('pagination'));

  await page.locator('[data-clear-all-filters]').click();
  await response;
  await ready(page);
}

test.describe('Entity type grid', () => {
  let types;

  test.beforeEach(async ({ data, uid }) => {
    types = [
      await data.entityType(`${uid}a`),
      await data.entityType(`${uid}b`, { status: 'draft' }),
      await data.entityType(`${uid}c`),
    ];
  });

  test.afterEach(async ({ data }) => {
    for (const type of types) {
      await data.dropType(type.id);
    }
  });

  test('search narrows the grid and the code column sorts both ways', async ({ page, uid }) => {
    const pattern = new RegExp(`e2e_${uid}[abc]`);

    await open(page, 'entity-types');
    await search(page, uid);
    await expect.poll(async () => (await listed(page, pattern)).sort()).toEqual(types.map((type) => type.code));
    await expectSortable(page, 'code', pattern, types.map((type) => type.code));

    await search(page, `${uid}b`);
    await expectListed(page, pattern, [types[1].code]);
  });

  test('the status filter keeps only that status and can be cleared', async ({ page, uid }) => {
    const pattern = new RegExp(`e2e_${uid}[abc]`);

    await open(page, 'entity-types');
    await search(page, uid);
    await pickFilter(page, 'status', 'Draft');
    await expectListed(page, pattern, [types[1].code]);
    await expect(page.locator('[data-applied-filter-count]')).toBeVisible();

    await clearFilters(page);
    await expect(page.locator('[data-applied-filter-count]')).toHaveCount(0);
  });
});

test.describe('Record grid', () => {
  let type;
  let codes;
  let pattern;

  test.beforeEach(async ({ data, uid }) => {
    type = await data.entityType(uid);
    pattern = new RegExp(`R[123]-${uid}`);
    codes = [`R1-${uid}`, `R2-${uid}`, `R3-${uid}`];

    await data.field(type.id, 'title', 'text', { is_searchable: true });
    await data.field(type.id, 'amount', 'integer', { is_searchable: true });
    await data.record(type.code, codes[0], { title: 'Alpha pump', amount: 9 }, { label: `Cherry ${uid}` });
    await data.record(type.code, codes[1], { title: 'Beta valve', amount: 100 }, { label: `Apple ${uid}` });
    await data.record(type.code, codes[2], { title: 'Gamma pump', amount: 20 }, { label: `Banana ${uid}` });
  });

  test('search matches the code and the label and says when nothing matches', async ({ page, uid }) => {
    await open(page, `records/${type.code}`);

    await search(page, codes[1]);
    await expectListed(page, pattern, [codes[1]]);

    await search(page, `Banana ${uid}`);
    await expectListed(page, pattern, [codes[2]]);

    await search(page, `nothing-${uid}`);
    await expect(page.getByText(/No records match|No Records Available/i)).toBeVisible();
  });

  test('the code and label columns sort both ways', async ({ page }) => {
    await open(page, `records/${type.code}`);

    await expectSortable(page, 'code', pattern, codes);
    await expectSortable(page, 'label', pattern, [codes[1], codes[2], codes[0]]);
  });

  test('a number field column sorts by value, not as text', async ({ page }) => {
    await open(page, `records/${type.code}`);

    await expectSortable(page, 'field_amount', pattern, [codes[0], codes[2], codes[1]]);
  });

  test('a number field filters with comparison operators', async ({ page }) => {
    await open(page, `records/${type.code}`);

    const cases = [
      ['Equals', 20, undefined, [2]],
      ['Greater than', 20, undefined, [1]],
      ['Greater than or equal', 20, undefined, [1, 2]],
      ['Less than', 20, undefined, [0]],
      ['Less than or equal', 20, undefined, [0, 2]],
      ['Between', 10, 50, [2]],
    ];

    for (const [operator, value, value2, expected] of cases) {
      await compare(page, 'field_amount', operator, value, value2, 'Label amount');
      await expect.poll(async () => (await listed(page, pattern)).sort(), `${operator} ${value}`)
        .toEqual(expected.map((index) => codes[index]));
    }
  });

  test('a text field filters with contains and equals', async ({ page }) => {
    await open(page, `records/${type.code}`);

    await compare(page, 'field_title', 'Contains', 'pump', undefined, 'Label title');
    await expect.poll(async () => (await listed(page, pattern)).sort()).toEqual([codes[0], codes[2]]);

    await compare(page, 'field_title', 'Equals', 'Beta valve', undefined, 'Label title');
    await expectListed(page, pattern, [codes[1]]);
  });

  test('the code column filter keeps only the matching record', async ({ page }) => {
    await open(page, `records/${type.code}`);

    await textFilter(page, 'code', codes[2]);

    await expectListed(page, pattern, [codes[2]]);
  });

  test('a record retired from the grid is found by the status filter and reactivated', async ({ page }) => {
    await open(page, `records/${type.code}`);

    await row(page, codes[0]).locator('[title="Retire"]').click();
    await agree(page);
    await expectToast(page, /Record retired/);

    /* The row action lands on the record, so come back to the list. */
    await open(page, `records/${type.code}`);
    await pickFilter(page, 'status', 'Retired');
    await expectListed(page, pattern, [codes[0]]);

    await row(page, codes[0]).locator('[title="Reactivate"]').click();
    await agree(page);
    await expectToast(page, 'Record reactivated.');

    await open(page, `records/${type.code}`);
    await expectListed(page, pattern, []);
  });
});

test.describe('Record grid pages', () => {
  let type;
  let codes;
  let pattern;

  test.beforeEach(async ({ page, data, uid }) => {
    type = await data.entityType(uid);
    pattern = new RegExp(`P\\d\\d-${uid}`);
    codes = Array.from({ length: 12 }, (_, index) => `P${String(index).padStart(2, '0')}-${uid}`);

    for (const code of codes) {
      await data.record(type.code, code);
    }

    await open(page, `records/${type.code}`);

    if (await sortBy(page, 'code') !== 'asc') {
      await sortBy(page, 'code');
    }
  });

  const go = async (page, button, number) => {
    const response = gridResponse(page, `pagination[page]=${number}`);

    await page.getByRole('button', { name: button }).click();
    await response;
    await ready(page);
  };

  test('the pager moves between pages and the page size can be raised', async ({ page }) => {
    await expectListed(page, pattern, codes.slice(0, 10));

    await go(page, 'Next Page', 2);
    await expectListed(page, pattern, codes.slice(10));

    await go(page, 'Previous Page', 1);
    await expectListed(page, pattern, codes.slice(0, 10));

    await go(page, 'Last Page', 2);
    await expectListed(page, pattern, codes.slice(10));

    const response = gridResponse(page, 'pagination[per_page]=20');

    await page.getByTestId('datagrid-per-page-toggle').click();
    await option(page, '20').click();
    await response;
    await ready(page);
    await expectListed(page, pattern, codes);
  });

  test('every matching record across pages is retired in one mass action', async ({ page }) => {
    await page.getByRole('button', { name: 'Selection options' }).click();
    await page.getByText('Select all 12', { exact: true }).click();
    await page.getByRole('button', { name: 'Select Action' }).click();
    await option(page, 'Retire').click();
    await agree(page);

    await expectToast(page, '12 record(s) retired.');
    await pickFilter(page, 'status', 'Active');
    await expectListed(page, pattern, []);
  });
});

test.describe('Source system grid', () => {
  let systems;
  let pattern;

  test.beforeEach(async ({ data, uid }) => {
    pattern = new RegExp(`e2e_src_${uid}[abc]`);
    systems = [
      await data.sourceSystem(`${uid}a`, { type: 'erp', priority: 30, is_active: true }),
      await data.sourceSystem(`${uid}b`, { type: 'crm', priority: 4, is_active: false }),
      await data.sourceSystem(`${uid}c`, { type: 'erp', priority: 200, is_active: true }),
    ];
  });

  test.afterEach(async ({ data }) => {
    for (const system of systems) {
      await data.send('DELETE', `source-systems/${system.id}`);
    }
  });

  test('the priority column sorts by number', async ({ page, uid }) => {
    await open(page, 'source-systems');
    await search(page, uid);

    await expectSortable(page, 'priority', pattern, [systems[1].code, systems[0].code, systems[2].code]);
  });

  test('the type and active filters narrow the grid', async ({ page, uid }) => {
    await open(page, 'source-systems');
    await search(page, uid);

    await pickFilter(page, 'type', 'CRM');
    await expectListed(page, pattern, [systems[1].code]);

    await clearFilters(page);
    await search(page, uid);
    await pickFilter(page, 'is_active', 'True');
    await expect.poll(async () => (await listed(page, pattern)).sort()).toEqual([systems[0].code, systems[2].code]);
  });
});

test.describe('Field grid', () => {
  test('the type filter and search narrow the fields of a type', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const pattern = /f_(colour|weight|notes)/;

    await data.field(type.id, 'f_colour');
    await data.field(type.id, 'f_weight', 'integer');
    await data.field(type.id, 'f_notes');

    await open(page, `entity-types/${type.id}/edit?fields=1`);
    await search(page, 'f_weight');
    await expectListed(page, pattern, ['f_weight']);

    await open(page, `entity-types/${type.id}/edit?fields=1`);
    await search(page, 'f_');
    await pickFilter(page, 'type', 'Text');
    await expect.poll(async () => (await listed(page, pattern)).sort()).toEqual(['f_colour', 'f_notes']);

    await data.dropType(type.id);
  });
});

test.describe('Matching inbox grid', () => {
  test('rows are searched, sorted by external ID and filtered by status', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);
    const system = await data.sourceSystem(uid);
    const pattern = new RegExp(`X[123]-${uid}`);
    const ids = [`X1-${uid}`, `X2-${uid}`, `X3-${uid}`];

    for (const id of [ids[1], ids[2], ids[0]]) {
      await data.incomingRow(system.id, type.id, id, `Incoming ${id}`);
    }

    const rejected = await data.gridId('masterdata/matching', 'external_id', ids[1]);

    await data.post(`matching/${rejected}/reject`, {});

    await open(page, 'matching');
    await search(page, uid);
    await expectSortable(page, 'external_id', pattern, ids);

    await pickFilter(page, 'status', 'Rejected');
    await expectListed(page, pattern, [ids[1]]);
  });
});

test.describe('Data quality grids', () => {
  const score = async (page, uid) => {
    await open(page, 'quality?tab=completeness');
    await search(page, uid);
  };

  /* Type a holds one complete record, b three records of which two are complete, c none. */
  async function qualityTypes(data, uid) {
    const types = [];

    for (const [suffix, titles] of [['a', ['x']], ['b', ['x', 'y', null]], ['c', []]]) {
      const type = await data.entityType(`${uid}${suffix}`);

      await data.field(type.id, 'title');

      for (const [index, title] of titles.entries()) {
        await data.record(type.code, `Q${suffix}${index}-${uid}`, title ? { title } : {});
      }

      types.push(type);
    }

    return types;
  }

  const names = (page, uid) => async () => (await listed(page, new RegExp(`E2E ${uid}[abc]`)))
    .map((name) => name.slice(-1)).sort().join('');

  test('the records column filters with every comparison operator', async ({ page, data, uid }) => {
    await qualityTypes(data, uid);
    await score(page, uid);
    await expect.poll(names(page, uid)).toBe('abc');

    const cases = [
      ['Equals', 1, undefined, 'a'],
      ['Greater than', 1, undefined, 'b'],
      ['Greater than or equal', 1, undefined, 'ab'],
      ['Less than', 1, undefined, 'c'],
      ['Less than or equal', 1, undefined, 'ac'],
      ['Between', 1, 3, 'ab'],
    ];

    for (const [operator, value, value2, expected] of cases) {
      await compare(page, 'records', operator, value, value2);
      await expect.poll(names(page, uid), `records ${operator} ${value}`).toBe(expected);
    }
  });

  test('the complete column and the completeness band filter the types', async ({ page, data, uid }) => {
    await qualityTypes(data, uid);
    await score(page, uid);

    await compare(page, 'complete', 'Greater than', 1);
    await expect.poll(names(page, uid)).toBe('b');

    await clearFilters(page);
    await search(page, uid);
    await pickFilter(page, 'average', 'Partial (50 to 99%)');
    await expect.poll(names(page, uid)).toBe('b');

    await clearFilters(page);
    await search(page, uid);
    await pickFilter(page, 'average', 'Complete (100%)');
    await expect.poll(names(page, uid)).toBe('a');
  });

  test('the records column sorts both ways', async ({ page, data, uid }) => {
    const types = await qualityTypes(data, uid);

    await score(page, uid);

    await expectSortable(page, 'records', new RegExp(`E2E ${uid}[abc]`), [types[2].name, types[0].name, types[1].name]);
  });

  test('scanned issues are filtered by error count, severity and status', async ({ page, data, uid }) => {
    test.setTimeout(180_000);

    const type = await data.entityType(uid);
    const pattern = new RegExp(`I[12]-${uid}`);
    const codes = [`I1-${uid}`, `I2-${uid}`];

    for (const code of codes) {
      await data.record(type.code, code);
    }

    /* Required after the records exist, so both are now missing a value. */
    await data.field(type.id, 'title', 'text', { is_required: true });
    await data.post(`quality/entity-types/${type.id}/scan`, {});

    let issues = [];

    /* The scan runs on the queue worker. */
    await expect.poll(async () => {
      const response = await data.admin('GET', `masterdata/quality?tab=issues&filters[entity_type_code][]=${type.code}`);

      issues = (await response.json()).records;

      return issues.length;
    }, { timeout: 90_000, intervals: [3000] }).toBe(2);

    await score(page, uid);
    await compare(page, 'errors', 'Equals', 2);
    await expect(row(page, type.name)).toBeVisible();
    await compare(page, 'errors', 'Greater than', 2);
    await expect(row(page, type.name)).toHaveCount(0);

    await open(page, 'quality?tab=issues');
    await search(page, uid);
    await expectSortable(page, 'record_code', pattern, codes);

    await row(page, codes[0]).locator('[title="Resolve"]').click();
    await agree(page);
    await expectToast(page, 'Issue marked as resolved.');

    await pickFilter(page, 'status', 'Open');
    await expectListed(page, pattern, [codes[1]]);

    await clearFilters(page);
    await search(page, uid);
    await pickFilter(page, 'status', 'Resolved');
    await expectListed(page, pattern, [codes[0]]);
    await expect(row(page, codes[0]).locator('[title="Resolve"]')).toHaveCount(0);

    await clearFilters(page);
    await search(page, uid);
    await pickFilter(page, 'severity', 'Warning');
    await expectListed(page, pattern, []);
  });
});
