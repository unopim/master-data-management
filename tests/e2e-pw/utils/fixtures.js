const base = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { randomBytes } = require('crypto');
const { login } = require('./login');
const { baseURL } = require('./env');
const { Data } = require('./data');

/* The AI chat widget and the dev Debugbar overlay admin buttons. */
const HIDE_OVERLAYS = `
  (function () {
    try { sessionStorage.setItem('agenting_pim_state', JSON.stringify({ isOpen: false })); } catch (e) {}
    var s = document.createElement('style');
    s.textContent = '.ap-shell, .ap-panel, .ap-backdrop, .phpdebugbar { display: none !important; }';
    if (document.head) { document.head.appendChild(s); }
    else { document.addEventListener('DOMContentLoaded', function () { document.head.appendChild(s); }); }
  })();
`;

exports.test = base.test.extend({
  /* One session per worker: Laravel flash messages must not cross workers. */
  workerState: [async ({ browser }, use, workerInfo) => {
    const file = path.resolve(__dirname, '..', process.env.PW_STATE_DIR || '.state', `admin-${workerInfo.parallelIndex}.json`);

    if (! fs.existsSync(file)) {
      const context = await browser.newContext({ baseURL });
      await login(await context.newPage());
      await context.storageState({ path: file });
      await context.close();
    }

    await use(file);
  }, { scope: 'worker' }],

  storageState: ({ workerState }, use) => use(workerState),

  context: async ({ context }, use) => {
    await context.addInitScript(HIDE_OVERLAYS);
    await use(context);
  },

  data: async ({ page }, use) => {
    await use(new Data(page));
  },

  /* Unique suffix for test data, safe in codes. */
  uid: async ({}, use) => {
    await use(Date.now().toString(36).slice(-5) + randomBytes(2).toString('hex'));
  },
});

exports.expect = base.expect;
exports.HIDE_OVERLAYS = HIDE_OVERLAYS;
