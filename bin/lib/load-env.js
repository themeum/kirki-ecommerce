const fs = require('fs');
const path = require('path');

/**
 * Load the repo `.env` file into `process.env`.
 *
 * A value that is already set in the shell wins over the file.
 */
const loadEnv = () => {
  const envFile = path.resolve(__dirname, '..', '..', '.env');

  if (fs.existsSync(envFile)) {
    process.loadEnvFile(envFile);
  }
};

/**
 * Load the values of the build target into `process.env`: `.env` with --dev,
 * else `.env.production` only, so a production run never takes a local value.
 *
 * A value that is already set in the shell wins over the file. Throws when the
 * file is missing or PAYMENT_BASE_URL is not set.
 */
const loadTargetEnv = (dev, root = path.resolve(__dirname, '..', '..')) => {
  const name = dev ? '.env' : '.env.production';
  const envFile = path.join(root, name);

  if (!fs.existsSync(envFile)) {
    throw new Error(`${name} not found in ${root}.`);
  }

  process.loadEnvFile(envFile);

  if (!process.env.PAYMENT_BASE_URL) {
    throw new Error(`Set PAYMENT_BASE_URL in ${name} or in the shell.`);
  }
};

module.exports = { loadEnv, loadTargetEnv };
