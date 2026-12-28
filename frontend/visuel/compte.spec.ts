import { expect, test, type Page } from '@playwright/test';
import { compteActif, etatCompte } from '../src/comptes/jeu';
import { session } from '../src/etablissements/jeu';
import { controler } from './controle';

const servir = (page: Page, etat: unknown, langue = 'fr') =>
  page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': { ...session, utilisateur: { ...session.utilisateur, langue } }, '/api/etablissements/7/compte': etat }[new URL(route.request().url()).pathname] ?? {} }),
  );

test("compte d'un établissement", async ({ page }) => {
  await servir(page, etatCompte);
  await page.goto('/etablissements/7/compte');
  await expect(page.getByText('principal@exemple.cm')).toBeVisible();
  await controler(page, 'compte-actif');
  await page.getByRole('button', { name: 'Réinitialiser le compte' }).click();
  await expect(page.getByText(/devra s'inscrire de nouveau/)).toBeVisible();
  await controler(page, 'compte-reinitialiser');
});

test("compte d'un établissement suspendu, en anglais", async ({ page }) => {
  await servir(page, { ...etatCompte, eligible: false, compte: { ...compteActif, etat: 'SUSPENDU', motif_suspension: 'Chef contesté' } }, 'en');
  await page.goto('/etablissements/7/compte');
  await expect(page.getByText('Chef contesté')).toBeVisible();
  await controler(page, 'compte-suspendu-en');
});
