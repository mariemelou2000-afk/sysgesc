import { expect, test, type Page } from '@playwright/test';
import { depose, resumeDepose, session } from '../src/imports/jeu';
import { controler } from './controle';

const servir = (page: Page, reponses: Record<string, unknown>) =>
  page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, ...reponses }[new URL(route.request().url()).pathname] ?? {} }),
  );

test('imports : modèle et envoi', async ({ page }) => {
  await servir(page, { '/api/imports': [resumeDepose] });
  await page.goto('/imports');
  await expect(page.getByRole('link', { name: 'Etablissements-DESG.xlsx' })).toBeVisible();
  await controler(page, 'imports');
});

test('import : correspondance des colonnes', async ({ page }) => {
  await servir(page, { '/api/imports/4': depose });
  await page.goto('/imports/4');
  await expect(page.getByLabel('N° immatriculation')).toBeVisible();
  await controler(page, 'import-colonnes');
});
