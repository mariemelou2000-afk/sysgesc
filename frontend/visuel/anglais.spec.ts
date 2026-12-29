import { expect, test, type Page } from '@playwright/test';
import { avecAttestation, remise, sansAttestation, verification } from '../src/attestation/jeu';
import { carte, geographie, session } from '../src/etablissements/jeu';
import { extension, extensions, session as sessionDestp } from '../src/extensions/jeu';
import { apercuCorrection, aValider } from '../src/immatriculation/jeu';
import { controler } from './controle';

// Les textes anglais n'ont pas la même longueur : mêmes contrôles sur les écrans de l'immatriculation.
// Les données restent en français : elles viennent du serveur, simulé ici.
test.use({ locale: 'en-GB' });
// Une fois connecté, la langue du compte l'emporte sur celle du navigateur.
const anglophone = { ...session, utilisateur: { ...session.utilisateur, langue: 'en' } };

const servir = (page: Page, reponses: Record<string, unknown>) =>
  page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: { '/api/session': anglophone, ...reponses }[new URL(route.request().url()).pathname] ?? {} }),
  );

test('validation du dossier en anglais', async ({ page }) => {
  await servir(page, { '/api/etablissements/7': aValider, '/api/carte': carte });
  await page.goto('/etablissements/7');
  await page.getByRole('button', { name: 'Approve' }).click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await controler(page, 'dossier-validation-en');
});

test('correction du matricule en anglais', async ({ page }) => {
  await servir(page, { '/api/etablissements/7/matricule': apercuCorrection });
  await page.goto('/etablissements/7/matricule');
  await expect(page.getByLabel('Reason for the correction')).toBeVisible();
  await controler(page, 'matricule-correction-en');
});

test('première attestation en anglais', async ({ page }) => {
  await servir(page, { '/api/etablissements/7/attestations': sansAttestation });
  await page.goto('/etablissements/7/attestation');
  await expect(page.getByLabel('Certificate number')).toBeVisible();
  await controler(page, 'attestation-premiere-en');
});

test("suivi de l'attestation en anglais", async ({ page }) => {
  await servir(page, { '/api/etablissements/7/attestations': { ...avecAttestation, droits: { generer: false }, attestations: [remise] } });
  await page.goto('/etablissements/7/attestation');
  await page.getByRole('button', { name: 'Cancel the certificate' }).scrollIntoViewIfNeeded();
  await controler(page, 'attestation-suivi-en');
});

for (const [nom, etat] of [['valide', 'CONFORME'], ['non-signee', 'NON_SIGNEE']] as const) {
  test(`vérification publique en anglais, attestation ${nom}`, async ({ page }) => {
    await servir(page, { '/api/session': { utilisateur: null, jeton_csrf: 'jeton' }, '/api/verifier/abc': { ...verification, etat } });
    await page.goto('/verifier/abc');
    await expect(page.getByRole('heading', { name: 'Certificate verification' })).toBeVisible();
    await expect(page.getByText(verification.matricule)).toBeVisible();
    await controler(page, `verification-${nom}-en`);
  });
}

test('extensions techniques en anglais', async ({ page }) => {
  await servir(page, {
    '/api/session': { ...sessionDestp, utilisateur: { ...sessionDestp.utilisateur, langue: 'en' } },
    '/api/extensions-techniques': extensions, '/api/extensions-techniques/501': extension, '/api/geographie': geographie,
  });
  await page.goto('/extensions-techniques');
  await expect(page.getByRole('link', { name: extension.etablissement.nom })).toBeVisible();
  await controler(page, 'extensions-techniques-en');
  await page.goto('/extensions-techniques/recherche');
  await expect(page.getByLabel('Subdivision', { exact: true })).toBeVisible();
  await controler(page, 'extensions-recherche-en');
  await page.goto('/extensions-techniques/nouvelle');
  await expect(page.getByLabel('Order reference')).toBeVisible();
  await controler(page, 'extension-technique-nouvelle-en');
  await page.goto('/extensions-techniques/501');
  await page.getByRole('button', { name: 'Apply the extension' }).click();
  await expect(page.getByRole('button', { name: 'Apply permanently' })).toBeVisible();
  await controler(page, 'extension-technique-appliquer-en');
});
