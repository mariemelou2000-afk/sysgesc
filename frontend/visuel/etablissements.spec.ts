import { expect, test } from '@playwright/test';
import { fiche, geographie, options, session } from '../src/etablissements/jeu';
import { controler } from './controle';

test.beforeEach(async ({ page }) => {
  const reponses: Record<string, unknown> = {
    '/api/session': session,
    '/api/etablissements': fiche,
    '/api/etablissements/options': options,
    '/api/etablissements/7': fiche,
    '/api/geographie': geographie,
  };
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
  );
  // Les dates proposées par défaut ne doivent pas changer les captures.
  await page.clock.setFixedTime(new Date('2026-12-27T10:00:00Z'));
});

test('fiche en lecture', async ({ page }) => {
  await page.goto('/etablissements/7');
  await expect(page.getByRole('heading', { name: 'Lycée de Test' })).toBeVisible();
  await controler(page, 'etablissement-fiche');
});

test('création, identité', async ({ page }) => {
  await page.goto('/etablissements/nouveau');
  await page.getByLabel('Direction').selectOption('2');
  await page.getByLabel("Type d'enseignement").selectOption('13');
  await page.getByLabel('Statut').selectOption('32');
  await controler(page, 'etablissement-nouveau');
});

test('localisation, recherche', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/localisation');
  await page.getByLabel('Trouver un arrondissement').fill('yaounde');
  await expect(page.getByText('Arrondissements trouvés : 2')).toBeVisible();
  await controler(page, 'etablissement-localisation');
});

test('modification du profil', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/profil');
  await expect(page.getByLabel('Sous-système')).toHaveValue('51');
  await controler(page, 'etablissement-profil');
});
