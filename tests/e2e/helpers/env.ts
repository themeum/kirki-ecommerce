import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const e2eRoot = path.resolve(__dirname, '..');
const repoRoot = path.resolve(e2eRoot, '../..');

const parseEnvFile = (filePath: string): Record<string, string> => {
  if (!fs.existsSync(filePath)) {
    return {};
  }

  const content = fs.readFileSync(filePath, 'utf8');
  const parsed: Record<string, string> = {};

  for (const rawLine of content.split(/\r?\n/)) {
    const line = rawLine.trim();

    if (!line || line.startsWith('#')) {
      continue;
    }

    const eqIndex = line.indexOf('=');

    if (eqIndex === -1) {
      continue;
    }

    const key = line.slice(0, eqIndex).trim();
    let value = line.slice(eqIndex + 1).trim();

    if (
      (value.startsWith('"') && value.endsWith('"')) ||
      (value.startsWith("'") && value.endsWith("'"))
    ) {
      value = value.slice(1, -1);
    }

    parsed[key] = value;
  }

  return parsed;
};

const rootEnv = parseEnvFile(path.join(repoRoot, '.env'));

const readVar = (...keys: string[]): string | undefined => {
  for (const key of keys) {
    const fromProcess = process.env[key];

    if (fromProcess !== undefined && fromProcess !== '') {
      return fromProcess;
    }

    const fromFile = rootEnv[key];

    if (fromFile !== undefined && fromFile !== '') {
      return fromFile;
    }
  }

  return undefined;
};

const rawWpUrl = readVar('E2E_WP_URL', 'WP_URL') ?? 'http://localhost:20100';
const vitePort = Number(readVar('E2E_VITE_PORT', 'VITE_PORT') ?? '5173');

export const e2eEnv = {
  repoRoot,
  e2eRoot,
  adminAuthFile: path.join(e2eRoot, '.auth', 'admin.json'),
  coverageDir: path.join(e2eRoot, 'coverage-report'),
  wpUrl: rawWpUrl.replace(/\/+$/, ''),
  adminUser: readVar('E2E_WP_ADMIN_USER', 'WP_ADMIN_USER') ?? 'admin',
  adminPassword: readVar('E2E_WP_ADMIN_PASSWORD', 'WP_ADMIN_PASSWORD') ?? 'demo',
  vitePort,
  viteUrl: `http://localhost:${vitePort}`,
  runOnboarding: readVar('E2E_RUN_ONBOARDING') === '1',
  skipWebServer: readVar('E2E_SKIP_WEBSERVER') === '1',
  skipSiteBuild: readVar('E2E_SKIP_SITE_BUILD') === '1',
  coverageEnabled: readVar('E2E_COVERAGE') === '1',
} as const;
