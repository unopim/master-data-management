const { test, expect } = require('../../utils/fixtures');
const { open, ready } = require('../../utils/ui');

const PAGES = [
  ['records', 'Master Data'],
  ['entity-types', 'Entity Types'],
  ['source-systems', 'Source Systems'],
  ['code-lists', 'Code Lists'],
  ['code-lists/aliases', 'Aliases'],
  ['matching', 'Matching'],
  ['crosswalk', 'Crosswalk'],
  ['quality', 'Quality'],
  ['quality-dashboard', 'Quality'],
  ['approvals', 'Approvals'],
  ['icons', 'Icons'],
  ['access', 'Access'],
];

test.describe('Master Data navigation', () => {
  for (const [path, title] of PAGES) {
    test(`the ${path} page loads without errors`, async ({ page }) => {
      const errors = [];

      page.on('pageerror', (error) => errors.push(error.message));
      page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
      page.on('response', (response) => response.status() >= 500 && errors.push(`${response.status()} ${response.url()}`));

      const response = await open(page, path);

      expect(response.status()).toBe(200);
      await expect(page).toHaveTitle(new RegExp(title, 'i'));
      expect(errors).toEqual([]);
    });
  }

  test('the sidebar menu leads to the records page', async ({ page }) => {
    await page.goto('admin/dashboard');
    await ready(page);
    await page.locator('nav a[href$="admin/masterdata/records"]').first().click();
    await expect(page).toHaveURL(/admin\/masterdata\/records/);
  });
});
