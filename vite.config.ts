import { svelte } from '@sveltejs/vite-plugin-svelte';
import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';
import path from 'node:path';

const input = {
  'coupon-panels': 'src/entries/coupon-panels.ts',
  'onboarding-progress': 'src/entries/onboarding-progress.ts',
  'order-metabox': 'src/entries/order-metabox.ts',
  'admin-workspace': 'src/entries/admin-workspace.ts',
  'admin-theme': 'src/entries/admin-theme.ts',
  'kiriof-var': 'src/entries/kiriof-var.css',
  'kiriof-component': 'src/entries/kiriof-component.css',
};
const entryStyles = new Set(Object.keys(input).map((name) => `${name}.css`));

export default defineConfig({
  base: './',
  plugins: [tailwindcss(), svelte()],
  resolve: {
    alias: {
      $lib: path.resolve('./src/lib'),
    },
  },
  build: {
    emptyOutDir: true,
    manifest: 'workspace-manifest.json',
    outDir: 'assets/admin/dist',
    rollupOptions: {
      input,
      output: {
        // PHP enqueues entry assets by a fixed name plus ?ver=. Chunk styles are requested
        // by the bundle itself, so only a content hash can invalidate them after an update.
        assetFileNames: ({ names }) =>
          names.some((name) => entryStyles.has(name))
            ? 'kiriminaja-[name][extname]'
            : 'assets/[name]-[hash][extname]',
        entryFileNames: 'kiriminaja-[name].js',
        format: 'es',
        codeSplitting: {
          groups: [
            // Small islands (order metabox, coupon panels) need the runtime without the shell.
            { name: 'svelte', priority: 50, test: /node_modules\/(?:svelte|esm-env|clsx)\// },
            // Keep everything the shell shares out of the entry. Chunks import an entry by its
            // bare URL, which differs from the ?ver= URL and would load and run it twice.
            {
              name: 'core',
              priority: 40,
              test: /layout\/AppRoot\.svelte|overlays\/(?:Modal|Loading)\.svelte|feedback\/Banner\.svelte|preload-helper/,
            },
            // Primitives most routes need. A lower share count pulls the data table into Settings.
            { name: 'ui', priority: 30, minShareCount: 6 },
            { name: 'icons', priority: 20, test: /@lucide\/svelte/, minShareCount: 2 },
          ],
        },
      },
    },
  },
});
