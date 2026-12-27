import { expect, test } from '@playwright/test';
import { session } from '../src/etablissements/jeu';
import { apercuCorrection } from '../src/immatriculation/jeu';
import { controler } from './controle';

test('correction du matricule', async ({ page }) => {
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, '/api/etablissements/7/matricule': apercuCorrection }[new URL(route.request().url()).pathname] ?? {} }),
  );
  await page.goto('/etablissements/7/matricule');
  await expect(page.getByLabel('Motif de la correction')).toBeVisible();
  await controler(page, 'matricule-correction');
});
