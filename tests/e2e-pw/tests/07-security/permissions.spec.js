const { test, expect } = require('../../utils/fixtures');
const { open, ready, row, search, confirm, modal, expectToast, choose, chooseAsync, save } = require('../../utils/ui');
const { restrictedUser, pendingChange } = require('../../utils/restricted');

/* The permission check runs before the controller, so sub-resources need no real row. */
const NONE = 999999999;

const REFUSED = [401, 403];

const AREAS = [
  {
    name: 'entity types',
    path: 'entity-types',
    key: 'masterdata.entity_types',
    create: 'Create Entity Type',
    make: (data, uid) => data.entityType(uid),
    writes: (id) => ({
      create: [['POST', 'entity-types']],
      edit: [
        ['PUT', `entity-types/${id}`],
        ['PUT', `entity-types/${id}/permissions`],
        ['POST', `entity-types/${id}/publish`],
        ...['fields', 'relation-types', 'match-rules', 'survivorship-rules', 'hierarchies', 'validation-rules', 'field-transforms']
          .flatMap((part) => [
            ['POST', `entity-types/${id}/${part}`],
            ['PUT', `entity-types/${id}/${part}/${NONE}`],
            ['DELETE', `entity-types/${id}/${part}/${NONE}`],
          ]),
      ],
      delete: [['DELETE', `entity-types/${id}`], ['POST', 'entity-types/mass-delete', { indices: [id] }]],
    }),
  },
  {
    name: 'source systems',
    path: 'source-systems',
    key: 'masterdata.source_systems',
    create: 'Create Source System',
    make: (data, uid) => data.sourceSystem(uid),
    writes: (id) => ({
      create: [['POST', 'source-systems']],
      edit: [['PUT', `source-systems/${id}`]],
      delete: [['DELETE', `source-systems/${id}`]],
    }),
  },
  {
    name: 'code lists',
    path: 'code-lists',
    key: 'masterdata.code_lists',
    create: 'Create Code List',
    make: (data, uid) => data.codeList(uid),
    writes: (id) => ({
      create: [['POST', 'code-lists']],
      edit: [
        ['PUT', `code-lists/${id}`],
        ['POST', `code-lists/${id}/versions`],
        ['POST', `code-lists/${id}/versions/${NONE}/publish`],
        ['POST', `code-lists/${id}/versions/${NONE}/codes`],
        ['DELETE', `code-lists/${id}/versions/${NONE}/codes/${NONE}`],
        ['POST', 'code-lists/aliases'],
        ['DELETE', `code-lists/aliases/${NONE}`],
      ],
      delete: [['DELETE', `code-lists/${id}`]],
    }),
  },
];

/* Areas whose rows need an uploaded file or other setup: only the page controls are checked. */
const PAGE_AREAS = [
  { name: 'icons', path: 'icons', key: 'masterdata.icons', create: 'Add Icon' },
  { name: 'data access', path: 'access', key: 'masterdata.access', create: 'Add Grant' },
];

/* A create control is a link on some pages and a button on others. */
const control = (page, name) => page.locator('a, button').filter({ hasText: new RegExp(`^\\s*${name}\\s*$`) });

async function expectRefusedPages(page, paths) {
  for (const path of paths) {
    const response = await page.goto(`admin/masterdata/${path}`);

    expect(REFUSED, `GET ${path} answered ${response.status()}`).toContain(response.status());
  }
}

async function expectRefusedWrites(data, writes) {
  for (const [method, path, body = {}] of writes) {
    const response = await data.send(method, path, body);

    expect(REFUSED, `${method} ${path} answered ${response.status()}`).toContain(response.status());
  }
}

/* A write that got past the permission check may still fail validation. */
async function expectAllowedWrite(data, [method, path]) {
  const response = await data.send(method, path, {});

  expect(REFUSED, `${method} ${path} answered ${response.status()}`).not.toContain(response.status());
  expect(response.status(), `${method} ${path}`).toBeLessThan(500);
}

/* A 64x64 black PNG, large enough for the icon size rule. */
const ICON = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAYAAACqaXHeAAAAqElEQVR4nOXOIQEAAAwEoetf+hcDMYGnas/xgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9oPKDxgMYDGg9QB1h88OKlPjZIAAAAAElFTkSuQmCC', 'base64');

async function makeIcon(data, uid) {
  const code = `e2e_icon_${uid}`;
  const response = await data.page.request.post('admin/masterdata/icons', {
    multipart: { code, name: `E2E Icon ${uid}`, file: { name: 'icon.png', mimeType: 'image/png', buffer: ICON } },
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': await data.xsrfToken() },
  });

  expect(response.ok(), await response.text()).toBeTruthy();

  return { text: code };
}

async function grantAccess(data, roleId, recordUuid, actions) {
  await data.post('access', { principal_type: 'role', role_id: roleId, record: recordUuid, actions });
}

async function grantType(data, typeId, roleId, actions) {
  const response = await data.admin('POST', `masterdata/entity-types/${typeId}/permissions`, {
    _method: 'PUT',
    permissions: { [roleId]: actions },
  });

  expect(response.ok(), await response.text()).toBeTruthy();
}

test.describe('Permissions', () => {
  let users;
  let userWith;

  test.beforeEach(async ({ browser, data, uid }) => {
    users = [];
    userWith = async (...permissions) => {
      const user = await restrictedUser(browser, data, `${uid}${users.length}`, permissions);

      users.push(user);

      return user;
    };
  });

  test.afterEach(async () => {
    for (const user of users) {
      await user.dispose();
    }
  });

  test.describe('without any Master Data permission', () => {
    test('every Master Data page is refused', async () => {
      const { page } = await userWith();

      await expectRefusedPages(page, [
        'records',
        'entity-types',
        'source-systems',
        'code-lists',
        'icons',
        'access',
        'matching',
        'crosswalk',
        'quality',
        'quality-dashboard',
        'approvals',
      ]);
    });

    test('every area refuses writes', async () => {
      const { data } = await userWith();

      await expectRefusedWrites(data, [
        ['POST', 'entity-types'],
        ['POST', 'templates'],
        ['POST', 'model/export'],
        ['POST', 'model/import'],
        ['POST', 'source-systems'],
        ['POST', 'code-lists'],
        ['POST', 'icons'],
        ['POST', 'access'],
        ['POST', 'matching'],
        ['POST', `matching/${NONE}/accept`],
        ['POST', `quality/entity-types/${NONE}/scan`],
        ['POST', `quality/issues/${NONE}/resolve`],
        ['POST', `approvals/${NONE}/approve`],
      ]);
    });

    test('the sidebar has no Master Data entry', async () => {
      const { page } = await userWith();

      await page.goto('admin/dashboard');
      await ready(page);

      await expect(page.locator('a[href*="/admin/masterdata"]')).toHaveCount(0);
    });
  });

  test.describe('sidebar', () => {
    test('only the permitted areas are linked', async () => {
      const { page } = await userWith('masterdata', 'masterdata.source_systems');

      await open(page, 'source-systems');

      await expect(page.locator('a[href$="/admin/masterdata/source-systems"]').first()).toBeAttached();

      for (const path of ['entity-types', 'code-lists', 'icons', 'access', 'matching', 'crosswalk', 'quality', 'approvals']) {
        await expect(page.locator(`a[href$="/admin/masterdata/${path}"]`), path).toHaveCount(0);
      }
    });
  });

  for (const area of AREAS) {
    test.describe(area.name, () => {
      let item;

      test.beforeEach(async ({ data, uid }) => {
        item = await area.make(data, uid);
      });

      const listed = async (page) => {
        await open(page, area.path);
        await search(page, item.code);
        await expect(row(page, item.code)).toBeVisible();

        return row(page, item.code);
      };

      test('view only shows the list without controls and refuses every write', async () => {
        const { page, data } = await userWith('masterdata', area.key);
        const found = await listed(page);

        await expect(control(page, area.create)).toHaveCount(0);
        await expect(found.locator('[title="Edit"]')).toHaveCount(0);
        await expect(found.locator('[title="Delete"]')).toHaveCount(0);

        await expectRefusedPages(page, [`${area.path}/create`, `${area.path}/${item.id}/edit`]);
        await expectRefusedWrites(data, Object.values(area.writes(item.id)).flat());
      });

      test('the create permission adds only the create button', async () => {
        const { page, data } = await userWith('masterdata', area.key, `${area.key}.create`);
        const found = await listed(page);

        await expect(control(page, area.create).first()).toBeVisible();
        await expect(found.locator('[title="Edit"]')).toHaveCount(0);
        await expect(found.locator('[title="Delete"]')).toHaveCount(0);

        const writes = area.writes(item.id);

        await expectAllowedWrite(data, writes.create[0]);
        await expectRefusedWrites(data, [...writes.edit, ...writes.delete]);
      });

      test('the edit permission adds only the edit action', async () => {
        const { page, data } = await userWith('masterdata', area.key, `${area.key}.edit`);
        const found = await listed(page);

        await expect(control(page, area.create)).toHaveCount(0);
        await expect(found.locator('[title="Edit"]')).toBeVisible();
        await expect(found.locator('[title="Delete"]')).toHaveCount(0);

        expect((await page.goto(`admin/masterdata/${area.path}/${item.id}/edit`)).status()).toBe(200);

        const writes = area.writes(item.id);

        await expectRefusedWrites(data, [...writes.create, ...writes.delete]);
      });

      test('the delete permission adds only the delete action', async () => {
        const { page, data } = await userWith('masterdata', area.key, `${area.key}.delete`);
        const found = await listed(page);

        await expect(control(page, area.create)).toHaveCount(0);
        await expect(found.locator('[title="Edit"]')).toHaveCount(0);
        await expect(found.locator('[title="Delete"]')).toBeVisible();

        const writes = area.writes(item.id);

        await expectRefusedWrites(data, [...writes.create, ...writes.edit]);
      });
    });
  }

  for (const area of PAGE_AREAS) {
    test.describe(area.name, () => {
      test('view only has no create button and refuses every write', async () => {
        const { page, data } = await userWith('masterdata', area.key);

        await open(page, area.path);
        await expect(control(page, area.create)).toHaveCount(0);

        await expectRefusedPages(page, [`${area.path}/create`, `${area.path}/${NONE}/edit`]);
        await expectRefusedWrites(data, [['POST', area.path], ['PUT', `${area.path}/${NONE}`], ['DELETE', `${area.path}/${NONE}`]]);
      });

      test('the create permission adds the create button only', async () => {
        const { page, data } = await userWith('masterdata', area.key, `${area.key}.create`);

        await open(page, area.path);
        await expect(control(page, area.create).first()).toBeVisible();

        await expectAllowedWrite(data, ['POST', area.path]);
        await expectRefusedWrites(data, [['PUT', `${area.path}/${NONE}`], ['DELETE', `${area.path}/${NONE}`]]);
      });
    });
  }

  test.describe('entity type tools', () => {
    for (const { grant, button, path, others } of [
      { grant: 'model_export', button: 'Export model', path: 'model/export', others: ['model/import', 'templates'] },
      { grant: 'model_import', button: 'Import model', path: 'model/import', others: ['model/export', 'templates'] },
      { grant: 'templates', button: 'Install Template', path: 'templates', others: ['model/export', 'model/import'] },
    ]) {
      test(`the ${grant} permission offers only "${button}"`, async () => {
        const { page, data } = await userWith('masterdata', 'masterdata.entity_types', `masterdata.entity_types.${grant}`);

        await open(page, 'entity-types');
        await expect(page.getByRole('button', { name: button })).toBeVisible();

        for (const hidden of ['Export model', 'Import model', 'Install Template'].filter((name) => name !== button)) {
          await expect(page.getByRole('button', { name: hidden })).toHaveCount(0);
        }

        await expectRefusedWrites(data, others.map((other) => ['POST', other]));

        /* An export would queue a job, so only the two that fail validation on an empty body are sent. */
        if (path !== 'model/export') {
          await expectAllowedWrite(data, ['POST', path]);
        }
      });
    }
  });

  test.describe('records', () => {
    const RECORDS = ['masterdata', 'masterdata.records', 'masterdata.records.view'];

    let type;
    let record;

    test.beforeEach(async ({ data, uid }) => {
      type = await data.entityType(uid);
      record = await data.record(type.code, `REC-${uid}`);
    });

    let adminData;

    test.beforeEach(async ({ data }) => {
      adminData = data;
    });

    const recordUser = async (keys, actions) => {
      const user = await userWith(...RECORDS, ...keys.map((key) => `masterdata.records.${key}`));

      await grantType(adminData, type.id, user.roleId, actions);

      return user;
    };

    const controls = (page) => ({
      edit: page.locator('#record-edit-form'),
      link: page.getByRole('button', { name: 'Link Source ID' }),
      retire: page.getByRole('button', { name: 'Retire', exact: true }),
      merge: page.getByRole('link', { name: 'Merge Duplicate' }),
      erase: page.getByRole('button', { name: 'Erase Permanently' }),
    });

    const expectOnly = async (page, visible) => {
      for (const [name, locator] of Object.entries(controls(page))) {
        if (visible.includes(name)) {
          await expect(locator.first(), name).toBeAttached();
        } else {
          await expect(locator, name).toHaveCount(0);
        }
      }
    };

    const writes = () => ({
      create: [['POST', `records/${type.code}`]],
      edit: [
        ['PUT', `records/record/${record.uuid}`],
        ['PUT', `records/record/${record.uuid}/parent`],
        ['POST', `records/record/${record.uuid}/xrefs`],
        ['DELETE', `records/record/${record.uuid}/xrefs/${NONE}`],
      ],
      delete: [
        ['POST', `records/record/${record.uuid}/retire`, { revision: 1 }],
        ['POST', `records/record/${record.uuid}/reactivate`, { revision: 1 }],
        ['POST', `records/${type.code}/mass-retire`],
      ],
      erase: [['POST', `records/record/${record.uuid}/erase`]],
      merge: [['POST', `records/record/${record.uuid}/merge`, { merged: record.uuid, survivor_revision: 1, merged_revision: 1 }], ['DELETE', `records/record/${record.uuid}/merges/${NONE}`]],
    });

    const writesExcept = (allowed) => Object.entries(writes())
      .filter(([action]) => action !== allowed)
      .flatMap(([, list]) => list);

    test('view only opens the record read only and refuses every write', async () => {
      const { page, data } = await recordUser([], ['view']);

      await open(page, `records/${type.code}`);
      await expect(row(page, record.code)).toBeVisible();
      await expect(row(page, record.code).locator('[title="View"]')).toBeVisible();
      await expect(row(page, record.code).locator('[title="Retire"]')).toHaveCount(0);
      await expect(page.getByRole('link', { name: 'Create Record' })).toHaveCount(0);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, []);

      await expectRefusedPages(page, [`records/${type.code}/create`, `records/record/${record.uuid}/merge`]);
      await expectRefusedWrites(data, writesExcept(null));
    });

    test('the create permission adds only record creation', async () => {
      const { page, data } = await recordUser(['create'], ['view', 'create']);

      await open(page, `records/${type.code}`);
      await expect(page.getByRole('link', { name: 'Create Record' })).toBeVisible();

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, []);

      await expectRefusedWrites(data, writesExcept('create'));
    });

    test('the edit permission adds only editing and source ids', async () => {
      const { page, data } = await recordUser(['edit'], ['view', 'edit']);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, ['edit', 'link']);

      await expectRefusedWrites(data, writesExcept('edit'));
    });

    test('the delete permission adds only retiring', async () => {
      const { page, data } = await recordUser(['delete'], ['view', 'delete']);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, ['retire']);

      await expectRefusedWrites(data, writesExcept('delete'));
    });

    test('the merge permission adds only merging', async () => {
      const { page, data } = await recordUser(['merge'], ['view', 'merge']);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, ['merge']);

      await expectRefusedWrites(data, writesExcept('merge'));
    });

    test('a retired record can be erased only with the erase permission', async ({ data }) => {
      const retired = await data.send('POST', `records/record/${record.uuid}/retire`, { revision: 1 });

      expect(retired.ok(), await retired.text()).toBeTruthy();

      const remover = await recordUser(['delete'], ['view', 'delete']);

      await open(remover.page, `records/record/${record.uuid}`);
      await expect(remover.page.getByRole('button', { name: 'Reactivate' })).toBeVisible();
      await expectOnly(remover.page, []);
      await expectRefusedWrites(remover.data, writes().erase);

      const eraser = await recordUser(['erase'], ['view', 'delete']);

      await open(eraser.page, `records/record/${record.uuid}`);
      await expectOnly(eraser.page, ['erase']);
    });

    test('a role permission without the entity type grant changes nothing', async () => {
      const { page, data } = await recordUser(['create', 'edit', 'delete', 'merge'], ['view']);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, []);

      await expectRefusedPages(page, [`records/${type.code}/create`]);
      await expectRefusedWrites(data, [...writes().delete.slice(0, 2), ...writes().merge.slice(0, 1)]);
    });

    test('an entity type grant without the role permission changes nothing', async () => {
      const { page, data } = await recordUser([], ['view', 'create', 'edit', 'delete', 'merge']);

      await open(page, `records/record/${record.uuid}`);
      await expectOnly(page, []);

      await expectRefusedWrites(data, writesExcept(null));
    });

    test('a type the role was not granted is hidden and refused', async () => {
      const { page } = await userWith(...RECORDS);

      await open(page, 'records');
      await expect(page.getByText(type.name)).toHaveCount(0);

      await expectRefusedPages(page, [`records/${type.code}`, `records/record/${record.uuid}`]);
    });
  });

  test.describe('row actions on icons and data access grants', () => {
    /* Each make() builds a real row and returns the text that finds it in its grid. */
    const rows = {
      icons: {
        make: async ({ data, uid }) => makeIcon(data, uid),
        remove: (data, id) => data.send('DELETE', `icons/${id}`),
        deleted: 'Icon deleted successfully.',
      },
      'data access': {
        make: async ({ data, uid }) => {
          const type = await data.entityType(uid, { is_hierarchical: true, is_scoped: true });
          const record = await data.record(type.code, `ROOT-${uid}`);
          /* Granted to a role of its own, removed with the user after the test. */
          const holder = await userWith();

          await grantAccess(data, holder.roleId, record.uuid, ['view']);

          return { text: record.code };
        },
        remove: () => null,
        deleted: 'Data access grant deleted.',
      },
    };

    for (const area of PAGE_AREAS) {
      for (const [grant, shown, hidden] of [['edit', 'Edit', 'Delete'], ['delete', 'Delete', 'Edit']]) {
        test(`${area.name}: the ${grant} permission offers only "${shown}" on a row`, async ({ data, uid }) => {
          const item = await rows[area.name].make({ data, uid });
          const { page, data: userData } = await userWith('masterdata', area.key, `${area.key}.${grant}`);

          await open(page, area.path);
          await search(page, item.text);

          const found = row(page, item.text);

          await expect(found.locator(`[title="${shown}"]`)).toBeVisible();
          await expect(found.locator(`[title="${hidden}"]`)).toHaveCount(0);
          await expect(control(page, area.create)).toHaveCount(0);

          if (grant === 'edit') {
            await found.locator('[title="Edit"]').click();
            await expect(page).toHaveURL(new RegExp(`${area.path}/\\d+/edit`));

            const id = Number(page.url().match(/(\d+)\/edit/)[1]);

            await expectRefusedWrites(userData, [['DELETE', `${area.path}/${id}`]]);
            await rows[area.name].remove(data, id);

            return;
          }

          await confirm(page, found.locator('[title="Delete"]'));
          await expectToast(page, rows[area.name].deleted);
          await expect(page.locator('div.row.grid').filter({ hasText: item.text })).toHaveCount(0);
        });
      }
    }
  });

  test.describe('subtree access grants', () => {
    let type;
    let north;
    let child;
    let south;
    let user;

    test.beforeEach(async ({ data, uid }) => {
      type = await data.entityType(uid, { is_hierarchical: true, is_scoped: true });
      await data.field(type.id, 'title');
      north = await data.record(type.code, `NORTH-${uid}`);
      child = await data.record(type.code, `CHILD-${uid}`, {}, { parent: north.uuid });
      south = await data.record(type.code, `SOUTH-${uid}`);

      user = await userWith('masterdata', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.edit');
      await grantType(data, type.id, user.roleId, ['view', 'edit']);
    });

    const listed = (page, record) => page.locator('div.row.grid').filter({ hasText: record.code });

    const update = (record) => ['PUT', `records/record/${record.uuid}`, { values: { common: { title: 'Changed' } }, status: 'active', revision: 1 }];

    /* A record outside the subtree answers as missing or refused, never with its content. */
    async function expectUnreachable(page, record) {
      const response = await page.goto(`admin/masterdata/records/record/${record.uuid}`);

      expect([403, 404], `${record.code} answered ${response.status()}`).toContain(response.status());
    }

    test('a view grant added on the data access screen opens just that subtree, read only', async ({ page, uid }) => {
      await open(user.page, `records/${type.code}`);
      await expect(listed(user.page, north)).toHaveCount(0);
      await expectUnreachable(user.page, north);

      await open(page, 'access/create');
      await choose(page, 'role_id', `E2E ${uid}0`);
      await chooseAsync(page, 'record', north.code);
      await save(page);
      await expectToast(page, 'Data access grant added.');

      await open(user.page, `records/${type.code}`);
      /* The root's code also shows in the parent column of its child. */
      await expect(listed(user.page, north).first()).toBeVisible();
      await expect(listed(user.page, child)).toHaveCount(1);
      await expect(listed(user.page, south)).toHaveCount(0);

      await open(user.page, `records/record/${child.uuid}`);
      await expect(user.page.locator('#record-edit-form')).toHaveCount(0);

      await expectUnreachable(user.page, south);

      const response = await user.data.send(...update(child));

      expect(REFUSED, `update answered ${response.status()}`).toContain(response.status());
    });

    test('an edit grant allows changes inside the subtree and nowhere else', async ({ data }) => {
      await grantAccess(data, user.roleId, north.uuid, ['edit']);

      await open(user.page, `records/record/${child.uuid}`);
      await expect(user.page.locator('#record-edit-form')).toBeAttached();

      const inside = await user.data.send(...update(child));

      expect(inside.ok(), await inside.text()).toBeTruthy();

      await expectUnreachable(user.page, south);

      const outside = await user.data.send(...update(south));

      expect([403, 404], `update answered ${outside.status()}`).toContain(outside.status());
    });
  });

  test.describe('matching, quality and approvals', () => {
    test('viewing the matching queue does not allow adding or deciding rows', async () => {
      const { page, data } = await userWith('masterdata', 'masterdata.matching');

      await open(page, 'matching');
      await expect(page.getByRole('button', { name: 'Add Incoming Row' })).toHaveCount(0);

      await expectRefusedWrites(data, [
        ['POST', 'matching'],
        ['POST', `matching/${NONE}/accept`],
        ['POST', `matching/${NONE}/create-record`],
        ['POST', `matching/${NONE}/reject`],
      ]);
    });

    test('the matching create permission adds only adding rows', async () => {
      const { page, data } = await userWith('masterdata', 'masterdata.matching', 'masterdata.matching.create');

      await open(page, 'matching');
      await expect(page.getByRole('button', { name: 'Add Incoming Row' })).toBeVisible();

      await expectAllowedWrite(data, ['POST', 'matching']);
      await expectRefusedWrites(data, [['POST', `matching/${NONE}/accept`], ['POST', `matching/${NONE}/reject`]]);
    });

    test('viewing data quality does not allow scanning or deciding issues', async () => {
      const { page, data } = await userWith('masterdata', 'masterdata.quality');

      expect((await open(page, 'quality')).status()).toBe(200);

      await expectRefusedPages(page, ['quality-dashboard']);
      await expectRefusedWrites(data, [
        ['POST', `quality/entity-types/${NONE}/scan`],
        ['POST', `quality/issues/${NONE}/resolve`],
        ['POST', `quality/issues/${NONE}/ignore`],
      ]);
    });

    test('a user without approve rights sees a request but cannot decide it', async ({ browser, data, uid }) => {
      const request = await pendingChange(browser, data, `${uid}p`);
      const { page, data: userData, roleId } = await userWith('masterdata', 'masterdata.approvals', 'masterdata.records', 'masterdata.records.view');

      await grantType(data, request.type.id, roleId, ['view']);
      await open(page, `approvals/${request.id}`);

      await expect(control(page, 'Approve')).toHaveCount(0);
      await expect(control(page, 'Reject')).toHaveCount(0);
      await expectRefusedWrites(userData, [['POST', `approvals/${request.id}/approve`], ['POST', `approvals/${request.id}/reject`, { comment: 'No' }]]);
    });

    test('the matching edit permission allows deciding a row but not adding one', async ({ data, uid }) => {
      const type = await data.entityType(uid);
      const system = await data.sourceSystem(uid);

      await data.post(`entity-types/${type.id}/match-rules`, { target: 'label', comparator: 'exact', weight: 10 });
      await data.record(type.code, `REC-${uid}`, {}, { label: `Twin ${uid}` });
      await data.incomingRow(system.id, type.id, `EXT-${uid}`, `Twin ${uid}`);

      const user = await userWith('masterdata', 'masterdata.matching', 'masterdata.matching.edit', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.edit');

      await grantType(data, type.id, user.roleId, ['view', 'edit']);

      await open(user.page, 'matching');
      await expect(user.page.getByRole('button', { name: 'Add Incoming Row' })).toHaveCount(0);
      await search(user.page, `EXT-${uid}`);
      await row(user.page, `EXT-${uid}`).locator('[title="Review"]').click();
      await ready(user.page);
      await confirm(user.page, user.page.getByRole('button', { name: 'Accept', exact: true }));
      await expectToast(user.page, 'Incoming row linked to the record.');

      await expectRefusedWrites(user.data, [['POST', 'matching']]);
    });

    test('the scan permission queues a scan but cannot decide issues', async ({ data, uid }) => {
      const type = await data.entityType(uid);
      const user = await userWith('masterdata', 'masterdata.quality', 'masterdata.quality.scan', 'masterdata.records', 'masterdata.records.view');

      await grantType(data, type.id, user.roleId, ['view']);

      await open(user.page, 'quality?tab=completeness');
      await search(user.page, type.code);
      await confirm(user.page, row(user.page, type.name).locator('[data-masterdata-scan]'));
      await expectToast(user.page, /Quality scan of .* queued/);

      await expectRefusedWrites(user.data, [['POST', `quality/issues/${NONE}/resolve`], ['POST', `quality/issues/${NONE}/ignore`]]);
    });

    test('the resolve permission closes an issue but cannot start a scan', async ({ data, uid }) => {
      test.setTimeout(180_000);

      const type = await data.entityType(uid);

      await data.record(type.code, `REC-${uid}`);
      /* Required after the record exists, so the scan finds it incomplete. */
      await data.field(type.id, 'title', 'text', { is_required: true });
      await data.post(`quality/entity-types/${type.id}/scan`, {});

      await expect(async () => {
        const response = await data.admin('GET', `masterdata/quality?tab=issues&filters[all][]=REC-${uid}`);

        expect((await response.json()).records.length).toBeGreaterThan(0);
      }).toPass({ timeout: 90_000, intervals: [3000] });

      const user = await userWith('masterdata', 'masterdata.quality', 'masterdata.quality.resolve', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.edit');

      await grantType(data, type.id, user.roleId, ['view', 'edit']);

      await open(user.page, 'quality?tab=issues');
      await search(user.page, `REC-${uid}`);
      await confirm(user.page, row(user.page, `REC-${uid}`).locator('[title="Resolve"]'));
      await expectToast(user.page, 'Issue marked as resolved.');

      await expectRefusedWrites(user.data, [['POST', `quality/entity-types/${type.id}/scan`]]);
    });

    test('a second user with approve rights applies a change somebody else requested', async ({ browser, data, uid }) => {
      const request = await pendingChange(browser, data, `${uid}a`);
      const approver = await userWith('masterdata', 'masterdata.approvals', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.approve');

      await grantType(data, request.type.id, approver.roleId, ['view', 'approve']);

      await open(approver.page, `approvals/${request.id}`);
      await approver.page.getByRole('button', { name: /^Approve/ }).first().click();
      await modal(approver.page).getByRole('button', { name: 'Approve and Apply' }).click();
      await expectToast(approver.page, 'Change approved and applied.');

      await open(approver.page, `records/${request.type.code}`);
      await expect(row(approver.page, request.recordCode)).toBeVisible();
    });
  });

  test('a guest is sent to the login page', async ({ browser }) => {
    const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
    const page = await context.newPage();

    await page.goto(new URL('admin/masterdata/entity-types', test.info().project.use.baseURL).href);

    await expect(page).toHaveURL(/admin\/login/);
    await context.close();
  });
});
