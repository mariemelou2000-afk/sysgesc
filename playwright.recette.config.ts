import { defineConfig, devices } from '@playwright/test';

/** Parcours complets sur téléphone simulé (US-082, US-084) : build réel, vrai serveur, base à part. « npm run build » d'abord. */
export default defineConfig({
  testDir: './frontend/recette',
  outputDir: './var/recette',
  timeout: 120_000,
  expect: { timeout: 15_000 },
  workers: 1, // Une seule base, et un serveur PHP qui traite une requête à la fois.
  reporter: 'list',
  use: {
    ...devices['Pixel 7'],
    viewport: { width: 360, height: 740 },
    baseURL: 'http://localhost:4175',
    locale: 'fr-FR',
    geolocation: { latitude: 4.1501, longitude: 11.3502 },
    permissions: ['geolocation'],
    actionTimeout: 15_000,
    trace: 'retain-on-failure',
  },
  webServer: {
    command: 'node frontend/recette/serveur.mjs',
    url: 'http://localhost:4175/api/health',
    timeout: 90_000,
    reuseExistingServer: false,
  },
});
