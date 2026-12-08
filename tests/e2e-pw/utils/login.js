const { adminEmail, adminPassword, baseURL } = require('./env');

/**
 * Type a password without locator.fill(), which writes the value into the HTML report.
 * @param {import('@playwright/test').Locator} locator
 * @param {string} secret
 */
async function fillSecret(locator, secret) {
  await locator.waitFor({ state: 'visible' });
  await locator.evaluate((input, value) => {
    input.focus();
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }, secret);
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function login(page, email = adminEmail, password = adminPassword) {
  await page.goto(`${baseURL}admin/login`);
  await page.getByRole('textbox', { name: 'Email Address' }).fill(email);
  await fillSecret(page.getByRole('textbox', { name: 'Password' }), password);
  await page.getByRole('button', { name: 'Sign In' }).click();
  await page.waitForURL((url) => ! url.pathname.endsWith('/admin/login'));
}

module.exports = { login, fillSecret };
