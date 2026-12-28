#!/usr/bin/env node
/**
 * Finds changed text on the provider pages of sources.json.
 *
 *   node check.js check   downloads the pages and writes result.json and diffs/
 *   node check.js accept  makes the downloaded pages the new snapshots
 *
 * Run "accept" only after the report is posted: until then, the next "check"
 * finds the same changes again.
 */
const { spawnSync } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const TIMEOUT_MS = 30000;

const DEFAULTS = {
  root: path.resolve(__dirname, '../../../..'),
  sourcesFile: path.resolve(__dirname, '../sources.json'),
  stateDir: path.join(os.homedir(), '.kirki-ecommerce-gateway-monitor'),
};

const statePaths = (stateDir) => ({
  snapshots: path.join(stateDir, 'snapshots'),
  pending: path.join(stateDir, 'pending'),
  diffs: path.join(stateDir, 'diffs'),
  result: path.join(stateDir, 'result.json'),
});

const htmlToText = (html) =>
  html
    .replace(/<!--[\s\S]*?-->/g, '')
    .replace(/<(script|style|noscript|svg|template)\b[\s\S]*?<\/\1\s*>/gi, '')
    .replace(/<\/?(p|div|li|ul|ol|tr|td|th|table|h[1-6]|br|hr|pre|section|article|header|footer|nav|main|dt|dd|dl|blockquote)\b[^>]*>/gi, '\n')
    .replace(/<[^>]+>/g, '')
    .split('\n')
    .map((line) => line.replace(/\s+/g, ' ').trim())
    .filter(Boolean)
    .join('\n') + '\n';

const fetchPage = async ({ url, expect }) => {
  const response = await fetch(url, {
    headers: { 'User-Agent': 'gateway-api-monitor/1.0' },
    signal: AbortSignal.timeout(TIMEOUT_MS),
  });

  if (!response.ok) {
    throw new Error(`HTTP ${response.status}`);
  }

  const body = await response.text();
  const isHtml = (response.headers.get('content-type') || '').includes('html');
  const text = isHtml ? htmlToText(body) : body;

  if (!text.includes(expect)) {
    throw new Error(`the page does not contain "${expect}"`);
  }

  return text;
};

const diffFiles = (before, after) => {
  const run = spawnSync('git', ['diff', '--no-index', '--no-ext-diff', '--no-color', '--text', '--', before, after], {
    encoding: 'utf8',
    maxBuffer: Infinity,
  });

  // git exits with 0 for equal files, 1 for different files, and more for an error.
  if (run.status !== 0 && run.status !== 1) {
    throw new Error(`git diff failed: ${run.stderr || run.error}`);
  }

  return run.stdout;
};

const listGatewayFolders = (root) =>
  fs
    .readdirSync(path.join(root, 'payments'), { withFileTypes: true })
    .filter((entry) => entry.isDirectory() && entry.name.startsWith('kirki-ecommerce-'))
    .map((entry) => `payments/${entry.name}`);

const check = async ({ root, sourcesFile, stateDir } = DEFAULTS) => {
  const sources = JSON.parse(fs.readFileSync(sourcesFile, 'utf8'));
  const paths = statePaths(stateDir);

  fs.rmSync(paths.result, { force: true });
  [paths.pending, paths.diffs].forEach((dir) => fs.rmSync(dir, { recursive: true, force: true }));
  [paths.snapshots, paths.pending, paths.diffs].forEach((dir) => fs.mkdirSync(dir, { recursive: true }));

  const monitored = Object.values(sources).map((source) => source.code);
  const result = {
    changed: [],
    unchanged: [],
    firstSnapshot: [],
    notChecked: [],
    notMonitored: listGatewayFolders(root).filter((folder) => !monitored.includes(folder)),
    codeMissing: [],
  };

  const checkGateway = async ([gateway, { code, pages, unavailable }]) => {
    if (!fs.existsSync(path.join(root, code))) {
      result.codeMissing.push({ gateway, code });
      return;
    }

    if (unavailable || pages.length === 0) {
      result.notChecked.push({ gateway, reason: unavailable || 'no pages in sources.json' });
    }

    for (const page of pages) {
      const { url } = page;
      const name = `${gateway}-${crypto.createHash('sha256').update(url).digest('hex').slice(0, 12)}`;
      const snapshot = path.join(paths.snapshots, `${name}.txt`);
      const pending = path.join(paths.pending, `${name}.txt`);
      let text;

      try {
        text = await fetchPage(page);
      } catch (error) {
        const reason = error.cause ? `${error.message}: ${error.cause.code || error.cause.message}` : error.message;
        result.notChecked.push({ gateway, url, reason });
        continue;
      }

      fs.writeFileSync(pending, text);

      if (!fs.existsSync(snapshot)) {
        result.firstSnapshot.push({ gateway, url });
        continue;
      }

      const diff = diffFiles(snapshot, pending);

      if (!diff) {
        result.unchanged.push({ gateway, url });
        continue;
      }

      const diffFile = path.join(paths.diffs, `${name}.diff`);
      fs.writeFileSync(diffFile, diff);
      result.changed.push({ gateway, url, code, diff: diffFile, lines: diff.split('\n').length });
    }
  };

  // Gateways run at the same time, but the pages of one gateway run one after the other.
  await Promise.all(Object.entries(sources).map(checkGateway));

  fs.writeFileSync(paths.result, JSON.stringify(result, null, 2));

  return result;
};

const accept = ({ stateDir } = DEFAULTS) => {
  const paths = statePaths(stateDir);

  // result.json is written last, so without it the last check did not finish.
  if (!fs.existsSync(paths.result)) {
    throw new Error('There is no finished check to accept. Run "check" first.');
  }

  const names = fs.readdirSync(paths.pending);
  names.forEach((name) => fs.renameSync(path.join(paths.pending, name), path.join(paths.snapshots, name)));
  fs.rmSync(paths.result);

  return names.length;
};

const main = async (command) => {
  if (command === 'check') {
    console.log(JSON.stringify(await check(), null, 2));
  } else if (command === 'accept') {
    console.log(`${accept()} snapshot(s) saved.`);
  } else {
    throw new Error('Usage: node check.js check|accept');
  }
};

if (require.main === module) {
  main(process.argv[2]).catch((error) => {
    console.error(error.message);
    process.exit(1);
  });
}

module.exports = { accept, check };
