import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const e2eRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(e2eRoot, '../..');
const siteDir = path.join(repoRoot, 'resources', 'site');
const siteNodeModules = path.join(siteDir, 'node_modules');
const siteBundlePath = path.join(repoRoot, 'assets', 'js', 'site.js');
const siteSourceMapPath = path.join(repoRoot, 'assets', 'js', 'site.js.map');

const rawArgs = process.argv.slice(2);
const runAllProjects = rawArgs.includes('--all');
const coverageFlag = rawArgs.includes('--coverage');
const coverageEnabled = coverageFlag || process.env.E2E_COVERAGE === '1';
const extraArgs = rawArgs.filter((arg) => arg !== '--all' && arg !== '--coverage');

const skipSiteBuild = process.env.E2E_SKIP_SITE_BUILD === '1';

let generatedSourceMap = false;

const cleanupSiteSourcemaps = () => {
  if (!generatedSourceMap) {
    return;
  }

  generatedSourceMap = false;

  if (fs.existsSync(siteSourceMapPath)) {
    fs.unlinkSync(siteSourceMapPath);
  }

  if (fs.existsSync(siteBundlePath)) {
    const content = fs.readFileSync(siteBundlePath, 'utf8');
    const stripped = content.replace(/\n?\/\/# sourceMappingURL=site\.js\.map\s*$/, '\n');

    if (stripped !== content) {
      fs.writeFileSync(siteBundlePath, stripped, 'utf8');
    }
  }
};

const handleSignal = (signal) => {
  cleanupSiteSourcemaps();
  process.exit(signal === 'SIGINT' ? 130 : 143);
};

process.on('SIGINT', () => handleSignal('SIGINT'));
process.on('SIGTERM', () => handleSignal('SIGTERM'));

try {
  if (!skipSiteBuild) {
    if (!fs.existsSync(siteNodeModules)) {
      console.error(
        'Missing resources/site/node_modules. Run `npm ci --prefix resources/site` before executing storefront E2E tests (or set E2E_SKIP_SITE_BUILD=1 if assets/js/site.js is already built).',
      );
      process.exit(1);
    }

    const buildArgs = coverageEnabled
      ? ['run', 'build', '--prefix', 'resources/site', '--', '--sourcemap']
      : ['run', 'build', '--prefix', 'resources/site'];

    const buildResult = spawnSync('npm', buildArgs, {
      cwd: repoRoot,
      stdio: 'inherit',
    });

    if (buildResult.status !== 0) {
      process.exit(buildResult.status ?? 1);
    }

    if (coverageEnabled && fs.existsSync(siteSourceMapPath)) {
      generatedSourceMap = true;
    }
  }

  const playwrightArgs = runAllProjects
    ? ['playwright', 'test', ...extraArgs]
    : ['playwright', 'test', '--project=setup', '--project=storefront', ...extraArgs];

  const env = {
    ...process.env,
    ...(coverageEnabled ? { E2E_COVERAGE: '1' } : {}),
    ...(runAllProjects
      ? {}
      : {
          E2E_SKIP_WEBSERVER: process.env.E2E_SKIP_WEBSERVER ?? '1',
        }),
  };

  const testResult = spawnSync('npx', playwrightArgs, {
    cwd: e2eRoot,
    stdio: 'inherit',
    env,
  });

  process.exitCode = testResult.status ?? 1;
} finally {
  cleanupSiteSourcemaps();
}
