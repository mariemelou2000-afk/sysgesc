import { expect, test } from '@playwright/test';
import { controler } from './controle';

const desg = { id: 1, code: 'DESG', libelle: "Direction de l'enseignement secondaire général" };
const den = { id: 3, code: 'DEN', libelle: "Direction de l'enseignement normal" };
const eniet = { id: 8, code: 'NORMAL_TECHNIQUE', libelle: 'Normal technique (ENIET)' };
const compte = (id: number, prenom: string, nom: string, autres = {}) => ({
  id, email: `${prenom.toLowerCase()}.${nom.toLowerCase()}@minesec.test`, nom, prenom, telephone: '+237 600 00 00 00', langue: 'fr',
  role: 'RESPONSABLE', peut_deleguer: true, peut_gerer_referentiels: false, unite: null,
  perimetres: [
    { direction: desg, secteur: 'PRIVE', branche: null, global_lecture: false },
    { direction: den, secteur: 'PUBLIC', branche: eniet, global_lecture: false },
  ],
  etat: 'ACTIF', motif_suspension: null, cree_par: 'admin@minesec.test',
  cree_le: '2026-12-27T10:00:00+00:00', derniere_connexion_le: '2026-12-27T12:00:00+00:00', provisoire_expire_le: null,
  droits: { modifier: true, changer_adresse: true, suspendre: true, provisoire: true, retablir: true }, ...autres,
});
const comptes = [
  compte(7, 'Personne', 'Essai'),
  compte(8, 'Autre', 'Exemple', { role: 'CONSULTATION', etat: 'SUSPENDU', motif_suspension: 'Congé', perimetres: [{ direction: null, secteur: null, branche: null, global_lecture: true }] }),
  compte(9, 'Troisieme', 'Modele', { role: 'DIRECTEUR', derniere_connexion_le: null, provisoire_expire_le: null, perimetres: [{ direction: den, secteur: null, branche: null, global_lecture: false }] }),
];

test.beforeEach(async ({ page }) => {
  const reponses: Record<string, unknown> = {
    '/api/session': { utilisateur: { email: 'admin@minesec.test', role: 'SUPER_ADMIN', langue: 'fr', permissions: ['utilisateur.deleguer', 'referentiel.gerer'] }, jeton_csrf: 'jeton' },
    '/api/admin/utilisateurs': { utilisateurs: comptes, total: 28, page: 1, pages: 2 },
    '/api/admin/utilisateurs/7': comptes[0],
    '/api/admin/utilisateurs/options': {
      roles: ['DIRECTEUR', 'RESPONSABLE', 'AGENT', 'CONSULTATION'], global_lecture: true, peut_habiliter: true, limites: null,
      secteurs: [{ code: 'PUBLIC', libelle: 'Public' }, { code: 'PRIVE', libelle: 'Privé' }],
      directions: [desg, den], branches: [{ ...eniet, direction: 3 }], unites: [],
    },
  };
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
  );
});

test('liste des comptes', async ({ page }) => {
  await page.goto('/utilisateurs');
  await expect(page.getByRole('row')).toHaveCount(4);
  await controler(page, 'comptes-liste');
});

test('fiche et suspension', async ({ page }) => {
  await page.goto('/utilisateurs/7');
  await expect(page.getByRole('group', { name: 'Périmètre 2' }).getByLabel('Branche')).toHaveValue('8');
  await controler(page, 'comptes-fiche');
  await page.getByRole('button', { name: 'Suspendre le compte' }).click();
  await controler(page, 'comptes-suspendre');
});

test('nouveau compte, seconde étape', async ({ page }) => {
  await page.goto('/utilisateurs/nouveau');
  await page.getByLabel('Nom', { exact: true }).fill('Essai');
  await page.getByLabel('Adresse électronique').fill('essai@minesec.test');
  await page.getByRole('button', { name: 'Enregistrer et continuer' }).click();
  await page.getByLabel('Rôle').selectOption('RESPONSABLE');
  await page.getByLabel('Direction', { exact: true }).selectOption('3');
  await controler(page, 'comptes-nouveau');
});

test('mot de passe provisoire donné', async ({ page }) => {
  const provisoire = { ...comptes[0], derniere_connexion_le: null, provisoire_expire_le: '2026-12-31T10:00:00+00:00' };
  await page.route('**/api/admin/utilisateurs/7/mot-de-passe-provisoire', (route) =>
    route.fulfill({ json: { ...provisoire, mot_de_passe_provisoire: 'k7mp-w3xd-h9ra' } }),
  );
  await page.goto('/utilisateurs/7');
  await page.getByRole('button', { name: 'Donner un mot de passe provisoire' }).click();
  await page.getByRole('button', { name: 'Confirmer' }).click();
  await expect(page.getByText('k7mp-w3xd-h9ra')).toBeInViewport();
  await controler(page, 'comptes-provisoire');
});

test('mot de passe provisoire à changer, en anglais', async ({ page }) => {
  await page.route('**/api/session', (route) =>
    route.fulfill({ json: { utilisateur: { email: 'essai@minesec.test', role: 'AGENT', langue: 'en', permissions: [], mot_de_passe_a_changer: true }, jeton_csrf: 'jeton' } }),
  );
  await page.goto('/');
  await expect(page.getByLabel('New password', { exact: true })).toBeVisible();
  await controler(page, 'comptes-provisoire-a-changer-en');
});
