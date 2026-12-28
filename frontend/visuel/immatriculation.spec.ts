import { expect, test } from '@playwright/test';
import { carte, session } from '../src/etablissements/jeu';
import { apercuCorrection, apercuImporte, aValider } from '../src/immatriculation/jeu';
import { controler } from './controle';

test('correction du matricule', async ({ page }) => {
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, '/api/etablissements/7/matricule': apercuCorrection }[new URL(route.request().url()).pathname] ?? {} }),
  );
  await page.goto('/etablissements/7/matricule');
  await expect(page.getByLabel('Motif de la correction')).toBeVisible();
  await controler(page, 'matricule-correction');
});

test('validation du dossier', async ({ page }) => {
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, '/api/etablissements/7': aValider, '/api/carte': carte }[new URL(route.request().url()).pathname] ?? {} }),
  );
  await page.goto('/etablissements/7');
  await expect(page.getByRole('button', { name: 'Valider' })).toBeVisible();
  await controler(page, 'dossier-a-valider');
  await page.getByRole('button', { name: 'Valider' }).click();
  await expect(page.getByLabel("Année d'ouverture codée")).toBeVisible();
  await controler(page, 'dossier-validation');
});

test('correction d’un matricule importé', async ({ page }) => {
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, '/api/etablissements/7/matricule': apercuImporte }[new URL(route.request().url()).pathname] ?? {} }),
  );
  await page.goto('/etablissements/7/matricule');
  await expect(page.getByLabel('Matricule du document')).toBeVisible();
  await controler(page, 'matricule-saisie');
});
