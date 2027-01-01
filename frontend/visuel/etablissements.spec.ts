import { expect, test, type Request } from '@playwright/test';
import { avecFiltres, carte, catalogue, categoriesMedias, classesProposees, completude, colonnes, couverture, enregistres, equipementsProposes, exportsDemandes, reponseCarte, fiche, geographie, liste, matrice, options, session, trajet } from '../src/etablissements/jeu';
import { avecProximite, optionsProximite, proximite, verificationDossier } from '../src/proximite/jeu';
import type { Acte, Fiche } from '../src/etablissements/api';
import { controler } from './controle';

test.beforeEach(async ({ page }) => {
  const reponses: Record<string, unknown> = {
    '/api/session': session,
    '/api/etablissements': fiche,
    '/api/etablissements/options': options,
    '/api/filtres/catalogue': catalogue,
    '/api/etablissements/colonnes': colonnes,
    '/api/etablissements/recherche': liste,
    '/api/etablissements/7': fiche,
    '/api/etablissements/7/classes': classesProposees,
    '/api/etablissements/7/equipements': equipementsProposes,
    '/api/etablissements/7/medias': categoriesMedias,
    '/api/geographie': geographie,
    '/api/carte': carte,
    '/api/distances': trajet,
    '/api/distances/matrice': matrice,
    '/api/etablissements/carte': reponseCarte,
  };
  const repondre = (requete: Request) => reponses[new URL(requete.url()).pathname] ?? {};
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: repondre(route.request()) }),
  );
  await page.route(/\/medias\/\d+\/(miniature|fichier)$/, (route) =>
    route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="480" height="320"><path fill="#c9d8e6" d="M0 0h480v320H0z"/><path fill="#7c98b3" d="M60 260l120-140 90 100 60-60 90 100z"/></svg>' }),
  );
  // Fond de carte simulé : aucun essai ne sort de la machine.
  await page.route('https://tuiles.test/**', (route) =>
    route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><path fill="#e8efe6" stroke="#9db39f" d="M0 0h256v256H0z"/></svg>' }),
  );
  // Les dates proposées par défaut ne doivent pas changer les captures.
  await page.clock.setFixedTime(new Date('2026-12-27T10:00:00Z'));
});

test('liste', async ({ page }) => {
  await page.goto('/etablissements');
  await expect(page.getByLabel('Trier par')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Lycée de Test' })).toBeVisible();
  await controler(page, 'etablissements-liste');
  await page.getByRole('button', { name: 'Filtres' }).click();
  await expect(page.getByLabel('Ajouter un filtre')).toBeVisible();
  await controler(page, 'etablissements-filtres');
});

test('filtres remplis, combinaison et sélection', async ({ page }) => {
  const filtre = { groupe: 'ET', elements: [
    { champ: 'ORDRE', operateur: 'parmi', valeur: ['PRIVE_LAIC'] }, { champ: 'DATE_OUVERTURE', operateur: 'entre', valeur: { de: '2010-01-01', a: '2020-12-31' } },
    { groupe: 'OU', elements: [{ champ: 'LOCAL_INFIRMERIE', operateur: 'oui' }, { champ: 'COMMODITE_AIRE_JEU', operateur: 'vide' }] },
  ] };
  await page.goto(`/etablissements#${new URLSearchParams({ f: JSON.stringify(filtre) }).toString()}`);
  await page.getByRole('checkbox', { name: 'Sélectionner Lycée de Test' }).check();
  await expect(page.getByText('Établissements sélectionnés : 1')).toBeVisible();
  await controler(page, 'etablissements-selection');
  await page.getByRole('button', { name: 'Filtres (3)' }).click();
  await expect(page.getByRole('group', { name: 'Groupe' })).toBeVisible();
  await controler(page, 'etablissements-combinaison');
  await page.getByRole('button', { name: 'Fermer' }).click();
  await page.getByRole('button', { name: 'Colonnes' }).click();
  await controler(page, 'etablissements-colonnes');
});

test('fiche en lecture', async ({ page }) => {
  await page.goto('/etablissements/7');
  await expect(page.getByRole('heading', { name: 'Lycée de Test' })).toBeVisible();
  await controler(page, 'etablissement-fiche');
  await page.getByRole('button', { name: 'Supprimer la fiche' }).click();
  await controler(page, 'etablissement-suppression');
});

test('fiche avec couverture', async ({ page }) => {
  await page.route('**/api/etablissements/7', (route) => route.fulfill({ json: { ...fiche, medias: [couverture, ...fiche.medias] } }));
  await page.goto('/etablissements/7');
  const photo = page.getByRole('img', { name: 'Photo de couverture de Lycée de Test' });
  await expect(photo).toBeVisible();
  // D'un bord à l'autre de l'écran, le logo dans son coin inférieur gauche.
  const cadre = await photo.boundingBox();
  const logo = await page.getByRole('img', { name: 'Logo de Lycée de Test' }).boundingBox();
  const largeur = await page.evaluate(() => document.documentElement.clientWidth);
  expect(cadre).toMatchObject({ x: 0, width: largeur });
  expect(cadre && logo && logo.x < 40 && logo.y > cadre.y && logo.y + logo.height < cadre.y + cadre.height && logo.y + logo.height > cadre.y + cadre.height - 40).toBe(true);
  await controler(page, 'etablissement-fiche-couverture');
});

test('complétude du profil', async ({ page }) => {
  await page.route('**/api/etablissements/7', (route) =>
    route.fulfill({ json: { ...fiche, matricule: '2FA1GSFJP14526126', statut_dossier: 'VALIDE', completude } }),
  );
  await page.goto('/etablissements/7');
  await page.getByRole('heading', { name: 'Profil', exact: true }).evaluate((element) => {
    element.scrollIntoView();
  });
  await controler(page, 'etablissement-fiche-completude');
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

test('photos', async ({ page }) => {
  await page.goto('/etablissements/7');
  await page.getByRole('heading', { name: 'Logo et photos' }).scrollIntoViewIfNeeded();
  await page.getByRole('button', { name: 'Rejeter' }).last().scrollIntoViewIfNeeded();
  await controler(page, 'etablissement-fiche-photos');
  await page.goto('/etablissements/7/modifier/medias');
  await expect(page.getByLabel('Légende')).toHaveCount(4);
  await page.getByRole('button', { name: 'Supprimer : Cour' }).click();
  await controler(page, 'etablissement-medias');
});

test('modification du profil', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/profil');
  await expect(page.getByLabel('Sous-système')).toHaveValue('51');
  await controler(page, 'etablissement-profil');
});

test('classes ouvertes', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/classes');
  await page.getByText('4ème').click();
  await page.getByText('1ère année').click();
  await expect(page.getByLabel('HOT — Hôtellerie')).toBeVisible();
  await controler(page, 'etablissement-classes');
});

test('équipements et locaux', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/equipements');
  await page.getByLabel('Autres (à préciser)').check();
  await expect(page.getByLabel(/^Précisez/)).toBeVisible();
  await controler(page, 'etablissement-equipements');
  await page.getByLabel('Nombre : Atelier').scrollIntoViewIfNeeded();
  await controler(page, 'etablissement-equipements-locaux');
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
  await page.getByRole('group', { name: "Arrêté d'extension" }).getByLabel("Date de l'arrêté").fill('1999-01-10');
  await controler(page, 'etablissement-actes-avertissement');
});

test('actes et pièces, dossier validé vu par un agent', async ({ page }) => {
  await page.route('**/api/etablissements/7', (route) => route.fulfill({ json: { ...fiche, statut_dossier: 'VALIDE', droits: { ...fiche.droits, immatriculation: false } } }));
  await page.goto('/etablissements/7/modifier/actes');
  await expect(page.getByText(/seul un validateur/)).toBeVisible();
  await controler(page, 'etablissement-actes-reserves');
  await page.goto('/etablissements/7/modifier/pieces');
  await expect(page.getByText(/seul un validateur/)).toBeVisible();
  await controler(page, 'etablissement-pieces-reservees');
});

test('devise', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/devise');
  await expect(page.getByLabel('Devise')).toBeVisible();
  await controler(page, 'etablissement-devise');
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

test('position GPS', async ({ page }) => {
  await page.goto('/etablissements/7/modifier/position');
  const latitude = page.getByLabel('Latitude');
  await expect(latitude).toHaveValue('3,8667');
  const fond = page.getByRole('group', { name: 'Carte' });
  await expect(fond.locator('.repere')).toBeVisible();
  await expect(fond.locator('.leaflet-tile-loaded').first()).toHaveCSS('opacity', '1');
  await controler(page, 'etablissement-position');

  // Pointer déplace le repère sous le doigt et remplit les coordonnées.
  await fond.click({ position: { x: 100, y: 200 } });
  await expect(latitude).not.toHaveValue('3,8667');
  const [cadre, repere] = [await fond.boundingBox(), await fond.locator('.repere').boundingBox()];
  expect(Math.abs((repere?.x ?? 0) + 12 - (cadre?.x ?? 0) - 100)).toBeLessThan(3);
  expect(Math.abs((repere?.y ?? 0) + 24 - (cadre?.y ?? 0) - 200)).toBeLessThan(3);
});

test('position à valider', async ({ page }) => {
  await page.goto('/etablissements/7');
  const titre = page.getByRole('heading', { name: 'Position GPS', exact: true });
  await expect(page.locator('.carte .repere')).toHaveCount(2);
  await expect(page.locator('.leaflet-tile-loaded').first()).toHaveCSS('opacity', '1');
  await titre.evaluate((element) => {
    element.scrollIntoView();
  });
  await controler(page, 'etablissement-position-a-valider');
});

test('filtres enregistrés', async ({ page }) => {
  await page.route('**/api/session', (route) => route.fulfill({ json: avecFiltres }));
  await page.route('**/api/filtres', (route) => route.fulfill({ json: enregistres }));
  await page.goto('/etablissements#q=lycée');
  await page.getByRole('button', { name: 'Filtres enregistrés' }).click();
  await expect(page.getByLabel('Nom du filtre')).toBeVisible();
  await controler(page, 'etablissements-filtres-enregistres');
});
test('exporter et mes exports', async ({ page }) => {
  await page.route('**/api/exports', (route) => route.fulfill({ json: exportsDemandes }));
  await page.goto('/etablissements');
  await page.getByRole('button', { name: 'Exporter' }).click();
  await expect(page.getByLabel('Format')).toBeVisible();
  await controler(page, 'etablissements-exporter');
  await page.goto('/exports');
  await expect(page.getByRole('link', { name: 'Télécharger' })).toBeVisible();
  await controler(page, 'etablissements-exports');
});
test('carte du répertoire', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' }); // La carte se recadre alors d'un coup.
  await page.goto('/etablissements/carte');
  const point = page.getByRole('button', { name: 'Lycée de Garoua' });
  await expect(point).toBeVisible();
  await point.scrollIntoViewIfNeeded();
  await controler(page, 'etablissements-carte');
  await point.click();
  await expect(page.getByRole('link', { name: 'Voir la fiche' })).toBeVisible();
  await controler(page, 'etablissements-carte-bulle');
});
test('distances', async ({ page }) => {
  await page.goto('/distances');
  const montrer = page.getByRole('button', { name: 'Montrer les établissements' });
  await montrer.click();
  await expect(page.getByRole('button', { name: '42', exact: true })).toBeVisible();
  await page.getByRole('button', { name: '42', exact: true }).scrollIntoViewIfNeeded();
  await controler(page, 'distances-etablissements');
  await montrer.click();
  for (const degres of ['3,87', '3,88']) {
    await page.getByLabel('Latitude').fill(degres);
    await page.getByLabel('Longitude').fill('11,52');
    await page.getByRole('button', { name: 'Ajouter ces coordonnées' }).click();
  }
  await expect(page.getByText('Distance en ligne droite')).toBeVisible();
  await page.getByRole('button', { name: 'Voir tous les points' }).click();
  await controler(page, 'distances-trajet');
  await page.getByRole('heading', { name: 'Points choisis' }).scrollIntoViewIfNeeded();
  await controler(page, 'distances-resume');
  await page.goto('/distances/matrice?etablissements=7,8');
  await expect(page.getByText('850 m').first()).toBeVisible();
  await controler(page, 'distances-matrice');
});

test('recherche de proximité', async ({ page }) => {
  await page.route('**/api/session', (route) => route.fulfill({ json: avecProximite }));
  await page.route('**/api/proximite', (route) => route.fulfill({ json: route.request().method() === 'GET' ? optionsProximite : proximite }));
  await page.goto('/proximite');
  await expect(page.getByText('Aucun lieu choisi')).toBeVisible();
  await controler(page, 'proximite-depart');
  await page.goto('/proximite?etablissement=7');
  await expect(page.getByRole('table')).toBeVisible();
  await controler(page, 'proximite-lieu');
  await page.getByText('Établissements trouvés').scrollIntoViewIfNeeded();
  await page.getByRole('group', { name: 'Carte des établissements proches' }).scrollIntoViewIfNeeded();
  await controler(page, 'proximite-carte');
  await page.getByRole('table').scrollIntoViewIfNeeded();
  await controler(page, 'proximite-voisins');
});

test('vérification de proximité dans le dossier', async ({ page }) => {
  await page.route('**/api/session', (route) => route.fulfill({ json: avecProximite }));
  await page.route('**/api/proximite', (route) => route.fulfill({ json: optionsProximite }));
  await page.route('**/api/etablissements/7/proximite', (route) => route.fulfill({ json: verificationDossier }));
  await page.goto('/etablissements/7');
  await page.getByRole('heading', { name: 'Vérification de proximité' }).scrollIntoViewIfNeeded();
  await controler(page, 'etablissement-proximite');
  await page.getByRole('button', { name: 'Commenter' }).scrollIntoViewIfNeeded();
  await controler(page, 'etablissement-proximite-actions');
});

const agricole = { id: 902, code: 'AGRICOLE', libelle: 'Agricole' };
const [creation, extension] = fiche.actes as [Acte, Acte];
const prete: Acte = { ...extension, piece: 111, cible: { ...extension.cible, natures: [agricole] } };
const appliquee: Acte = {
  ...prete, id: 133, reference: 'N° 90/MINESEC', applique: true, a_appliquer: false, applique_le: '2026-12-20T10:00:00+00:00',
  changements: [{ champ: 'natures', avant: [], apres: [agricole] }],
};
const affichee: Fiche = { ...fiche, actes: [creation, prete, { ...extension, id: 134, reference: 'N° 91/MINESEC' }, appliquee],
  applications: [{ acte: 132, obstacles: [] }, { acte: 134, obstacles: ["Ajoutez la copie de l'arrêté."] }] };

test('extension à appliquer, bloquée et appliquée', async ({ page }) => {
  await page.route('**/api/etablissements/7', (route) => route.fulfill({ json: affichee }));
  await page.goto('/etablissements/7');
  await page.getByRole('button', { name: "Appliquer l'extension" }).click();
  await expect(page.getByRole('button', { name: 'Appliquer définitivement' })).toBeVisible();
  await controler(page, 'extension-appliquer');
});
