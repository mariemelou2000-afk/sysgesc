import { defineConfig } from '@playwright/test';

const PORT = 4173;
const ecran = (largeur: number, hauteur: number, tactile: boolean) => ({
  name: String(largeur),
  use: { viewport: { width: largeur, height: hauteur }, hasTouch: tactile, isMobile: tactile },
});

/** Contrôle des écrans dans un vrai navigateur ; l'API est simulée par les tests. */
export default defineConfig({
  testDir: './frontend/visuel',
  outputDir: './var/visuel',
  snapshotPathTemplate: '{testDir}/captures/{arg}-{projectName}{ext}',
  fullyParallel: true,
  forbidOnly: true,
  // Une capture absente est un échec : elle se crée volontairement, avec --update-snapshots.
  updateSnapshots: 'none',
  workers: 4,
  timeout: 20_000,
  reporter: 'list',
  use: { baseURL: `http://localhost:${String(PORT)}`, locale: 'fr-FR', timezoneId: 'Africa/Douala' },
  projects: [ecran(320, 640, true), ecran(360, 740, true), ecran(768, 1024, true), ecran(1280, 800, false)],
  webServer: {
    command: `npx vite --port ${String(PORT)} --strictPort`,
    url: `http://localhost:${String(PORT)}`,
    reuseExistingServer: false,
  },
});
