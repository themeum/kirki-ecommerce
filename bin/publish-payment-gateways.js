#!/usr/bin/env node
const path = require('path');
const { execFileSync } = require('child_process');

const { loadTargetEnv } = require('./lib/load-env');
const { DEFAULT_BUCKET } = require('./lib/payment-catalog');

const dev = process.argv.includes('--dev');

try {
  loadTargetEnv(dev);
} catch (error) {
  console.error(error.message);
  process.exit(1);
}

const ROOT = path.resolve(__dirname, '..');
const GATEWAYS_DIR = path.join(ROOT, 'gateways');
const LOCAL_ENDPOINT = `http://localhost:${process.env.S3_PORT || 9000}`;

// Without S3_ENDPOINT the script targets the local MinIO container.
// An empty S3_ENDPOINT targets real AWS S3.
const endpoint = process.env.S3_ENDPOINT === undefined ? LOCAL_ENDPOINT : process.env.S3_ENDPOINT;
const bucket = process.env.S3_BUCKET || DEFAULT_BUCKET;
// Optional folder inside the bucket, for example "gateways".
const prefix = (process.env.S3_PREFIX || '').replace(/^\/+|\/+$/g, '');
const target = `s3://${bucket}/${prefix ? `${prefix}/` : ''}`;
const isLocal = endpoint === LOCAL_ENDPOINT;

if (!isLocal && !(process.env.PAYMENT_BASE_URL && process.env.PAYMENT_ICON_BASE_URL)) {
  console.error('Set PAYMENT_BASE_URL and PAYMENT_ICON_BASE_URL to the public bucket URL. The catalog would list local URLs.');
  process.exit(1);
}

const env = { ...process.env };

if (isLocal) {
  env.AWS_ACCESS_KEY_ID = env.AWS_ACCESS_KEY_ID || 'minioadmin';
  env.AWS_SECRET_ACCESS_KEY = env.AWS_SECRET_ACCESS_KEY || 'minioadmin';
  env.AWS_DEFAULT_REGION = env.AWS_DEFAULT_REGION || 'us-east-1';
}

const run = (command, args) => {
  execFileSync(command, args, { cwd: ROOT, env, stdio: 'inherit' });
};

const aws = (...args) => {
  try {
    run('aws', [...(endpoint ? ['--endpoint-url', endpoint] : []), 's3', ...args]);
  } catch (error) {
    if (error.code === 'ENOENT') {
      console.error('The AWS CLI is not installed. Install it from https://aws.amazon.com/cli/ and run again.');
      process.exit(1);
    }

    throw error;
  }
};

const main = () => {
  // The build writes only the gateways that changed, so only those are uploaded.
  // "--full" rebuilds and uploads all gateways.
  run('node', [
    path.join(__dirname, 'build-payment-zips.js'),
    ...(dev ? ['--dev'] : []),
    ...(process.argv.includes('--full') ? ['--full'] : []),
  ]);

  console.log(`\nUploading to ${target} (${endpoint || 'AWS S3'})`);

  // Zips, logos and meta.json first. Nothing is deleted, so the zips of older versions stay.
  aws('cp', GATEWAYS_DIR, target, '--recursive', '--exclude', 'payments');

  // The catalog goes last, as JSON, with a short cache time.
  aws(
    'cp',
    path.join(GATEWAYS_DIR, 'payments'),
    `${target}payments`,
    '--content-type',
    'application/json',
    '--cache-control',
    'max-age=60',
  );

  console.log(`\nPublished to ${target} (${endpoint || 'AWS S3'})`);
};

main();
