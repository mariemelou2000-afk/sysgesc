import { defineConfig, devices } from '@playwright/test';

/**
 * Contrôle du build réel (« npm run build » d'abord), servi par Symfony. L'adresse est localhost :
 * les navigateurs n'activent le service worker qu'en HTTPS ou sur localhost.
 */
export default defineConfig({
  testDir: './frontend/pwa',
  outputDir: './var/pwa',
  timeout: 20_000,
  workers: 1, // Le serveur intégré de PHP traite une requête à la fois.
  reporter: 'list',
  use: { ...devices['Pixel 7'], baseURL: 'http://localhost:4174', locale: 'fr-FR' },
  webServer: {
    command: 'php -S localhost:4174 -t public',
    url: 'http://localhost:4174/api/health',
    env: { APP_ENV: 'dev', XDEBUG_MODE: 'off' },
    reuseExistingServer: false,
  },
});
