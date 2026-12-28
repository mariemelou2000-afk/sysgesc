import { expect, test, type Page } from '@playwright/test';
import { controler } from './controle';

const debut = { etape: 'identification', contact: null as string | null, reference_requise: true, code_requis: true, demande_manuelle: true, defi: { sel: 'abc', bits: 4, secondes: 0 } };

async function preparer(page: Page, avancement: typeof debut) {
  const reponses: Record<string, unknown> = {
    '/api/session': { utilisateur: null, jeton_csrf: 'jeton' },
    '/api/inscription': avancement,
    '/api/inscription/compte': { etape: 'confirmation' },
  };
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
  );
}

test('inscription : identification refusée', async ({ page }) => {
  await preparer(page, debut);
  await page.route('**/api/inscription/identification', (route) =>
    route.fulfill({
      status: 422,
      json: { cle: 'inscription.refusee', message: 'Les informations ne correspondent pas à un établissement éligible. Vérifiez-les ou contactez votre direction.' },
    }),
  );
  await page.goto('/inscription');
  await controler(page, 'inscription-identification');
  await page.getByLabel("Matricule de l'établissement").fill('2FA1GSFJP00012026');
  await page.getByLabel("Nom de l'établissement").fill('Lycée de Mbalmayo');
  await page.getByLabel("Nom du chef d'établissement en poste").fill('Essai Jeanne');
  await page.getByLabel("Référence de l'arrêté d'ouverture").fill('N° 2');
  await page.getByRole('button', { name: 'Continuer' }).click();
  await expect(page.getByRole('alert')).toBeInViewport();
  await controler(page, 'inscription-refusee');
});

test('inscription : code, en anglais', async ({ page, context, baseURL }) => {
  await context.addCookies([{ name: 'langue', value: 'en', url: baseURL ?? '' }]);
  await preparer(page, { ...debut, etape: 'code', contact: 'm***@exemple.cm' });
  await page.goto('/inscription');
  await expect(page.getByText('m***@exemple.cm')).toBeVisible();
  await controler(page, 'inscription-code-en');
});

// Les textes anglais n'ont pas la même longueur : mêmes contrôles sur tout le parcours.
test.describe('en anglais', () => {
  test.beforeEach(async ({ context, baseURL }) => {
    await context.addCookies([{ name: 'langue', value: 'en', url: baseURL ?? '' }]);
  });

  test('inscription : identification refusée', async ({ page }) => {
    await preparer(page, debut);
    await page.route('**/api/inscription/identification', (route) =>
      route.fulfill({
        status: 422,
        json: { cle: 'inscription.refusee', message: 'The information does not match an eligible school. Check it or contact your directorate.' },
      }),
    );
    await page.goto('/inscription');
    await page.getByLabel('School registration number').fill('2FA1GSFJP00012026');
    await page.getByLabel('Name of the school').fill('Lycée de Mbalmayo');
    await page.getByLabel('Name of the current head of school').fill('Essai Jeanne');
    await page.getByLabel('Reference of the opening order').fill('N° 2');
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page.getByRole('alert')).toBeInViewport();
    await controler(page, 'inscription-refusee-en');
  });

  test('inscription : compte puis confirmation', async ({ page }) => {
    await preparer(page, { ...debut, etape: 'compte' });
    await page.goto('/inscription');
    await controler(page, 'inscription-compte-en');
    await page.getByLabel('Your surname').fill('Essai');
    await page.getByLabel('Email address').fill('principal@exemple.cm');
    await page.getByLabel('Your phone number').fill('699 00 11 22');
    await page.getByLabel('Password', { exact: true }).fill('Okola-Lycee-2026!');
    await page.getByLabel('Confirm password').fill('Okola-Lycee-2026!');
    await page.getByLabel('I accept the terms of use').check();
    await page.getByRole('button', { name: 'Create the account' }).click();
    await expect(page.getByText('principal@exemple.cm')).toBeVisible();
    await controler(page, 'inscription-confirmation-en');
  });

  test('inscription : activation, conditions et demande manuelle', async ({ page }) => {
    await preparer(page, debut);
    await page.goto('/inscription/confirmer#jeton');
    await controler(page, 'inscription-activation-en');
    await page.goto('/inscription/conditions');
    await controler(page, 'inscription-conditions-en');
    await page.goto('/inscription/demande');
    await expect(page.getByLabel('Supporting document')).toBeAttached();
    await controler(page, 'demande-manuelle-en');
  });
});

test('inscription : compte puis confirmation', async ({ page }) => {
  await preparer(page, { ...debut, etape: 'compte' });
  await page.goto('/inscription');
  await controler(page, 'inscription-compte');
  await page.getByLabel('Votre nom').fill('Essai');
  await page.getByLabel('Adresse électronique').fill('principal@exemple.cm');
  await page.getByLabel('Votre téléphone').fill('699 00 11 22');
  await page.getByLabel('Mot de passe', { exact: true }).fill('Okola-Lycee-2026!');
  await page.getByLabel('Confirmer le mot de passe').fill('Okola-Lycee-2026!');
  await page.getByLabel("J'accepte les conditions d'utilisation").check();
  await page.getByRole('button', { name: 'Créer le compte' }).click();
  await expect(page.getByText('principal@exemple.cm')).toBeVisible();
  await controler(page, 'inscription-confirmation');
});

test('inscription : activation et conditions', async ({ page }) => {
  await preparer(page, debut);
  await page.goto('/inscription/confirmer#jeton');
  await controler(page, 'inscription-activation');
  await page.goto('/inscription/conditions');
  await controler(page, 'inscription-conditions');
});

test('demande manuelle et activation', async ({ page }) => {
  await preparer(page, debut);
  await page.goto('/inscription/demande');
  await expect(page.getByLabel('Justificatif')).toBeAttached();
  await controler(page, 'demande-manuelle');
  await page.getByLabel('Justificatif').setInputFiles({ name: 'nomination.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF') });
  await page.getByText('Fichier choisi : nomination.pdf').scrollIntoViewIfNeeded();
  await controler(page, 'demande-manuelle-justificatif');
  await page.getByLabel("Matricule de l'établissement").fill('2FA1GSFJP00012026');
  await page.getByLabel("Nom de l'établissement").fill('Lycée de Mbalmayo');
  await page.getByLabel("Nom du chef d'établissement en poste").fill('Essai Jeanne');
  await page.getByLabel('Votre nom').fill('Essai');
  await page.getByLabel('Adresse électronique').fill('principal@exemple.cm');
  await page.getByLabel('Votre téléphone').fill('699 00 11 22');
  await page.getByLabel("J'accepte les conditions d'utilisation").check();
  const envoi = page.waitForRequest('**/api/inscription/demande');
  await page.getByRole('button', { name: 'Envoyer la demande' }).click();
  expect((await envoi).postDataBuffer()?.toString()).toContain('filename="nomination.pdf"');
  await expect(page.getByText('principal@exemple.cm')).toBeVisible();
  await controler(page, 'demande-manuelle-envoyee');
  await page.goto('/inscription/activer#jeton');
  await controler(page, 'demande-activation');
});
