import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

import site from './vite.config';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// The block editor script. It needs its own build: Rollup makes only one IIFE file for each run,
// and without the IIFE its top-level names would collide with the other scripts of the editor.
export default defineConfig({
  ...site,
  build: {
    ...site.build,
    rollupOptions: {
      input: path.resolve(__dirname, 'ts/blocks/index.ts'),
      output: { format: 'iife', entryFileNames: 'js/blocks.js' },
    },
  },
});
