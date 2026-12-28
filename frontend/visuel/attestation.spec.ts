import { expect, test, type Page } from '@playwright/test';
import { avecAttestation, gabarits, remise, sansAttestation, verification } from '../src/attestation/jeu';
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

test("suivi de l'attestation", async ({ page }) => {
  await servir(page, { '/api/etablissements/7/attestations': { ...avecAttestation, droits: { generer: false }, attestations: [remise] } });
  await page.goto('/etablissements/7/attestation');
  const annuler = page.getByRole('button', { name: "Annuler l'attestation" });
  await annuler.scrollIntoViewIfNeeded();
  await controler(page, 'attestation-suivi');
  await annuler.click();
  await expect(page.getByLabel("Motif de l'annulation")).toBeVisible();
  await controler(page, 'attestation-annulation');
});

for (const [nom, etat] of [['valide', 'CONFORME'], ['annulee', 'ANNULEE'], ['non-signee', 'NON_SIGNEE'], ['modifiee', 'DONNEES_MODIFIEES']] as const) {
  test(`vérification publique, attestation ${nom}`, async ({ page }) => {
    await servir(page, { '/api/session': { utilisateur: null, jeton_csrf: 'jeton' }, '/api/verifier/abc': { ...verification, etat } });
    await page.goto('/verifier/abc');
    await expect(page.getByText(verification.matricule)).toBeVisible();
    await controler(page, `verification-${nom}`);
  });
}

test('vérification publique, jeton inconnu', async ({ page }) => {
  await servir(page, { '/api/session': { utilisateur: null, jeton_csrf: 'jeton' } });
  await page.route('**/api/verifier/abc', (route) => route.fulfill({ status: 404, json: { cle: 'erreur.introuvable', message: 'x' } }));
  await page.goto('/verifier/abc');
  await expect(page.getByText('Aucune attestation ne correspond à cette adresse.')).toBeVisible();
  await controler(page, 'verification-inconnue');
});
