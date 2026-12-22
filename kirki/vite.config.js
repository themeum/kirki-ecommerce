import path from "node:path";
import { fileURLToPath } from "node:url";
import { defineConfig } from "vite";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const KIRKI_DIR = __dirname;
const OUT_DIR = path.resolve(__dirname, "../assets");

// Builds the Kirki builder module (kirki/). One entry per mode: the scripts are loaded as
// classic scripts (kirki/core/Asset.php), so they must be IIFE, and Rollup cannot write IIFE
// from more than one input. The CSS is built by the `build:css` script.
const ENTRIES = {
  editor: {
    input: "src/main.js",
    file: "js/kirki-editor.min.js",
    name: "KirkiEcommerceEditor",
  },
  preview: {
    input: "src/preview/index.js",
    file: "js/kirki-preview.min.js",
    name: "KirkiEcommercePreview",
  },
};

export default defineConfig(({ mode }) => {
  const entry = ENTRIES[mode];
  if (!entry) {
    throw new Error(
      `Unknown mode "${mode}". Use --mode ${Object.keys(ENTRIES).join(" or --mode ")}.`,
    );
  }

  return {
    root: __dirname,
    resolve: { dedupe: ["react", "react-dom"] },
    // Not a library build, so Vite would leave this for React to read at runtime.
    // BUILD_ENV picks the asset base URL in conf.js (same switch as Kirki's builder/variables.js).
    define: {
      "process.env.NODE_ENV": '"production"',
      "process.env.BUILD_ENV": JSON.stringify(process.env.BUILD_ENV || "development"),
    },
    // The module writes JSX in .js files. Vite's esbuild plugin skips .js unless exclude is set.
    esbuild: { loader: "jsx", include: /kirki\/src\/.*\.js$/, exclude: [] },
    build: {
      outDir: OUT_DIR,
      // assets/ also holds the resources/app and resources/site builds, icons and images.
      emptyOutDir: false,
      // Same as resources/site: keep the i18n calls readable for `wp i18n make-pot`.
      minify: "terser",
      terserOptions: {
        compress: { conditionals: false },
        mangle: { reserved: ["__", "_x", "_n", "_nx"] },
        format: { comments: /translators:/i },
      },
      rollupOptions: {
        input: path.join(KIRKI_DIR, entry.input),
        output: {
          format: "iife",
          name: entry.name,
          entryFileNames: entry.file,
          inlineDynamicImports: true,
        },
      },
    },
  };
});
