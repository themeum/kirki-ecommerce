const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { afterEach, beforeEach, describe, it } = require('node:test');

const { loadTargetEnv } = require('../lib/load-env');

const KEYS = ['PAYMENT_BASE_URL', 'S3_BUCKET'];

describe('loadTargetEnv', () => {
  let root;
  let saved;

  beforeEach(() => {
    root = fs.mkdtempSync(path.join(os.tmpdir(), 'load-env-'));
    saved = Object.fromEntries(KEYS.map((key) => [key, process.env[key]]));
    KEYS.forEach((key) => delete process.env[key]);
    fs.writeFileSync(path.join(root, '.env'), 'PAYMENT_BASE_URL=http://local\nS3_BUCKET=local-bucket\n');
    fs.writeFileSync(path.join(root, '.env.production'), 'PAYMENT_BASE_URL=https://prod\n');
  });

  afterEach(() => {
    KEYS.forEach((key) => (saved[key] === undefined ? delete process.env[key] : (process.env[key] = saved[key])));
    fs.rmSync(root, { recursive: true, force: true });
  });

  it('reads only .env.production without --dev', () => {
    loadTargetEnv(false, root);
    assert.strictEqual(process.env.PAYMENT_BASE_URL, 'https://prod');
    assert.strictEqual(process.env.S3_BUCKET, undefined);
  });

  it('reads .env with --dev', () => {
    loadTargetEnv(true, root);
    assert.strictEqual(process.env.PAYMENT_BASE_URL, 'http://local');
  });

  it('keeps a shell value', () => {
    process.env.PAYMENT_BASE_URL = 'https://shell';
    loadTargetEnv(false, root);
    assert.strictEqual(process.env.PAYMENT_BASE_URL, 'https://shell');
  });

  it('throws when the file is missing', () => {
    fs.rmSync(path.join(root, '.env.production'));
    assert.throws(() => loadTargetEnv(false, root), /\.env\.production not found/);
  });

  it('throws when .env.production holds AWS credentials', () => {
    for (const line of ['AWS_ACCESS_KEY_ID=AKIA', 'export AWS_SECRET_ACCESS_KEY=x', '  AWS_SESSION_TOKEN=x']) {
      fs.writeFileSync(path.join(root, '.env.production'), `PAYMENT_BASE_URL=https://prod\n${line}\n`);
      assert.throws(() => loadTargetEnv(false, root), /must not hold AWS credentials/);
    }
  });

  it('allows AWS credentials in .env with --dev', () => {
    fs.appendFileSync(path.join(root, '.env'), 'AWS_ACCESS_KEY_ID=minioadmin\n');
    assert.doesNotThrow(() => loadTargetEnv(true, root));
  });

  it('throws when PAYMENT_BASE_URL is not set', () => {
    fs.writeFileSync(path.join(root, '.env.production'), 'S3_BUCKET=prod-bucket\n');
    assert.throws(() => loadTargetEnv(false, root), /Set PAYMENT_BASE_URL in \.env\.production/);
  });
});
