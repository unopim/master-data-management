const fs = require('fs');
const path = require('path');

const envPath = path.resolve(__dirname, '..', '.env');

if (fs.existsSync(envPath)) {
  for (const line of fs.readFileSync(envPath, 'utf8').split('\n')) {
    const match = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/i);

    if (match && process.env[match[1]] === undefined) {
      process.env[match[1]] = match[2].replace(/^["']|["']$/g, '');
    }
  }
}

/* The trailing slash keeps a sub-folder install: relative paths resolve under it. */
const baseURL = `${(process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '')}/`;

module.exports = {
  baseURL,
  adminEmail: process.env.ADMIN_USERNAME || 'admin@example.com',
  adminPassword: process.env.ADMIN_PASSWORD || 'admin123',
};
