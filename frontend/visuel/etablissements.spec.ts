import { expect, test, type Request } from '@playwright/test';
import { fiche, filtres, geographie, liste, options, session } from '../src/etablissements/jeu';
import { controler } from './controle';

test.beforeEach(async ({ page }) => {
  const reponses: Record<string, unknown> = {
    '/api/session': session,
    '/api/etablissements': fiche,
    '/api/etablissements/options': options,
    '/api/etablissements/filtres': filtres,
    '/api/etablissements/7': fiche,
    '/api/geographie': geographie,
  };
  const repondre = (requete: Request) => {
    const { pathname } = new URL(requete.url());
    // La même adresse liste (GET) et crée (POST).
    return pathname === '/api/etablissements' && requete.method() === 'GET' ? liste : (reponses[pathname] ?? {});
  };
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: repondre(route.request()) }),
  );
  // Les dates proposées par défaut ne doivent pas changer les captures.
  await page.clock.setFixedTime(new Date('2026-12-27T10:00:00Z'));
});

test('liste', async ({ page }) => {
  await page.goto('/etablissements');
  await expect(page.getByRole('link', { name: 'Exporter en CSV' })).toBeVisible();
  await controler(page, 'etablissements-liste');
  await page.getByRole('button', { name: 'Filtres' }).click();
  await expect(page.getByLabel('Sous-système')).toBeVisible();
  await controler(page, 'etablissements-filtres');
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

test('pièces jointes', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/pieces');
  await expect(page.getByLabel(/^Remplacer/)).toBeVisible();
  await controler(page, 'etablissement-pieces');
});

test('actes', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/actes');
  await expect(page.getByRole('group', { name: "Arrêté d'extension" })).toBeVisible();
  await controler(page, 'etablissement-actes');
});

test('fondateur', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/fondateur');
  await expect(page.getByLabel('Raison sociale')).toBeVisible();
  await controler(page, 'etablissement-fondateur');
});

test('chefs', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/chefs');
  await expect(page.getByRole('group', { name: 'Marthe Test' })).toBeVisible();
  await controler(page, 'etablissement-chefs');
});

test('statut', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/statut');
  await expect(page.getByLabel('Précisez la raison')).toHaveValue('Inondation');
  await controler(page, 'etablissement-statut');
});
