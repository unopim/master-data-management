const { expect } = require('@playwright/test');

/**
 * Build test data through the admin's own AJAX endpoints, so a spec only drives the UI it is testing.
 * Everything is prefixed `e2e_`, and test types sort last so they stay out of the way on a shared install.
 */
class Data {
  constructor(page) {
    this.page = page;
  }

  async send(method, path, data) {
    return this.admin(method, `masterdata/${path}`, data);
  }

  async admin(method, path, data) {
    let token = await this.xsrfToken();

    if (! token) {
      await this.page.request.get('admin/dashboard');
      token = await this.xsrfToken();
    }

    return this.page.request.fetch(`admin/${path}`, {
      method,
      data,
      maxRedirects: 0,
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
    });
  }

  async xsrfToken() {
    const cookie = (await this.page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');

    return cookie ? decodeURIComponent(cookie.value) : null;
  }

  async post(path, data) {
    const response = await this.send('POST', path, data);

    expect(response.ok(), `POST ${path}: ${response.status()} ${await response.text()}`).toBeTruthy();

    return response.json();
  }

  async entityType(uid, overrides = {}) {
    const code = `e2e_${uid}`;
    const name = `E2E ${uid}`;
    const body = await this.post('entity-types', {
      code,
      translations: { en_US: { name } },
      status: 'active',
      code_strategy: 'source_id',
      mastering_style: 'centralized',
      sort_order: 9999,
      ...overrides,
    });

    return { id: Number(body.redirect_url.match(/entity-types\/(\d+)/)[1]), code, name };
  }

  async field(typeId, code, type = 'text', overrides = {}) {
    await this.post(`entity-types/${typeId}/fields`, { code, type, label: { en_US: `Label ${code}` }, ...overrides });
  }

  async record(typeCode, code, values = {}, overrides = {}) {
    const body = await this.post(`records/${typeCode}`, { code, values: { common: values }, status: 'active', ...overrides });

    return { uuid: body.redirect_url.match(/records\/record\/([0-9a-f-]{36})/)?.[1], code, body };
  }

  async sourceSystem(uid, overrides = {}) {
    const code = `e2e_src_${uid}`;
    const body = await this.post('source-systems', { code, name: `E2E Source ${uid}`, type: 'erp', ...overrides });

    return { id: Number(body.redirect_url.match(/source-systems\/(\d+)/)[1]), code, name: `E2E Source ${uid}` };
  }

  async codeList(uid) {
    const code = `e2e_list_${uid}`;
    const body = await this.post('code-lists', { code, translations: { en_US: { name: `E2E List ${uid}` } } });

    return { id: Number(body.redirect_url.match(/code-lists\/(\d+)/)[1]), code, name: `E2E List ${uid}` };
  }

  async attribute(code, type, overrides = {}) {
    const response = await this.admin('POST', 'catalog/attributes/create', { code, type, en_US: { name: code }, ...overrides });

    expect([200, 201, 302], `attribute ${code}: ${response.status()}`).toContain(response.status());

    return { id: await this.attributeId(code), code };
  }

  async attributeId(code) {
    const response = await this.admin('GET', `catalog/attributes?filters[all][]=${code}`);
    const found = (await response.json()).records.find((record) => String(record.code) === code);

    expect(found, `no attribute ${code}`).toBeTruthy();

    return Number(found.attribute_id ?? found.id);
  }

  async dropAttribute(id) {
    await this.admin('DELETE', `catalog/attributes/edit/${id}`);
  }

  async incomingRow(sourceSystemId, entityTypeId, externalId, label) {
    await this.post('matching', { source_system_id: sourceSystemId, entity_type_id: entityTypeId, external_id: externalId, label });
  }

  /** The id of the datagrid row that matches the search text in the given column. */
  async gridId(path, column, value) {
    const response = await this.admin('GET', `${path}?filters[all][]=${encodeURIComponent(value)}&pagination[per_page]=50`);
    const found = (await response.json()).records.find((record) => String(record[column]).includes(value));

    expect(found, `no ${value} row in ${path}`).toBeTruthy();

    return Number(found.id ?? found[`${path.split('/').pop().replace(/s$/, '')}_id`]);
  }

  /* Only types without records can be deleted; the rest stay behind under their e2e_ code. */
  async dropType(id) {
    await this.send('DELETE', `entity-types/${id}`);
  }
}

module.exports = { Data };
