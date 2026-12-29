import { expect, test, type Page } from '@playwright/test';
import { geographie, options } from '../src/etablissements/jeu';
import { extension, extensions, session } from '../src/extensions/jeu';
import { controler } from './controle';

async function ouvrir(page: Page, adresse: string) {
  const reponses: Record<string, unknown> = {
    '/api/session': session,
    '/api/extensions-techniques': extensions,
    '/api/extensions-techniques/501': extension,
    '/api/extensions-techniques/502': { ...extension, id: 502, obstacles: ["Vous avez saisi cette extension : une autre personne doit l'appliquer."] },
    '/api/etablissements/options': options,
    '/api/geographie': geographie,
  };
  await page.route((lue) => lue.pathname.startsWith('/api/'), (route) => route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }));
  await page.clock.setFixedTime(new Date('2026-12-27T10:00:00Z'));
  await page.goto(adresse);
}

test('extensions techniques en attente', async ({ page }) => {
  await ouvrir(page, '/extensions-techniques');
  await expect(page.getByRole('link', { name: 'Lycée général de Test' })).toBeVisible();
  await controler(page, 'extensions-techniques');
});

test('recherche ciblée', async ({ page }) => {
  await ouvrir(page, '/extensions-techniques/recherche');
  await page.route('**/api/extensions-techniques/recherche', (route) => route.fulfill({ json: { resultats: [extension.etablissement], restantes: 99 } }));
  await expect(page.getByLabel('Arrondissement', { exact: true })).toBeVisible();
  await controler(page, 'extensions-recherche');
  await page.getByLabel('Matricule', { exact: true }).fill('2FA1GSFJP14526126');
  await page.getByRole('button', { name: 'Rechercher ce matricule' }).click();
  await page.getByRole('link', { name: 'Enregistrer une extension technique' }).scrollIntoViewIfNeeded();
  await controler(page, 'extensions-recherche-resultat');
  await page.getByRole('link', { name: 'Enregistrer une extension technique' }).click();
  await expect(page.getByLabel("Référence de l'arrêté")).toBeVisible();
  await controler(page, 'extension-technique-pour');
});

test('enregistrer une extension technique', async ({ page }) => {
  await ouvrir(page, '/extensions-techniques/nouvelle');
  await expect(page.getByLabel("Référence de l'arrêté")).toBeVisible();
  await controler(page, 'extension-technique-nouvelle');
});

test('extension technique à appliquer', async ({ page }) => {
  await ouvrir(page, '/extensions-techniques/501');
  await page.getByRole('button', { name: "Appliquer l'extension" }).click();
  await expect(page.getByRole('button', { name: 'Appliquer définitivement' })).toBeVisible();
  await controler(page, 'extension-technique-appliquer');
});

test('extension technique bloquée', async ({ page }) => {
  await ouvrir(page, '/extensions-techniques/502');
  await expect(page.getByRole('button', { name: 'Retirer' })).toBeVisible();
  await page.evaluate(() => { window.scrollTo(0, document.body.scrollHeight); });
  await controler(page, 'extension-technique-bloquee');
});
