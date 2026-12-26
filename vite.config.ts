import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

const chemin = (relatif: string) => fileURLToPath(new URL(relatif, import.meta.url));

export default defineConfig({
  root: chemin('./frontend'),
  cacheDir: chemin('./node_modules/.vite'),
  plugins: [react()],
  build: {
    outDir: chemin('./public'),
    // public/ contient aussi index.php et .htaccess : ne jamais le vider.
    // Les anciens fichiers de assets/ sont supprimés par nettoyer-build.mjs.
    emptyOutDir: false,
  },
  server: {
    // Hôte virtuel WAMP ; API_URL=http://localhost:8000 avec « composer serveur ».
    proxy: {
      '/api': { target: process.env['API_URL'] ?? 'http://sysgesc.local', changeOrigin: true },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/tests/preparation.ts'],
    include: ['src/**/*.test.{ts,tsx}'],
  },
});
