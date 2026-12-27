import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

// 320 px est toléré, sans être une largeur de référence : contrôles seulement, sans capture.
const LARGEUR_SANS_CAPTURE = '320';

test.beforeEach(async ({ page }) => {
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({
      json: route.request().url().endsWith('/api/session')
        ? { utilisateur: { email: 'agent@minesec.test', role: 'AGENT', langue: 'fr' }, jeton_csrf: 'jeton' }
        : {},
    }),
  );
});

async function anonyme(page: Page) {
  await page.route('**/api/session', (route) =>
    route.fulfill({ json: { utilisateur: null, jeton_csrf: 'jeton' } }),
  );
}

async function controler(page: Page, nom: string) {
  const debordement = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(debordement, `${nom} : défilement horizontal`).toBe(0);

  const tropPetits = await page
    .locator('a, button, input, select')
    .filter({ visible: true })
    .evaluateAll((elements) =>
      elements
        .map((element) => ({ texte: element.outerHTML.slice(0, 80), cadre: element.getBoundingClientRect() }))
        .filter(({ cadre }) => cadre.width < 44 || cadre.height < 44)
        .map(({ texte }) => texte),
    );
  expect(tropPetits, `${nom} : zones tactiles de moins de 44 px`).toEqual([]);

  const { violations } = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  expect(
    violations.map(({ id, nodes }) => `${id} : ${nodes.map((n) => n.html).join(' | ')}`),
    `${nom} : accessibilité`,
  ).toEqual([]);

  if (test.info().project.name !== LARGEUR_SANS_CAPTURE) {
    await expect(page).toHaveScreenshot(`${nom}.png`);
  }
}

test('connexion', async ({ page }) => {
  await anonyme(page);
  await page.goto('/connexion');
  await expect(page.getByRole('link', { name: 'Se connecter' })).toBeVisible();
  await controler(page, 'connexion');
});

test('connexion refusée, en anglais', async ({ page }) => {
  await anonyme(page);
  await page.route('**/api/connexion', (route) =>
    route.fulfill({ status: 401, json: { cle: 'x', message: 'Incorrect email address or password.' } }),
  );
  await page.goto('/connexion');
  await page.getByRole('button', { name: 'English' }).click();
  await page.getByLabel('Email address').fill('agent@minesec.test');
  await page.getByLabel('Password').fill('faux');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await controler(page, 'connexion-refusee-en');
});

test('liste et tiroir de filtres', async ({ page }) => {
  await page.goto('/demonstration/liste');
  await expect(page.getByRole('row')).toHaveCount(5);
  await expect(page.getByText('agent@minesec.test')).toBeVisible();
  await controler(page, 'liste');

  const bouton = page.getByRole('button', { name: 'Filtres' });
  await bouton.click();
  const tiroir = page.getByRole('dialog', { name: 'Filtres' });
  await tiroir.getByLabel('Groupe').selectOption('un');
  await controler(page, 'filtres');
  await tiroir.getByRole('button', { name: 'Afficher' }).click();
  await expect(tiroir).toBeHidden();
  await expect(page.getByRole('row')).toHaveCount(3);
  await expect(page.getByRole('button', { name: 'Filtres (1)' })).toBeFocused();

  // Échap ferme sans appliquer ; « Effacer » retire tous les filtres.
  await page.getByRole('button', { name: 'Filtres (1)' }).click();
  await expect(tiroir.getByLabel('Groupe')).toHaveValue('un');
  await tiroir.getByLabel('Nom').fill('introuvable');
  // Depuis la liste : dans une recherche remplie, Échap vide d'abord le champ.
  await tiroir.getByLabel('Groupe').press('Escape');
  await expect(tiroir).toBeHidden();
  await expect(page.getByRole('row')).toHaveCount(3);
  await page.getByRole('button', { name: 'Filtres (1)' }).click();
  await expect(tiroir.getByLabel('Nom')).toHaveValue('');
  await tiroir.getByRole('button', { name: 'Effacer' }).click();
  await expect(page.getByRole('row')).toHaveCount(5);
});

test('formulaire en trois étapes', async ({ page }) => {
  await page.goto('/demonstration/formulaire');
  const suivant = page.getByRole('button', { name: 'Enregistrer et continuer' });
  await expect(page.getByText('agent@minesec.test')).toBeVisible();
  await controler(page, 'formulaire-1');

  // Champ obligatoire vide : on reste sur l'étape.
  await suivant.click();
  await expect(page.getByText('Étape 1 sur 3')).toBeVisible();
  await page.getByLabel('Nom').fill('Établissement A');
  await page.getByLabel('Groupe').selectOption('un');
  await suivant.click();

  await expect(page.getByRole('heading', { name: 'Localisation' })).toBeFocused();
  await controler(page, 'formulaire-2');
  await page.getByRole('button', { name: 'Précédent' }).click();
  await expect(page.getByLabel('Nom')).toHaveValue('Établissement A');
  await suivant.click();
  await page.getByLabel('Ville').fill('Ville X');
  await suivant.click();

  await expect(page.getByText('Étape 3 sur 3')).toBeVisible();
  await page.getByLabel('Téléphone').fill('600000000');
  await page.getByRole('button', { name: 'Terminer' }).click();
  await expect(page.getByText('Les trois étapes sont terminées')).toBeVisible();
});

test('application ouverte sans réseau', async ({ page }) => {
  await page.route('**/api/session', (route) => route.abort());
  await page.goto('/connexion');
  await expect(page.getByRole('heading', { name: 'Vous êtes hors connexion' })).toBeVisible();
  await controler(page, 'hors-ligne');
});

test('coupure pendant la saisie', async ({ page, context }) => {
  await page.goto('/demonstration/formulaire');
  await expect(page.getByText('agent@minesec.test')).toBeVisible();
  await page.getByLabel('Nom').fill('Établissement A');
  await context.setOffline(true);
  await expect(page.getByText('Connexion interrompue')).toBeVisible();
  await expect(page.getByLabel('Nom')).toHaveValue('Établissement A');
  await controler(page, 'coupure');
});

test('champs non remplis, en anglais dans un navigateur français', async ({ page }) => {
  await anonyme(page);
  await page.goto('/connexion');
  await page.getByRole('button', { name: 'English' }).click();
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByText('Fill in this field.')).toHaveCount(2);
  await expect(page.getByLabel('Email address')).toBeFocused();
  await controler(page, 'champs-invalides-en');
});

test('session expirée pendant la saisie', async ({ page }) => {
  await page.goto('/demonstration/formulaire');
  await expect(page.getByText('agent@minesec.test')).toBeVisible();
  await page.getByLabel('Nom').fill('Établissement A');
  await anonyme(page);
  // Le retour sur l'onglet relit la session.
  await page.evaluate(() => window.dispatchEvent(new Event('visibilitychange')));

  const dialogue = page.getByRole('dialog', { name: 'Votre session a expiré' });
  await expect(dialogue).toBeVisible();
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  await expect(dialogue).toBeVisible();
  await controler(page, 'session-expiree');

  await page.route('**/api/connexion', (route) =>
    route.fulfill({
      json: { utilisateur: { email: 'agent@minesec.test', role: 'AGENT', langue: 'fr' }, jeton_csrf: 'j' },
    }),
  );
  await page.unroute('**/api/session');
  await dialogue.getByLabel('Mot de passe').fill('secret');
  await dialogue.getByRole('button', { name: 'Se connecter' }).click();
  await expect(dialogue).toBeHidden();
  await expect(page.getByLabel('Nom')).toHaveValue('Établissement A');
});

test.describe('administration des listes', () => {
  const champs = [
    { nom: 'departement', libelle: 'Département', type: 'lien', requis: true, longueur: null, liste: 'departement', choix: [] },
    { nom: 'code_matricule', libelle: 'Code du matricule', type: 'texte', requis: false, longueur: 3, liste: null, choix: [] },
  ];
  const liste = {
    nom: 'arrondissement', libelle: 'Arrondissements', groupe: 'geographie', libelle_groupe: 'Géographie',
    nombre: 353, a_verifier: 4, traductions_manquantes: 1, champs,
  };
  const departement = { id: 1, code: '1C', libelle: 'BENOUE' };
  const element = (id: number, code: string, libelle: string, autres = {}) => ({
    id, code, libelle, libelle_fr: libelle, libelle_en: libelle, traduction_manquante: false, actif: true,
    a_verifier: false, note: null, initial: true, utilisations: 0, code_modifiable: false, supprimable: false,
    champs: { departement, code_matricule: code }, ...autres,
  });
  const elements = [
    element(1, '1CC', 'Baschéo'),
    element(2, '1CE', 'Bibemi', { a_verifier: true, note: 'Le scan indique 1CB.' }),
    element(3, 'NOUVEL_ARRONDISSEMENT', 'Nouvel arrondissement', {
      actif: false, traduction_manquante: true, initial: false, code_modifiable: true, supprimable: true,
      champs: { departement, code_matricule: null },
    }),
  ];

  test.beforeEach(async ({ page }) => {
    const reponses: Record<string, unknown> = {
      '/api/session': { utilisateur: { email: 'admin@minesec.test', role: 'SUPER_ADMIN', langue: 'fr' }, jeton_csrf: 'jeton' },
      '/api/admin/referentiels': [liste, { ...liste, nom: 'zone', libelle: 'Zones', nombre: 2, a_verifier: 0, traductions_manquantes: 0 }],
      '/api/admin/referentiels/arrondissement': { liste, elements, total: 353, page: 1, pages: 15 },
      '/api/admin/referentiels/departement/choix': [{ ...departement, actif: true }],
      '/api/admin/referentiels/arrondissement/elements/3': elements[2],
      '/api/admin/specialites': {
        natures: ['Commercial', 'Industriel', 'Professionnel', 'Agricole'].map((libelle, rang) => ({ id: rang + 1, libelle, actif: true })),
        specialites: ['TRONC COMMUN COMMERCIAL ET INDUSTRIEL', 'ACTION ET COMMUNICATION ADMINISTRATIVES', 'AGRICULTURE OPTION PRODUCTION ANIMALE', 'AGRICULTURE OPTION PRODUCTION VEGETALE', 'COUTURE FLOU', 'COMPTABILITE ET GESTION', 'MACONNERIE', 'MENUISERIE', 'ELECTROTECHNIQUE', 'ESTHETIQUE ET COSMETIQUE'].map((libelle, rang) => ({
          id: rang + 1, code: `S${String(rang)}`, acronyme: `S${String(rang)}`, libelle, recherche: libelle, actif: true, a_verifier: rang === 0 || rang === 2, natures: [[], [1], [2, 4]][rang % 3],
        })),
      },
      '/api/admin/codes': {
        listes: [
          { nom: 'arrondissement', libelle: 'Arrondissements', nombre: 360, sans_code: 2 },
          { nom: 'cycle', libelle: 'Cycles', nombre: 6, sans_code: 0 },
        ],
        versions: [
          { numero: 2, commentaire: 'arrondissement 1CE : 1CE → 1CB\nErreur de saisie', auteur: 'admin@minesec.test', cree_le: '2026-12-26T10:00:00+00:00' },
          { numero: 1, commentaire: 'Chargement initial', auteur: null, cree_le: '2026-12-25T10:00:00+00:00' },
        ],
      },
      '/api/admin/codes/regles': {
        regles: [
          { id: 1, libelle: 'Enseignement général', code_matricule: 'GS' },
          { id: 2, libelle: 'Enseignement technique : Commercial + Industriel', code_matricule: 'TE' },
        ],
        sans_regle: {
          total: 1,
          combinaisons: [{ type_enseignement: 2, natures: [2, 4], libelle: 'Enseignement technique : Industriel + Agricole' }],
        },
        types: [
          { id: 1, libelle: 'Enseignement général', necessite_natures: false },
          { id: 2, libelle: 'Enseignement technique', necessite_natures: true },
        ],
        natures: ['Commercial', 'Industriel', 'Professionnel', 'Agricole'].map((libelle, rang) => ({ id: rang + 1, libelle })),
      },
      '/api/admin/codes/arrondissement/2': {
        id: 2, libelle: 'Bibemi', code_matricule: '1CE', longueur_minimale: 3, longueur_maximale: 3, etablissements: 12,
        avertissements: ['Ce code ne commence pas par celui du département (« 1D »).'], version: 2,
      },
    };
    await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
      route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
    );
  });

  test('toutes les listes', async ({ page }) => {
    await page.goto('/administration');
    await expect(page.getByRole('link', { name: 'Arrondissements' })).toBeVisible();
    await controler(page, 'administration-listes');
  });

  test('une liste et ses filtres', async ({ page }) => {
    await page.goto('/administration/listes/arrondissement');
    await expect(page.getByRole('row')).toHaveCount(4);
    await controler(page, 'administration-liste');
    await page.getByRole('button', { name: 'Filtres' }).click();
    await expect(page.getByRole('dialog').getByLabel('Département')).toBeEnabled();
    await controler(page, 'administration-filtres');
  });

  test('un élément', async ({ page }) => {
    await page.goto('/administration/listes/arrondissement/3');
    await expect(page.getByLabel('Département')).toHaveValue('1');
    await controler(page, 'administration-element');
  });

  test('codes du matricule', async ({ page }) => {
    await page.goto('/administration/codes');
    await expect(page.getByRole('row')).toHaveCount(3);
    await controler(page, 'administration-codes');
  });

  test('classer les spécialités', async ({ page }) => {
    await page.goto('/administration/specialites');
    await expect(page.getByRole('row')).toHaveCount(11);
    await page.getByLabel('S0 : TRONC COMMUN').check();
    await page.getByLabel('S3 : AGRICULTURE').check();
    const classer = page.getByRole('button', { name: 'Classer la sélection (2)' });
    // Accessible sans défiler, même en haut d'une longue liste.
    await page.evaluate(() => { window.scrollTo(0, 0); });
    await expect(classer).toBeInViewport({ ratio: 1 });
    await controler(page, 'administration-classement');
    await classer.click();
    await expect(page.getByRole('dialog').getByLabel('Agricole')).toBeVisible();
    await controler(page, 'administration-classer');
  });

  test('séquence des matricules', async ({ page }) => {
    await page.route('**/api/admin/sequence', (route) =>
      route.fulfill({
        json: { initialisee: false, derniere_valeur: 0, maximum: 9999, origine: null, motif: null, auteur: null, initialisee_le: null },
      }),
    );
    await page.goto('/administration');
    await expect(page.getByText('aucun matricule ne peut être attribué')).toBeVisible();
    await controler(page, 'administration-banniere');
    await page.getByRole('link', { name: 'Initialiser la séquence' }).click();
    await page.getByLabel("Dernier numéro d'ordre déjà attribué").fill('4526');
    await page.getByLabel('Motif').fill('Registre papier au 26/12/2026');
    await controler(page, 'administration-sequence');
    await page.getByRole('button', { name: 'Continuer' }).click();
    await expect(page.getByText('numéro 4527')).toBeVisible();
    await controler(page, 'administration-sequence-confirmation');
  });

  test('règles de code du type', async ({ page }) => {
    await page.goto('/administration/codes/regles');
    await expect(page.getByRole('row')).toHaveCount(5);
    await controler(page, 'administration-regles');
    await page.getByRole('link', { name: 'Ajouter une règle : Enseignement technique : Industriel + Agricole' }).click();
    await expect(page.getByRole('checkbox', { name: 'Agricole' })).toBeChecked();
    // Le lien était en bas de page : l'écran suivant s'ouvre en haut.
    expect(await page.evaluate(() => window.scrollY)).toBe(0);
    await controler(page, 'administration-regle');
  });

  test('modifier un code', async ({ page }) => {
    await page.goto('/administration/codes/arrondissement/2');
    await expect(page.getByLabel('Nouveau code')).toBeVisible();
    await controler(page, 'administration-code');
  });
});
