const fs = require('fs');
const path = require('path');

module.exports = async () => {
  fs.rmSync(path.resolve(__dirname, process.env.PW_STATE_DIR || '.state'), { recursive: true, force: true });
  fs.mkdirSync(path.resolve(__dirname, process.env.PW_STATE_DIR || '.state'));
};
