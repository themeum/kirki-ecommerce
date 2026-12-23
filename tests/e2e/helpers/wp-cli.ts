import { execFileSync } from 'node:child_process';
import path from 'node:path';

import { e2eEnv } from './env';

const WPCLI_BIN = path.join(e2eEnv.repoRoot, 'wpcli');

const runWpCli = (args: string[]): string => {
  return execFileSync(WPCLI_BIN, args, {
    cwd: e2eEnv.repoRoot,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  }).trim();
};

export const wpCliGetOption = (optionName: string): string | null => {
  try {
    return runWpCli(['option', 'get', optionName, '--format=json']);
  } catch {
    return null;
  }
};

export const wpCliSetOptionJson = (optionName: string, jsonValue: string): void => {
  runWpCli(['option', 'update', optionName, jsonValue, '--format=json']);
};

export const wpCliDeleteOption = (optionName: string): void => {
  try {
    runWpCli(['option', 'delete', optionName]);
  } catch {
    return;
  }
};

export const wpCliUserMetaGet = (userId: number, metaKey: string): string | null => {
  try {
    const value = runWpCli(['user', 'meta', 'get', String(userId), metaKey]);
    return value || null;
  } catch {
    return null;
  }
};

export const wpCliUserUpdateEmail = (userId: number, email: string): void => {
  runWpCli(['user', 'update', String(userId), `--user_email=${email}`, '--skip-email']);
};

export const wpCliEval = (phpCode: string): string => {
  return runWpCli(['eval', phpCode]);
};

export const snapshotWpOptions = (optionNames: string[]): (() => void) => {
  const snapshot = new Map<string, string | null>();

  for (const name of optionNames) {
    snapshot.set(name, wpCliGetOption(name));
  }

  return () => {
    for (const [name, value] of snapshot.entries()) {
      if (value === null) {
        wpCliDeleteOption(name);
      } else {
        wpCliSetOptionJson(name, value);
      }
    }
  };
};
