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
 * file is missing, PAYMENT_BASE_URL is not set, or the committed
 * .env.production holds AWS credentials.
 */
const loadTargetEnv = (dev, root = path.resolve(__dirname, '..', '..')) => {
  const name = dev ? '.env' : '.env.production';
  const envFile = path.join(root, name);

  if (!fs.existsSync(envFile)) {
    throw new Error(`${name} not found in ${root}.`);
  }

  // .env.production is committed to a public repo: fail before a key can be pushed.
  if (!dev && /^\s*(export\s+)?AWS_(ACCESS_KEY_ID|SECRET_ACCESS_KEY|SESSION_TOKEN)\s*=/m.test(fs.readFileSync(envFile, 'utf8'))) {
    throw new Error(`${name} must not hold AWS credentials. Remove them and set them in the shell or the AWS CLI profile.`);
  }

  process.loadEnvFile(envFile);

  if (!process.env.PAYMENT_BASE_URL) {
    throw new Error(`Set PAYMENT_BASE_URL in ${name} or in the shell.`);
  }
};

module.exports = { loadEnv, loadTargetEnv };
