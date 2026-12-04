import fs from 'node:fs';
import path from 'node:path';

import type { Page } from '@playwright/test';
import MCR, { type CoverageReport, type V8CoverageEntry } from 'monocart-coverage-reports';

import { e2eEnv } from './env';

const SITE_BUNDLE_MARKER = '/assets/js/site.js';
const SITE_SOURCEMAP_PATH = path.join(e2eEnv.repoRoot, 'assets', 'js', 'site.js.map');

let cachedSiteSourceMap: Record<string, unknown> | null | undefined;

const loadSiteSourceMap = (): Record<string, unknown> | null => {
  if (cachedSiteSourceMap !== undefined) {
    return cachedSiteSourceMap;
  }

  if (!fs.existsSync(SITE_SOURCEMAP_PATH)) {
    cachedSiteSourceMap = null;
    return null;
  }

  try {
    cachedSiteSourceMap = JSON.parse(fs.readFileSync(SITE_SOURCEMAP_PATH, 'utf8')) as Record<
      string,
      unknown
    >;
  } catch {
    cachedSiteSourceMap = null;
  }

  return cachedSiteSourceMap;
};

export const isCoverageEnabled = (): boolean => {
  return process.env.E2E_COVERAGE === '1' || e2eEnv.coverageEnabled;
};

const isProjectUrl = (url: string): boolean => {
  if (!url) {
    return false;
  }

  if (url.includes(SITE_BUNDLE_MARKER)) {
    return true;
  }

  if (url.startsWith(`${e2eEnv.viteUrl}/`)) {
    if (
      url.includes('/node_modules/') ||
      url.includes('/@vite/') ||
      url.includes('/@react-refresh') ||
      url.includes('/@id/') ||
      url.includes('/@fs/')
    ) {
      return false;
    }

    const pathname = new URL(url).pathname;

    if (!/\.(tsx?|jsx?|mjs)$/i.test(pathname)) {
      return false;
    }

    return true;
  }

  return false;
};

const VITE_HOST_PREFIX = `localhost-${e2eEnv.vitePort}/`;

const normalizeSourcePath = (filePath: string, distFile?: string): string => {
  const cleaned = filePath
    .replace(/\\/g, '/')
    .replace(/\?.*$/, '')
    .replace(/-t=\d+$/, '')
    .replace(/^webpack:\/\/[^/]*\//, '');

  const repoRootNormalized = e2eEnv.repoRoot.replace(/\\/g, '/').replace(/\/+$/, '') + '/';

  if (cleaned.startsWith(repoRootNormalized)) {
    return cleaned.slice(repoRootNormalized.length);
  }

  const resourcesIndex = cleaned.indexOf('resources/');

  if (resourcesIndex !== -1) {
    return cleaned.slice(resourcesIndex);
  }

  if (cleaned.startsWith('ts/')) {
    return `resources/site/${cleaned}`;
  }

  const vitePrefixIndex = cleaned.indexOf(VITE_HOST_PREFIX);

  if (vitePrefixIndex !== -1) {
    const relativeAppPath = cleaned.slice(vitePrefixIndex + VITE_HOST_PREFIX.length);
    return `resources/app/${relativeAppPath.replace(/^\/+/, '')}`;
  }

  if (distFile) {
    const normalizedDist = distFile.replace(/\\/g, '/').replace(/\?.*$/, '');

    if (normalizedDist.startsWith('resources/app/')) {
      if (
        !cleaned.includes('/') ||
        cleaned.startsWith('tests/e2e/') ||
        path.posix.basename(cleaned) === path.posix.basename(normalizedDist)
      ) {
        return normalizedDist;
      }

      if (!cleaned.startsWith('resources/') && !cleaned.includes('node_modules/')) {
        return path.posix.normalize(path.posix.join(path.posix.dirname(normalizedDist), cleaned));
      }
    }

    if (
      !cleaned.startsWith('resources/') &&
      !cleaned.includes('node_modules/') &&
      (normalizedDist.startsWith(e2eEnv.viteUrl) || normalizedDist.includes(VITE_HOST_PREFIX))
    ) {
      return `resources/app/${cleaned.replace(/^\/+/, '')}`;
    }
  }

  return cleaned.replace(/^\/+/, '');
};

export const createCoverageReport = (): CoverageReport => {
  return MCR({
    name: 'Kirki eCommerce E2E Coverage',
    outputDir: e2eEnv.coverageDir,
    baseDir: e2eEnv.repoRoot,
    reports: [['v8'], ['console-summary']],
    logging: 'info',
    entryFilter: (entry: V8CoverageEntry) => isProjectUrl(entry.url),
    onEntry: (entry: V8CoverageEntry) => {
      if (entry.url && entry.url.includes(SITE_BUNDLE_MARKER)) {
        const sourceMap = loadSiteSourceMap();

        if (sourceMap) {
          entry.sourceMap = sourceMap;
        }
      }
    },
    sourcePath: (filePath: string, info: { distFile?: string }) =>
      normalizeSourcePath(filePath, info.distFile),
    sourceFilter: (sourcePath: string) => {
      const normalized = sourcePath.replace(/\\/g, '/');

      if (normalized.includes('node_modules/') || normalized.includes('vite/preload-helper')) {
        return false;
      }

      return (
        normalized.startsWith('resources/app/') || normalized.startsWith('resources/site/ts/')
      );
    },
  });
};

export const startPageCoverage = async (page: Page): Promise<boolean> => {
  if (!isCoverageEnabled()) {
    return false;
  }

  try {
    await page.coverage.startJSCoverage({ resetOnNavigation: false });
    return true;
  } catch {
    return false;
  }
};

export const stopAndCollectPageCoverage = async (page: Page, started: boolean): Promise<void> => {
  if (!started || !isCoverageEnabled()) {
    return;
  }

  if (page.isClosed()) {
    return;
  }

  try {
    const entries = await page.coverage.stopJSCoverage();
    const filtered = entries.filter((entry) => isProjectUrl(entry.url));

    if (filtered.length > 0) {
      const mcr = createCoverageReport();
      await mcr.add(filtered);
    }
  } catch {
    // Do not mask test errors if the browser page closed mid-failure.
  }
};
