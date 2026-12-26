import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import type { Plugin } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig } from 'vitest/config';
import type commun from './frontend/src/i18n/fr/commun.json';
import { LANGUE_PAR_DEFAUT, LANGUES } from './frontend/src/i18n/langue.ts';

const chemin = (relatif: string) => fileURLToPath(new URL(relatif, import.meta.url));

/** Un manifeste par langue, écrit à partir des catalogues : le nom de l'application est traduit (RG-93). */
function manifestes(): Plugin {
  const icone = (taille: number, purpose: string) => ({
    src: `/pwa/icone-${String(taille)}.png`,
    sizes: `${String(taille)}x${String(taille)}`,
    type: 'image/png',
    purpose,
  });

  return {
    name: 'manifestes',
    apply: 'build',
    generateBundle() {
      for (const langue of LANGUES) {
        const { application } = JSON.parse(
          readFileSync(chemin(`./frontend/src/i18n/${langue}/commun.json`), 'utf8'),
        ) as typeof commun;
        const manifeste = {
          id: '/',
          start_url: '/',
          scope: '/',
          lang: langue,
          name: application.nom,
          short_name: application.sigle,
          display: 'standalone',
          theme_color: '#0b5138',
          background_color: '#f4f5f3',
          icons: [icone(192, 'any'), icone(512, 'any'), icone(512, 'maskable')],
        };
        this.emitFile({
          type: 'asset',
          fileName: `pwa/${langue}.webmanifest`,
          source: JSON.stringify(manifeste),
        });
      }
    },
    transformIndexHtml: () => [
      // La langue est ensuite suivie par frontend/src/i18n/index.ts.
      { tag: 'link', attrs: { rel: 'manifest', href: `/pwa/${LANGUE_PAR_DEFAUT}.webmanifest` } },
    ],
  };
}

export default defineConfig({
  root: chemin('./frontend'),
  cacheDir: chemin('./node_modules/.vite'),
  plugins: [
    react(),
    manifestes(),
    VitePWA({
      manifest: false,
      injectRegister: false, // Fait par main.tsx.
      workbox: {
        globPatterns: ['index.html', 'assets/**/*.{js,css}', 'pwa/*'],
        // Les pages viennent du réseau, donc toujours à jour ; sans réseau, de la coque en cache.
        // Rien d'autre n'est mis en cache, surtout pas l'API : aucune donnée ne reste sur l'appareil.
        directoryIndex: null,
        navigateFallback: null,
        runtimeCaching: [
          {
            urlPattern: ({ request, url }) =>
              request.mode === 'navigate' && !/^\/api(\/|$)|\./.test(url.pathname),
            handler: 'NetworkOnly',
            options: { precacheFallback: { fallbackURL: 'index.html' } },
          },
        ],
        inlineWorkboxRuntime: true,
        sourcemap: false,
      },
    }),
  ],
  build: {
    outDir: chemin('./public'),
    // public/ contient aussi index.php et .htaccess : ne jamais le vider.
    // Les fichiers du build précédent sont supprimés par nettoyer-build.mjs.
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
