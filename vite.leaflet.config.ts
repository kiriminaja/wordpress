import { readFileSync, copyFileSync } from 'node:fs';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [
    {
      name: 'leaflet-styles',
      closeBundle() {
        copyFileSync('node_modules/leaflet/dist/leaflet.css', 'assets/lib/leaflet/leaflet.css');
      },
    },
  ],
  build: {
    emptyOutDir: false,
    outDir: 'assets/lib/leaflet',
    lib: {
      entry: 'src/leaflet.ts',
      name: 'L',
      formats: ['iife'],
      fileName: () => 'leaflet.js',
    },
    rollupOptions: {
      output: {
        banner: `/*! Leaflet 2.0.0-beta.5 — plugin compatibility bundle\n${readFileSync('node_modules/leaflet/LICENSE', 'utf8')}\n*/`,
      },
    },
  },
});
