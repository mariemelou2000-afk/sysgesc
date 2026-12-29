import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import type { Plugin, Rolldown } from 'vite';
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

/** Écrans ouverts par un lien reçu ou un QR code, donc souvent sur un téléphone et sans rien en mémoire. */
const ECRANS_DIRECTS = { '/verifier/': 'Verification.tsx', '/inscription': 'Inscription.tsx' };

/** Pendant le chargement de React : le nom de l'application, et déjà le code de l'écran demandé (docs/10 §4.2). */
function ouverture(): Plugin {
  const nom = (langue: string) =>
    (JSON.parse(readFileSync(chemin(`./frontend/src/i18n/${langue}/commun.json`), 'utf8')) as typeof commun).application.nom;

  return {
    name: 'ouverture',
    apply: 'build',
    transformIndexHtml: {
      order: 'post',
      handler(html, { bundle = {} }) {
        const morceaux = Object.values(bundle).filter((m) => m.type === 'chunk');
        const initiaux = new Set(morceaux.filter((m) => m.isEntry).flatMap((m) => [m.fileName, ...m.imports]));
        const adresses = Object.entries(ECRANS_DIRECTS).map(([debut, fichier]) => {
          const ecran = morceaux.find((m) => m.facadeModuleId?.endsWith(`/${fichier}`));
          if (!ecran) {
            throw new Error(`Écran absent du build : ${fichier}`);
          }
          return [debut, [ecran.fileName, ...ecran.imports].filter((f) => !initiaux.has(f)).map((f) => `/${f}`)];
        });
        // Un fichier à part : la politique de sécurité interdit le code écrit dans la page.
        const source = `for(const[d,f]of ${JSON.stringify(adresses)})if(location.pathname.startsWith(d))for(const a of f){const l=document.createElement("link");l.rel="modulepreload";l.href=a;document.head.append(l)}`;
        const fichier = `assets/ouverture-${createHash('sha256').update(source).digest('hex').slice(0, 8)}.js`;
        (this as unknown as Rolldown.PluginContext).emitFile({ type: 'asset', fileName: fichier, source });
        const textes = LANGUES.map((langue) => `<p lang="${langue}">${nom(langue)}</p>`).join('');
        return {
          html: html.replace('<div id="racine"></div>', `<div id="racine"><div class="ouverture">${textes}</div></div>`),
          tags: [{ tag: 'script', attrs: { src: `/${fichier}`, async: true }, injectTo: 'head-prepend' }],
        };
      },
    },
  };
}

export default defineConfig({
  root: chemin('./frontend'),
  cacheDir: chemin('./node_modules/.vite'),
  plugins: [
    react(),
    manifestes(),
    ouverture(),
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
