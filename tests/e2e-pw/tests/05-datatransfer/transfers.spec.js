const fs = require('fs');
const path = require('path');
const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, choose, chooseAsync, modal, save } = require('../../utils/ui');

/* The supplier template: one type, so a run on an install that already has it adds nothing. */
const TEMPLATE_NAME = 'supplier';
const TEMPLATE = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../../../../src/Resources/templates', `${TEMPLATE_NAME}.json`), 'utf8'));

/** The rows of an admin datagrid, optionally narrowed by its search box. */
async function grid(data, gridPath, term = '') {
  const query = term ? `filters[all][]=${encodeURIComponent(term)}&` : '';
  const response = await data.admin('GET', `${gridPath}?${query}pagination[per_page]=100`);

  expect(response.ok(), `GET ${gridPath}: ${response.status()}`).toBeTruthy();

  return (await response.json()).records;
}

/* Grid cells may carry markup. */
const plain = (value) => String(value ?? '').replace(/<[^>]*>/g, '').trim();

const typeByCode = async (data, code) => (await grid(data, 'masterdata/entity-types', code))
  .find((item) => plain(item.code) === code);

const typeId = (item) => Number(item.id ?? item.entity_type_id);

const fieldCodes = async (data, id) => (await grid(data, `masterdata/entity-types/${id}/fields`))
  .map((item) => plain(item.code));

const recordRows = async (data, typeCode, code) => (await grid(data, `masterdata/records/${typeCode}`, code))
  .filter((item) => plain(item.code) === code);

/** The record's stored title, read from its edit page. */
async function expectTitle(page, data, typeCode, code, title) {
  const [found] = await recordRows(data, typeCode, code);

  expect(found, `no record ${code}`).toBeTruthy();

  const uuid = JSON.stringify(found).match(/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/)[0];

  await open(page, `records/record/${uuid}`);
  await expect(page.locator('#record-edit-form input[name="values[common][title]"]')).toHaveValue(title);
}

/** Follow the link of a finished job and read the downloaded file. */
async function download(page, link) {
  await link.evaluate((anchor) => anchor.removeAttribute('target'));

  const [file] = await Promise.all([page.waitForEvent('download'), link.click()]);

  return { name: file.suggestedFilename(), content: fs.readFileSync(await file.path()) };
}

/* ---- domain templates ---- */

async function installTemplate(page, withSamples = false) {
  await open(page, 'entity-types');
  await page.getByRole('button', { name: 'Install Template' }).click();
  await choose(page, 'template', TEMPLATE.names.en_US);

  if (withSamples) {
    await modal(page).locator('label[for="with_samples"]').last().click();
    await expect(modal(page).locator('input[type="checkbox"][name="with_samples"]')).toBeChecked();
  }

  await modal(page).getByRole('button', { name: 'Install', exact: true }).click();
}

/** What an install is expected to add, given what is there now. */
async function missingFromTemplate(data) {
  const missing = { types: 0, fields: 0, records: 0 };

  for (const definition of TEMPLATE.entity_types) {
    const found = await typeByCode(data, definition.code);

    missing.types += found ? 0 : 1;

    const have = found ? await fieldCodes(data, typeId(found)) : [];

    missing.fields += definition.fields.filter(({ code }) => ! have.includes(code)).length;
  }

  for (const sample of TEMPLATE.samples) {
    const type = await typeByCode(data, sample.entity_type);

    missing.records += type && (await recordRows(data, sample.entity_type, sample.code)).length ? 0 : 1;
  }

  return missing;
}

const installedMessage = ({ types, fields, records }) => new RegExp(
  `The ${TEMPLATE_NAME} template is installed: ${types} entity types, ${fields} fields, \\d+ code lists and ${records} sample records were added\\.`,
);

async function expectTemplatePresent(data) {
  for (const definition of TEMPLATE.entity_types) {
    const found = await typeByCode(data, definition.code);

    expect(found, `entity type ${definition.code}`).toBeTruthy();
    expect(await fieldCodes(data, typeId(found))).toEqual(expect.arrayContaining(definition.fields.map(({ code }) => code)));
  }
}

/* ---- model transfer ---- */

/* The routes allow six calls a minute, shared with whatever else uses this admin. */
async function throttled(page, route, action) {
  for (let attempt = 0; ; attempt++) {
    const [response] = await Promise.all([
      page.waitForResponse((reply) => reply.url().endsWith(`/masterdata/model/${route}`) && reply.request().method() === 'POST'),
      action(),
    ]);

    if (response.status() !== 429 || attempt === 2) {
      expect(response.status(), `model ${route}`).toBe(200);

      return;
    }

    await page.waitForTimeout((Number(response.headers()['retry-after']) || 60) * 1000);
  }
}

async function importModel(page, bundle, { publish = false } = {}) {
  await open(page, 'entity-types');
  await page.getByRole('button', { name: 'Import model' }).click();
  await page.locator('input[type="file"][name="file"]').setInputFiles({
    name: 'bundle.json',
    mimeType: 'application/json',
    buffer: Buffer.from(JSON.stringify(bundle)),
  });

  if (publish) {
    await modal(page).locator('label[for="publish"]').last().click();
    await expect(modal(page).locator('input[type="checkbox"][name="publish"]')).toBeChecked();
  }

  await throttled(page, 'import', () => page.getByRole('button', { name: 'Import', exact: true }).click());
  await expectToast(page, 'Model import queued.');
}

const latestTrack = async (data) => Math.max(0, ...(await grid(data, 'data-transfer/job-tracker')).map((item) => Number(item.id)));

/** Export the whole model from the listing and download the file from its job tracker page. */
async function exportModel(page, data, mustContain) {
  const before = await latestTrack(data);

  await open(page, 'entity-types');
  await throttled(page, 'export', () => page.getByRole('button', { name: 'Export model' }).click());
  await expectToast(page, 'Model export queued.');

  let bundle;
  let file;

  await expect(async () => {
    const newer = (await grid(data, 'data-transfer/job-tracker'))
      .map((item) => Number(item.id))
      .filter((id) => id > before)
      .sort((a, b) => a - b);

    for (const id of newer) {
      await page.goto(`admin/data-transfer/job-tracker/track/${id}`);
      await ready(page);

      const link = page.locator('a[href*="/masterdata/model/export-file/"]').first();

      if (! await link.isVisible({ timeout: 2000 }).catch(() => false)) {
        continue;
      }

      const response = await page.request.get(await link.getAttribute('href'));

      if (response.ok() && (await response.json()).entity_types.some(({ code }) => code === mustContain)) {
        file = await download(page, link);
        bundle = JSON.parse(file.content.toString('utf8'));

        return;
      }
    }

    throw new Error('the export is not ready yet');
  }).toPass({ timeout: 120_000, intervals: [3000] });

  return { bundle, name: file.name };
}

/** The part of a bundle that describes one entity type, renamed to another code. */
const only = (bundle, code, newCode = code) => ({
  format_version: bundle.format_version,
  code_lists: [],
  relation_types: [],
  entity_types: bundle.entity_types.filter((type) => type.code === code).map((type) => ({ ...type, code: newCode })),
});

/* ---- core data transfer ---- */

const csv = (rows) => Buffer.from(`${rows.map((cells) => cells.join(',')).join('\n')}\n`);

/** Minimal reader for the quoted CSV the exporter writes. */
function parseCsv(text) {
  const rows = [[]];
  let cell = '';
  let quoted = false;

  for (let i = 0; i < text.length; i++) {
    const char = text[i];

    if (quoted) {
      if (char === '"' && text[i + 1] === '"') {
        cell += '"';
        i++;
      } else if (char === '"') {
        quoted = false;
      } else {
        cell += char;
      }
    } else if (char === '"') {
      quoted = true;
    } else if (char === ',' || char === '\n') {
      rows.at(-1).push(cell.replace(/\r$/, ''));
      cell = '';

      if (char === '\n') {
        rows.push([]);
      }
    } else {
      cell += char;
    }
  }

  if (cell) {
    rows.at(-1).push(cell);
  }

  const [header, ...body] = rows.filter((row) => row.length > 1);

  return body.map((row) => Object.fromEntries(header.map((name, i) => [name.replace(/^﻿/, ''), row[i]])));
}

test.describe('Transfers', () => {
  /* Profiles this run saved; removed afterwards. */
  let profiles;

  test.beforeEach(() => {
    profiles = [];
  });

  test.afterEach(async ({ data }) => {
    for (const { kind, id } of profiles) {
      await data.admin('DELETE', `data-transfer/${kind}/destroy/${id}`);
    }
  });

  async function chooseJobType(page, jobType = 'Master Data Records') {
    await choose(page, 'entity_type', jobType);
  }

  /** Save an import profile through the core page; ends on its "Import Now" page. */
  async function createImport(page, { code, typeCode, file, strategy = 'Stop on Errors', jobType, filters = { entity_type: typeCode } }) {
    await page.goto('admin/data-transfer/imports/create');
    await ready(page);
    await page.locator('input[name="code"]').fill(code);
    await chooseJobType(page, jobType);
    await page.locator('input[type="file"][name="file"]').setInputFiles({ name: `${code}.csv`, mimeType: 'text/csv', buffer: file });

    for (const [name, value] of Object.entries(filters)) {
      await chooseAsync(page, `filters[${name}]`, value);
    }

    await choose(page, 'validation_strategy', strategy);

    /* Core lets "stop on errors" through while the errors stay within this allowance. */
    await page.locator('input[name="allowed_errors"]').fill('0');
    await save(page);
    await page.waitForURL(/imports\/import\/\d+/);

    profiles.push({ kind: 'imports', id: Number(page.url().match(/imports\/import\/(\d+)/)[1]) });
    await ready(page);
  }

  async function runImport(page) {
    await page.getByRole('button', { name: 'Import Now' }).click();
    await page.waitForURL(/job-tracker\/track\/\d+/);

    return Number(page.url().match(/track\/(\d+)/)[1]);
  }

  /** Wait for the queue worker to bring the tracked job to an end state. */
  async function finished(data, trackId) {
    let stats;

    await expect(async () => {
      const response = await data.admin('GET', `data-transfer/jobs/stats/${trackId}`);

      stats = (await response.json()).import;
      expect(['completed', 'failed']).toContain(stats.state);
    }).toPass({ timeout: 150_000, intervals: [2000] });

    return stats;
  }

  async function importCsv(page, data, options) {
    await createImport(page, options);

    return finished(data, await runImport(page));
  }

  async function recordType(data, uid) {
    const type = await data.entityType(uid);

    await data.field(type.id, 'title', 'text', { is_required: true });
    await data.field(type.id, 'quantity', 'integer');

    return type;
  }

  /** Create an export profile of the type through the core page and run it. */
  async function exportRecords(page, data, { code, typeCode, format }) {
    await page.goto('admin/data-transfer/exports/create');
    await ready(page);
    await page.locator('input[name="code"]').fill(code);
    await chooseJobType(page);
    await chooseAsync(page, 'filters[entity_type_code]', typeCode);

    await choose(page, 'filters[file_format]', format);

    await save(page);
    await page.waitForURL(/exports\/export\/\d+/);
    profiles.push({ kind: 'exports', id: Number(page.url().match(/exports\/export\/(\d+)/)[1]) });
    await ready(page);

    await page.getByRole('button', { name: 'Export Now' }).click();
    await page.waitForURL(/job-tracker\/track\/\d+/);

    const stats = await finished(data, Number(page.url().match(/track\/(\d+)/)[1]));

    expect(stats.state).toBe('completed');

    await page.reload();
    await ready(page);

    return download(page, page.getByRole('link', { name: 'Download Exported Files' }));
  }

  test.describe('domain templates', () => {
    /* Both install the same fixed-code type, so they must not overlap. */
    test.describe.configure({ mode: 'serial' });

    test('installing without choosing a template is refused', async ({ page }) => {
      await open(page, 'entity-types');
      await page.getByRole('button', { name: 'Install Template' }).click();
      await modal(page).getByRole('button', { name: 'Install', exact: true }).click();

      await expect(modal(page).getByText(/Template field is required/i)).toBeVisible();
    });

    test('installing a template adds what is missing and leaves the type complete', async ({ page, data }) => {
      const missing = await missingFromTemplate(data);

      await installTemplate(page);
      await expectToast(page, installedMessage({ ...missing, records: 0 }));
      await expectTemplatePresent(data);
    });

    test('installing it again with sample records never duplicates anything', async ({ page, data }) => {
      const missing = await missingFromTemplate(data);

      await installTemplate(page, true);
      await expectToast(page, installedMessage(missing));

      await installTemplate(page, true);
      await expectToast(page, installedMessage({ types: 0, fields: 0, records: 0 }));

      await expectTemplatePresent(data);

      for (const sample of TEMPLATE.samples) {
        expect(await recordRows(data, sample.entity_type, sample.code), sample.code).toHaveLength(1);
      }
    });
  });

  test.describe('model transfer', () => {
    test.describe.configure({ mode: 'serial', timeout: 300_000 });

    test('the exported model downloads and imports again as a copy of the type', async ({ page, data, uid }) => {
      const type = await data.entityType(uid);

      await data.field(type.id, 'title', 'text', { is_required: true });
      await data.field(type.id, 'quantity', 'integer');

      const { bundle, name } = await exportModel(page, data, type.code);

      expect(name).toMatch(/^masterdata-model-\d{14}\.json$/);

      const exported = bundle.entity_types.find(({ code }) => code === type.code);

      expect(exported.fields.map(({ code }) => code)).toEqual(['title', 'quantity']);

      const copy = `${type.code}_copy`;

      /* Cut to this test's type, so the import cannot touch anything else on the install. */
      await importModel(page, only(bundle, type.code, copy), { publish: true });

      await expect(async () => {
        const found = await typeByCode(data, copy);

        expect(found).toBeTruthy();
        expect((await fieldCodes(data, typeId(found))).sort()).toEqual(['quantity', 'title']);
      }).toPass({ timeout: 120_000, intervals: [3000] });

      await data.record(copy, `COPY-${uid}`, { title: 'Written to the imported type' });
    });

    test('importing the exported definition over itself changes no fields', async ({ page, data, uid }) => {
      const type = await data.entityType(uid);

      await data.field(type.id, 'title');

      const { bundle } = await exportModel(page, data, type.code);
      const own = only(bundle, type.code);

      /* One added field proves the job ran; the existing one must not be duplicated. */
      own.entity_types[0].fields.push({ ...own.entity_types[0].fields[0], code: 'added_by_import' });

      await importModel(page, own);

      await expect(async () => {
        expect((await fieldCodes(data, type.id)).sort()).toEqual(['added_by_import', 'title']);
      }).toPass({ timeout: 120_000, intervals: [3000] });
    });

    test('a bundle with an invalid field is refused and creates nothing', async ({ page, data, uid }) => {
      const code = `e2e_${uid}_bad`;
      const before = await latestTrack(data);

      const latestNotification = async () => {
        const response = await data.admin('GET', 'get-notifications');

        return (await response.json()).search_results.data
          .map((item) => item.notification ?? item)
          .filter((item) => item.route === 'admin.masterdata.model_transfer.report')
          .sort((a, b) => b.id - a.id)[0];
      };
      const previous = (await latestNotification())?.id ?? 0;

      await importModel(page, {
        format_version: 1,
        code_lists: [],
        relation_types: [],
        entity_types: [{ code, translations: { en_US: { name: code } }, status: 'active', fields: [{ code: 'title', type: 'no_such_type' }] }],
      });

      await expect(async () => {
        const failed = (await grid(data, 'data-transfer/job-tracker'))
          .filter((item) => Number(item.id) > before && /failed/i.test(plain(item.state)));

        expect(failed.length).toBeGreaterThan(0);
      }).toPass({ timeout: 120_000, intervals: [3000] });

      expect(await typeByCode(data, code)).toBeFalsy();

      let notification;

      await expect(async () => {
        notification = await latestNotification();
        expect(notification?.id ?? 0).toBeGreaterThan(previous);
      }).toPass({ timeout: 60_000, intervals: [3000] });

      const report = await page.request.get(`admin/viewed-notifications/${notification.id}`);

      expect(report.status()).toBe(200);
      expect(await report.text()).toContain('entity_types.0.fields.0.type');
    });
  });

  test.describe('record import', () => {
    test.describe.configure({ timeout: 240_000 });

    const HEADER = ['code', 'title', 'quantity'];

    test('good rows are imported and bad rows are skipped and reported', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      const stats = await importCsv(page, data, {
        code: `e2e_imp_${uid}`,
        typeCode: type.code,
        strategy: 'Skip Errors',
        file: csv([
          HEADER,
          [`OK1-${uid}`, 'First good', '5'],
          [`NOTITLE-${uid}`, '', '6'],
          [`NAN-${uid}`, 'Bad number', 'many'],
          [`OK2-${uid}`, 'Second good', '7'],
        ]),
      });

      expect(stats.state).toBe('completed');

      await page.reload();
      await ready(page);
      await expect(page.getByText('job completed successfully')).toBeVisible();
      /* The row without its required title is refused while writing and counted apart. */
      await expect(page.getByText('Rows refused while importing').locator('xpath=following-sibling::p[1]')).toHaveText('1');

      const report = await download(page, page.getByRole('link', { name: 'Download Full Report' }));

      expect(report.content.length).toBeGreaterThan(0);

      for (const code of [`OK1-${uid}`, `OK2-${uid}`]) {
        expect(await recordRows(data, type.code, code), code).toHaveLength(1);
      }

      for (const code of [`NOTITLE-${uid}`, `NAN-${uid}`]) {
        expect(await recordRows(data, type.code, code), code).toHaveLength(0);
      }
    });

    test('with "stop on errors" one invalid value means nothing is imported', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      await createImport(page, {
        code: `e2e_stop_${uid}`,
        typeCode: type.code,
        strategy: 'Stop on Errors',
        /* Missing required values are only refused row by row while writing, so a type error is used here. */
        file: csv([HEADER, [`OK-${uid}`, 'Good', '1'], [`BAD-${uid}`, 'Bad number', 'many']]),
      });

      const stats = await finished(data, await runImport(page));

      expect(stats.state).toBe('failed');
      expect(await recordRows(data, type.code, `OK-${uid}`)).toHaveLength(0);
      expect(await recordRows(data, type.code, `BAD-${uid}`)).toHaveLength(0);
    });

    test('importing an existing code updates the record instead of adding one', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      await data.record(type.code, `REC-${uid}`, { title: 'Before' });

      const stats = await importCsv(page, data, {
        code: `e2e_upd_${uid}`,
        typeCode: type.code,
        file: csv([HEADER, [`REC-${uid}`, 'After import', '3']]),
      });

      expect(stats.state).toBe('completed');
      expect(await recordRows(data, type.code, `REC-${uid}`)).toHaveLength(1);
      await expectTitle(page, data, type.code, `REC-${uid}`, 'After import');
    });
  });

  test.describe('code list and source ID import', () => {
    test.describe.configure({ timeout: 240_000 });

    test('imported codes appear in the draft version of the chosen code list', async ({ page, data, uid }) => {
      const list = await data.codeList(uid);

      const stats = await importCsv(page, data, {
        code: `e2e_codes_${uid}`,
        jobType: 'Master Data Code Lists',
        filters: { code_list: list.code },
        file: csv([['code', 'parent_code', 'sort', 'label-en_US'], ['RED', '', '1', 'Colour RED'], ['BLUE', '', '2', 'Colour BLUE']]),
      });

      expect(stats.state).toBe('completed');

      await open(page, `code-lists/${list.id}/edit`);
      await expect(page.getByText('Colour RED')).toBeVisible();
      await expect(page.getByText('Colour BLUE')).toBeVisible();
    });

    test('imported source IDs are linked to their records and unknown codes are skipped', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);
      const system = await data.sourceSystem(uid);

      await data.record(type.code, `A-${uid}`, { title: 'Alpha' });

      const stats = await importCsv(page, data, {
        code: `e2e_xref_${uid}`,
        jobType: 'Master Data Crosswalk IDs',
        strategy: 'Skip Errors',
        filters: { entity_type: type.code, source_system: system.code },
        file: csv([['code', 'external_id'], [`A-${uid}`, `EXT-${uid}`], [`MISSING-${uid}`, `LOST-${uid}`]]),
      });

      expect(stats.state).toBe('completed');

      await open(page, 'crosswalk');
      await chooseAsync(page, 'source_system_id', system.name);
      await choose(page, 'entity_type_id', type.name);
      await page.locator('input[name="external_id"]').fill(`EXT-${uid}`);
      await page.getByRole('button', { name: 'Look Up' }).click();
      await expect(page.getByText(`A-${uid}`).first()).toBeVisible();
    });
  });

  test.describe('record export', () => {
    test.describe.configure({ timeout: 240_000 });

    test('a CSV export downloads with every record and its values', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      await data.record(type.code, `A-${uid}`, { title: 'Alpha, with a comma', quantity: 11 });
      await data.record(type.code, `B-${uid}`, { title: 'Beta' });

      const file = await exportRecords(page, data, { code: `e2e_exp_${uid}`, typeCode: type.code, format: 'CSV' });
      const rows = parseCsv(file.content.toString('utf8'));

      expect(file.name).toMatch(/\.csv$/);
      expect(rows.map((row) => row.code).sort()).toEqual([`A-${uid}`, `B-${uid}`]);

      const alpha = rows.find((row) => row.code === `A-${uid}`);

      expect(alpha.value_title).toBe('Alpha, with a comma');
      expect(Number(alpha.value_quantity)).toBe(11);
    });

    test('a JSON Lines export holds one record per line', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      await data.record(type.code, `A-${uid}`, { title: 'Alpha' });

      const file = await exportRecords(page, data, { code: `e2e_jsonl_${uid}`, typeCode: type.code, format: 'JSON Lines' });
      const lines = file.content.toString('utf8').trim().split('\n').map((line) => JSON.parse(line));

      expect(file.name).toMatch(/\.jsonl$/);
      expect(lines).toHaveLength(1);
      expect(JSON.stringify(lines[0])).toContain(`A-${uid}`);
      expect(JSON.stringify(lines[0])).toContain('Alpha');
    });

    /* Product bug: the import-only summary is added for any job whose type code is also a master data importer. */
    test.fixme('a finished export shows no import review counts', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);

      await data.record(type.code, `A-${uid}`, { title: 'Alpha' });
      await exportRecords(page, data, { code: `e2e_cards_${uid}`, typeCode: type.code, format: 'CSV' });

      await expect(page.getByText('job completed successfully')).toBeVisible();
      await expect(page.getByText('Rows refused while importing')).toHaveCount(0);
      await expect(page.getByText('Changes held for approval')).toHaveCount(0);
    });

    test('an exported CSV imports back as it is and restores the exported values', async ({ page, data, uid }) => {
      const type = await recordType(data, uid);
      const record = await data.record(type.code, `A-${uid}`, { title: 'Exported title' });

      const file = await exportRecords(page, data, { code: `e2e_rt_${uid}`, typeCode: type.code, format: 'CSV' });
      const changed = await data.send('PUT', `records/record/${record.uuid}`, { values: { common: { title: 'Changed later' } }, status: 'active', revision: 1 });

      expect(changed.ok(), await changed.text()).toBeTruthy();

      const stats = await importCsv(page, data, { code: `e2e_back_${uid}`, typeCode: type.code, file: file.content });

      expect(stats.state).toBe('completed');
      expect(await recordRows(data, type.code, `A-${uid}`)).toHaveLength(1);
      await expectTitle(page, data, type.code, `A-${uid}`, 'Exported title');
    });
  });
});
