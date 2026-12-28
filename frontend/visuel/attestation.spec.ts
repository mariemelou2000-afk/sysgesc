import { expect, test, type Page } from '@playwright/test';
import { avecAttestation, gabarits, sansAttestation } from '../src/attestation/jeu';
import { session } from '../src/etablissements/jeu';
import { controler } from './controle';

const servir = (page: Page, reponses: Record<string, unknown>) =>
  page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': session, ...reponses }[new URL(route.request().url()).pathname] ?? {} }),
  );

test('attestation à générer', async ({ page }) => {
  await servir(page, { '/api/etablissements/7/attestations': sansAttestation });
  await page.goto('/etablissements/7/attestation');
  await expect(page.getByLabel("Numéro de l'attestation")).toBeVisible();
  await controler(page, 'attestation-premiere');
});

test('attestation générée', async ({ page }) => {
  await servir(page, { '/api/etablissements/7/attestations': avecAttestation });
  await page.goto('/etablissements/7/attestation');
  await expect(page.getByRole('link', { name: 'Télécharger la version 2 (.docx)' })).toBeVisible();
  await controler(page, 'attestation-generee');
});

test("modèles d'attestation", async ({ page }) => {
  await servir(page, { '/api/admin/gabarits': gabarits });
  await page.goto('/administration/gabarits');
  await expect(page.getByRole('heading', { name: 'Balises' })).toBeVisible();
  await controler(page, 'gabarits');
});
