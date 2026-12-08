const { expect } = require('@playwright/test');

/* `networkidle` never settles here (the header polls), so wait for Vue and the loading shimmers instead. */
async function ready(page) {
  await page.waitForLoadState('load');
  await page.waitForFunction(() => !! document.querySelector('#app[data-v-app]')
    && ! [...document.querySelectorAll('.shimmer')].some(
      (el) => el.getClientRects().length > 0 && el.nextElementSibling?.tagName !== 'IMG',
    ));
}

/** Open a Master Data admin page, e.g. open(page, 'entity-types'). */
async function open(page, path = '') {
  const response = await page.goto(`admin/masterdata${path ? `/${path}` : ''}`);
  await ready(page);

  return response;
}

async function expectToast(page, text) {
  await expect(page.locator('#app').getByText(text).first()).toBeVisible();
}

async function search(page, text) {
  const input = page.locator('input[name="search"]').first();
  const refreshed = page.waitForResponse((response) => decodeURIComponent(response.url().replace(/\+/g, ' ')).includes(text));

  await input.fill(text);
  await input.press('Enter');
  await refreshed;
  await ready(page);
}

/** The datagrid row holding the given text. */
function row(page, text) {
  return page.locator('div.row.grid').filter({ hasText: text }).first();
}

/** Pick an option of an admin select, found by the field's input name. */
async function choose(page, name, option) {
  const select = page.locator('.multiselect').filter({ has: page.locator(`[aria-label="${name}-searchbox"]`) });

  await select.click();
  /* The option's accessible name carries the widget's key hint, so match on its text. */
  const options = select.getByRole('option');

  const target = (option ? options.filter({ hasText: option }) : options).first();

  await target.waitFor();

  /* Clicking the selected option again would clear the field. */
  if (await target.locator('.multiselect__option--selected').count()) {
    /* Blur rather than Escape, which would also close a surrounding modal. */
    await select.locator('input.multiselect__input').blur();

    return;
  }

  await target.click();
}

/** The admin modal window currently on screen. */
function modal(page) {
  return page.locator('div.fixed.inset-0.overflow-y-auto:visible').last();
}

async function closeModal(page) {
  await modal(page).locator('.icon-cancel').first().click();
}

/** Pick a record, system or type from a select that searches on the server. */
async function chooseAsync(page, name, text) {
  const select = page.locator('.multiselect').filter({ has: page.locator(`[aria-label="${name}-searchbox"]`) });

  await select.click();
  await select.locator('input.multiselect__input').pressSequentially(text);
  await select.getByRole('option').filter({ hasText: text }).first().click();
}

async function cancel(page) {
  await page.getByRole('button', { name: /^(Cancel|Disagree)$/ }).click();
}

/** Accept the confirm window; delete actions label the button differently. */
async function agree(page) {
  await page.locator('button.danger-button, button.primary-button').filter({ hasText: /^\s*(Agree|Delete)\s*$/ }).click();
}

/**
 * Click a destructive action twice: cancelling must send nothing, agreeing performs it.
 */
async function confirm(page, trigger) {
  const writes = [];
  const record = (request) => request.method() !== 'GET' && writes.push(request.url());

  page.on('request', record);
  await trigger.click();
  await cancel(page);
  await expect(page.getByRole('button', { name: /^(Cancel|Disagree)$/ })).toBeHidden();
  page.off('request', record);
  expect(writes, 'cancelling must not change anything').toEqual([]);

  await trigger.click();
  await agree(page);
}

/** The admin shows its save bar only once a form has unsaved changes. */
async function save(page) {
  await page.getByRole('button', { name: 'Save changes' }).click();
}

module.exports = { ready, open, expectToast, search, row, choose, chooseAsync, agree, cancel, confirm, save, modal, closeModal };
