import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const e2eRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(e2eRoot, '../..');
const siteDir = path.join(repoRoot, 'resources', 'site');
const siteNodeModules = path.join(siteDir, 'node_modules');

const rawArgs = process.argv.slice(2);
const modeFlagIndex = rawArgs.indexOf('--all');
const runAllProjects = modeFlagIndex !== -1;
const extraArgs = rawArgs.filter((arg) => arg !== '--all');

const skipSiteBuild = process.env.E2E_SKIP_SITE_BUILD === '1';

if (!skipSiteBuild) {
  if (!fs.existsSync(siteNodeModules)) {
    console.error(
      'Missing resources/site/node_modules. Run `npm ci --prefix resources/site` before executing storefront E2E tests (or set E2E_SKIP_SITE_BUILD=1 if assets/js/site.js is already built).',
    );
    process.exit(1);
  }

  const buildResult = spawnSync('npm', ['run', 'build', '--prefix', 'resources/site'], {
    cwd: repoRoot,
    stdio: 'inherit',
  });

  if (buildResult.status !== 0) {
    process.exit(buildResult.status ?? 1);
  }
}

const playwrightArgs = runAllProjects
  ? ['playwright', 'test', ...extraArgs]
  : ['playwright', 'test', '--project=setup', '--project=storefront', ...extraArgs];

const env = runAllProjects
  ? process.env
  : {
      ...process.env,
      E2E_SKIP_WEBSERVER: process.env.E2E_SKIP_WEBSERVER ?? '1',
    };

const testResult = spawnSync('npx', playwrightArgs, {
  cwd: e2eRoot,
  stdio: 'inherit',
  env,
});

process.exit(testResult.status ?? 1);
