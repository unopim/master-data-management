const { expect } = require('@playwright/test');
const { randomBytes } = require('crypto');
const { Data } = require('./data');
const { login } = require('./login');
const { baseURL } = require('./env');

/**
 * A throwaway admin whose custom role holds only the given permissions, signed in on
 * its own browser context. Call dispose() to remove the user and the role again.
 */
async function restrictedUser(browser, data, uid, permissions) {
  const { HIDE_OVERLAYS } = require('./fixtures');
  const name = `E2E ${uid}`;
  const email = `e2e.${uid}@example.com`;
  const password = `E2e!${randomBytes(9).toString('base64url')}`;

  const role = await data.admin('POST', 'settings/roles/create', {
    name,
    description: 'Playwright role',
    permission_type: 'custom',
    permissions: ['dashboard', ...permissions],
  });

  expect(role.ok(), await role.text()).toBeTruthy();

  const roleId = await data.gridId('settings/roles', 'name', name);
  const localeId = await data.gridId('settings/locales', 'code', 'en_US');

  const user = await data.admin('POST', 'settings/users/create', {
    name,
    email,
    password,
    password_confirmation: password,
    role_id: roleId,
    ui_locale_id: localeId,
    timezone: 'UTC',
    status: 1,
  });

  expect(user.ok(), await user.text()).toBeTruthy();

  const userId = Number((await user.json()).redirect_url.match(/(\d+)$/)[1]);
  const context = await browser.newContext({ baseURL, storageState: { cookies: [], origins: [] }, viewport: { width: 1440, height: 900 } });

  await context.addInitScript(HIDE_OVERLAYS);

  const page = await context.newPage();

  await login(page, email, password);

  return {
    page,
    data: new Data(page),
    roleId,
    async dispose() {
      await context.close();
      await data.admin('DELETE', `settings/users/edit/${userId}`);
      await data.admin('DELETE', `settings/roles/edit/${roleId}`);
    },
  };
}

/** A change request waiting for the main admin, raised by a user who may not approve. */
async function pendingChange(browser, data, uid) {
  const type = await data.entityType(uid, { approval_required: true });

  await data.field(type.id, 'title');

  const maker = await restrictedUser(browser, data, uid, ['masterdata', 'masterdata.records', 'masterdata.records.view', 'masterdata.records.create']);
  let body;

  try {
    const permissions = await data.admin('POST', `masterdata/entity-types/${type.id}/permissions`, {
      _method: 'PUT',
      permissions: { [maker.roleId]: ['view', 'create'] },
    });

    expect(permissions.ok(), await permissions.text()).toBeTruthy();

    ({ body } = await maker.data.record(type.code, `REC-${uid}`, { title: `Proposed ${uid}` }));
  } finally {
    await maker.dispose();
  }

  const response = await data.admin('GET', 'masterdata/approvals');
  const request = (await response.json()).records.sort((a, b) => b.id - a.id)[0];

  return { type, id: request.id, body, recordCode: `REC-${uid}` };
}

module.exports = { restrictedUser, pendingChange };
