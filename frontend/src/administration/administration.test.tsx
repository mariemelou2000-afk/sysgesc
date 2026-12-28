import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

beforeEach(() => {
  // jsdom ne sait ni ouvrir ni fermer un dialogue modal.
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

const API = '/api/admin/referentiels';
const session = (role: string) => ({
  utilisateur: { email: 'admin@minesec.test', role, langue: 'fr', permissions: role === 'SUPER_ADMIN' ? ['referentiel.gerer', 'codification.gerer'] : [] },
  jeton_csrf: 'jeton',
});
const champ = { requis: true, longueur: null, liste: null, choix: [] };
const specialite = {
  nom: 'specialite',
  libelle: 'Spécialités',
  groupe: 'enseignement',
  libelle_groupe: 'Enseignement',
  nombre: 2,
  a_verifier: 1,
  traductions_manquantes: 0,
  ajout: true,
  champs: [
    { ...champ, nom: 'natures', libelle: 'Natures techniques', type: 'liens', requis: false, liste: 'nature_technique' },
    { ...champ, nom: 'code_matricule', libelle: 'Code du matricule', type: 'texte', longueur: 1 },
    { ...champ, nom: 'unique', libelle: 'Unique', type: 'booleen', requis: false },
  ],
};
const natures = [
  { id: 7, code: 'COMMERCIAL', libelle: 'Commercial', actif: true },
  { id: 8, code: 'INDUSTRIEL', libelle: 'Industriel', actif: true },
  { id: 9, code: 'ANCIENNE', libelle: 'Ancienne', actif: false },
];
const element = (id: number, libelle: string) => ({
  id,
  code: `S${String(id)}`,
  libelle,
  libelle_fr: libelle,
  libelle_en: null,
  traduction_manquante: true,
  actif: true,
  a_verifier: false,
  note: null,
  initial: false,
  utilisations: 0,
  code_modifiable: true,
  supprimable: true,
  champs: { natures: [natures[0]], code_matricule: 'A', unique: false },
});
const page = { liste: specialite, elements: [element(1, 'Couture'), element(2, 'Soudure')], total: 2, page: 1, pages: 1 };

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  return simulerServeur({
    'GET /api/session': [200, session('SUPER_ADMIN')],
    [`GET ${API}`]: [200, [specialite]],
    [`GET ${API}/specialite?`]: [200, page],
    [`GET ${API}/nature_technique/choix`]: [200, natures],
    [`GET ${API}/specialite/elements/1`]: [200, element(1, 'Couture')],
    ...autres,
  });
}

const cliquer = (nom: string) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};

test("le menu Administration n'apparaît que pour le super-administrateur", async () => {
  serveur({ 'GET /api/session': [200, session('AGENT')] });
  ouvrir('/');
  await screen.findByText('admin@minesec.test');
  expect(screen.queryByRole('link', { name: 'Administration' })).not.toBeInTheDocument();
});

test('du menu à une liste, puis filtres conservés dans l’adresse', async () => {
  const appels = serveur({
    [`GET ${API}/specialite?recherche=cout&natures=7`]: [200, { ...page, elements: [element(1, 'Couture')], total: 1 }],
  });
  const routeur = ouvrir('/');
  fireEvent.click(await screen.findByRole('link', { name: 'Administration' }));
  fireEvent.click(await screen.findByRole('link', { name: 'Spécialités' }));

  const ligne = await screen.findByRole('row', { name: /Couture/ });
  expect(within(ligne).getByText('Commercial')).toBeInTheDocument();
  expect(within(ligne).getByText('Traduction manquante')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Monter : Couture' })).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Descendre : Soudure' })).toBeDisabled();

  cliquer('Filtres');
  await screen.findByRole('option', { name: 'Ancienne', hidden: true });
  fireEvent.change(screen.getByLabelText('Rechercher'), { target: { value: 'cout' } });
  fireEvent.change(screen.getByLabelText('Natures techniques'), { target: { value: '7' } });
  fireEvent.click(screen.getByRole('button', { name: 'Afficher', hidden: true }));

  await screen.findByText('Éléments : 1');
  expect(routeur.state.location.search).toBe('?recherche=cout&natures=7');
  expect(appels.at(-1)?.cle).toBe(`GET ${API}/specialite?recherche=cout&natures=7`);
  // Le voisin réel peut être masqué par la recherche : pas de déplacement.
  expect(screen.queryByRole('button', { name: /Monter/ })).not.toBeInTheDocument();
});

test('déplacer un élément', async () => {
  const appels = serveur({ [`POST ${API}/specialite/elements/2/deplacement`]: [204] });
  ouvrir('/administration/listes/specialite');
  fireEvent.click(await screen.findByRole('button', { name: 'Monter : Soudure' }));

  await screen.findByText(/Élément déplacé/);
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ sens: 'haut' });
});

test('ajouter : erreurs du serveur sous les champs, puis retour à la liste', async () => {
  let refuser = true;
  const appels = serveur({
    [`POST ${API}/specialite/elements`]: () =>
      refuser
        ? [422, { message: 'Certaines informations sont invalides.', violations: [
            { champ: 'code', cle: 'x', message: 'Ce code existe déjà.' },
            { champ: 'champs.code_matricule', cle: 'y', message: 'Format refusé.' },
          ] }]
        : [201, element(3, 'Coiffure')],
  });
  const routeur = ouvrir('/administration/listes/specialite/nouveau');
  fireEvent.change(await screen.findByLabelText('Libellé français'), { target: { value: ' Coiffure ' } });
  fireEvent.change(screen.getByLabelText('Code'), { target: { value: 'coif' } });
  fireEvent.change(screen.getByLabelText('Code du matricule'), { target: { value: 'c' } });
  fireEvent.click(await screen.findByLabelText('Industriel'));
  expect(screen.queryByLabelText('Ancienne')).not.toBeInTheDocument();
  cliquer('Enregistrer');

  expect(await screen.findByText('Format refusé.')).toBeInTheDocument();
  expect(screen.getByLabelText('Code')).toHaveAccessibleDescription(/Ce code existe déjà/);
  expect(screen.getByLabelText('Libellé français')).toHaveValue(' Coiffure ');
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({
    code: 'COIF',
    libelle_fr: 'Coiffure',
    libelle_en: null,
    actif: true,
    a_verifier: false,
    note: null,
    champs: { natures: [8], code_matricule: 'C', unique: false },
  });

  refuser = false;
  cliquer('Enregistrer');
  await screen.findByRole('row', { name: /Couture/ });
  expect(routeur.state.location.pathname).toBe('/administration/listes/specialite');
});

test("modifier : le code du matricule n'est ni modifiable ni envoyé", async () => {
  const appels = serveur({ [`PUT ${API}/specialite/elements/1`]: [200, element(1, 'Couture')] });
  ouvrir('/administration/listes/specialite/1');
  expect(await screen.findByLabelText('Code du matricule')).toHaveAttribute('readonly');
  expect(screen.getByRole('link', { name: 'Modifier le code du matricule' })).toHaveAttribute(
    'href',
    '/administration/codes/specialite/1',
  );
  expect(await screen.findByLabelText('Commercial')).toBeChecked();
  fireEvent.click(screen.getByLabelText(/^Actif/));
  cliquer('Enregistrer');

  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toMatchObject({
      actif: false,
      champs: { natures: [7], unique: false },
    });
  });
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).not.toHaveProperty('champs.code_matricule');
});

test('supprimer demande une confirmation', async () => {
  const appels = serveur({ [`DELETE ${API}/specialite/elements/1`]: [204] });
  const routeur = ouvrir('/administration/listes/specialite/1');
  fireEvent.click(await screen.findByRole('button', { name: 'Supprimer' }));
  expect(appels.some(({ cle }) => cle.startsWith('DELETE'))).toBe(false);
  cliquer('Supprimer définitivement');
  await vi.waitFor(() => {
    expect(routeur.state.location.pathname).toBe('/administration/listes/specialite');
  });
});

test('un élément utilisé explique pourquoi il ne se supprime pas', async () => {
  serveur({
    [`GET ${API}/specialite/elements/1`]: [
      200,
      { ...element(1, 'Couture'), utilisations: 3, supprimable: false, code_modifiable: false },
    ],
  });
  ouvrir('/administration/listes/specialite/1');
  expect(await screen.findByText(/est utilisé : 3 fois/)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Supprimer' })).not.toBeInTheDocument();
  expect(screen.getByLabelText('Code')).toHaveAttribute('readonly');
});

const CODES = '/api/admin/codes';
const code = {
  id: 1,
  libelle: 'Bibemi',
  code_matricule: '1CE',
  longueur_minimale: 3,
  longueur_maximale: 3,
  etablissements: 12,
  avertissements: [],
  version: 4,
};

test('codes du matricule : version, listes et historique', async () => {
  serveur({
    [`GET ${CODES}`]: [
      200,
      {
        listes: [{ nom: 'arrondissement', libelle: 'Arrondissements', nombre: 360, sans_code: 2 }],
        versions: [
          { numero: 2, commentaire: 'region R : X → Y', auteur: 'admin@minesec.test', cree_le: '2026-12-26T23:30:00+00:00' },
          { numero: 1, commentaire: null, auteur: null, cree_le: '2026-12-26T10:00:00+00:00' },
        ],
      },
    ],
  });
  ouvrir('/administration');
  fireEvent.click(await screen.findByRole('link', { name: 'Codes du matricule' }));

  expect(await screen.findByText('Sans code : 2')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: "Codes du type d'enseignement" })).toHaveAttribute(
    'href',
    '/administration/codes/regles',
  );
  const ligne = screen.getByRole('row', { name: /X → Y/ });
  // Heure de Douala (UTC+1) : déjà le lendemain.
  expect(within(ligne).getByText('27/12/2026')).toBeInTheDocument();
  expect(screen.getByText('Chargement initial')).toBeInTheDocument();
});

test("modifier un code : refus expliqué, puis version créée et rappel de l'ancien nombre", async () => {
  let refuser = true;
  let actuel: object = code;
  const appels = serveur({
    [`GET ${CODES}/arrondissement/1`]: () => [200, actuel],
    [`PUT ${CODES}/arrondissement/1`]: () => {
      if (refuser) {
        return [422, { message: 'Certaines informations sont invalides.', violations: [
          { champ: 'code_matricule', cle: 'x', message: 'Ce code est déjà pris.' },
        ] }];
      }
      actuel = { ...code, code_matricule: '2CB', etablissements: 0, version: 5, avertissements: ['Écart signalé.'] };
      return [200, actuel];
    },
  });
  ouvrir('/administration/codes/arrondissement/1');
  expect(await screen.findByText('1CE')).toBeInTheDocument();
  expect(screen.getByText(/avec ce code : 12/)).toBeInTheDocument();

  const nouveau = screen.getByLabelText('Nouveau code');
  fireEvent.change(nouveau, { target: { value: '2cb' } });
  fireEvent.change(screen.getByLabelText('Motif (facultatif)'), { target: { value: ' Correction ' } });
  cliquer('Enregistrer le nouveau code');
  expect(await screen.findByText('Ce code est déjà pris.')).toBeInTheDocument();
  expect(nouveau).toHaveValue('2cb');
  expect(appels.at(-1)?.donnees).toEqual({ code_matricule: '2CB', commentaire: 'Correction' });

  refuser = false;
  cliquer('Enregistrer le nouveau code');
  expect(await screen.findByText(/version 5 créée/)).toHaveTextContent("l'ancienne valeur : 12");
  expect(await screen.findByText('Écart signalé.')).toBeInTheDocument();
  expect(nouveau).toHaveValue('');
});

const regles = {
  regles: [{ id: 5, libelle: 'Technique : Agricole', code_matricule: 'TA' }],
  sans_regle: {
    total: 60,
    combinaisons: [{ type_enseignement: 2, natures: [7, 8], libelle: 'Technique : Commercial + Industriel' }],
  },
  types: [
    { id: 1, libelle: 'Général', necessite_natures: false },
    { id: 2, libelle: 'Technique', necessite_natures: true },
  ],
  natures: natures.filter(({ actif }) => actif),
};

test('ajouter une règle depuis une combinaison sans règle', async () => {
  let refuser = true;
  const appels = serveur({
    [`GET ${CODES}/regles`]: [200, regles],
    [`POST ${CODES}/regles`]: () =>
      refuser
        ? [422, { message: 'Certaines informations sont invalides.', violations: [
            { champ: 'natures', cle: 'x', message: 'Règle déjà présente.' },
            { champ: 'code_matricule', cle: 'y', message: 'Code déjà pris.' },
          ] }]
        : [201, { ...code, libelle: 'Technique : Commercial + Industriel', code_matricule: 'TZ', version: 6 }],
  });
  const routeur = ouvrir('/administration/codes/regles');
  expect(await screen.findByRole('link', { name: 'Technique : Agricole' })).toHaveAttribute(
    'href',
    '/administration/codes/regle_code_type/5',
  );
  expect(screen.getByText('Seules les 1 premières sont affichées.')).toBeInTheDocument();
  fireEvent.click(screen.getByRole('link', { name: 'Ajouter une règle : Technique : Commercial + Industriel' }));

  expect(await screen.findByLabelText('Commercial')).toBeChecked();
  expect(screen.getByLabelText('Industriel')).toBeChecked();
  fireEvent.change(screen.getByLabelText('Code du matricule'), { target: { value: 'tz' } });
  cliquer('Enregistrer');
  expect(await screen.findByText('Code déjà pris.')).toBeInTheDocument();
  expect(screen.getByRole('group', { name: 'Natures techniques' })).toHaveAccessibleDescription(
    'Règle déjà présente.',
  );
  expect(appels.findLast(({ cle }) => cle === `POST ${CODES}/regles`)?.donnees).toEqual({
    type_enseignement: 2,
    natures: [7, 8],
    generale: false,
    code_matricule: 'TZ',
    commentaire: null,
  });

  refuser = false;
  cliquer('Enregistrer');
  expect(await screen.findByText(/→ TZ \(version 6\)/)).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/administration/codes/regles');
});

test('les natures suivent le type ; la règle générale se demande explicitement', async () => {
  const appels = serveur({
    [`GET ${CODES}/regles`]: [200, regles],
    [`POST ${CODES}/regles`]: [201, code],
  });
  ouvrir('/administration/codes/regles/nouvelle');
  const type = await screen.findByLabelText("Type d'enseignement");
  fireEvent.change(type, { target: { value: '1' } });
  expect(screen.queryByLabelText('Commercial')).not.toBeInTheDocument();
  fireEvent.change(type, { target: { value: '2' } });
  fireEvent.click(screen.getByLabelText('Commercial'));
  fireEvent.click(screen.getByLabelText('Toutes les autres combinaisons de natures'));
  expect(screen.queryByLabelText('Commercial')).not.toBeInTheDocument();
  expect(screen.getByText(/donnera un code à tout établissement/)).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Code du matricule'), { target: { value: 'T' } });
  cliquer('Enregistrer');

  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toMatchObject({
      natures: [],
      generale: true,
    });
  });
});

const SPECIALITES = '/api/admin/specialites';
const aClasser = (id: number, acronyme: string, libelle: string, rattachees: number[]) => ({
  id, code: acronyme, acronyme, libelle, recherche: `${acronyme} ${libelle}`, actif: true, a_verifier: false, natures: rattachees,
});

test('classer plusieurs spécialités, sans toucher à celles que la recherche masque', async () => {
  let couture = aClasser(1, 'COUT', 'Couture', []);
  const appels = serveur({
    [`GET ${SPECIALITES}`]: () => [
      200,
      { specialites: [couture, aClasser(2, 'ELEV', 'Élevage', []), aClasser(3, 'COMP', 'Comptabilité', [7])], natures },
    ],
    [`POST ${SPECIALITES}/natures`]: () => {
      couture = { ...couture, natures: [8, 7] };
      return [200, { modifiees: 1 }];
    },
  });
  ouvrir('/administration/listes/specialite');
  fireEvent.click(await screen.findByRole('link', { name: 'Classer les spécialités par nature' }));

  expect(await screen.findByRole('link', { name: /Exporter/ })).toHaveAttribute('href', `${SPECIALITES}/export`);
  expect(screen.getByRole('button', { name: 'Classer la sélection (0)' })).toBeDisabled();
  fireEvent.change(screen.getByLabelText('Nature'), { target: { value: 'aucune' } });
  expect(screen.getByText('Éléments : 2')).toBeInTheDocument();
  expect(screen.queryByLabelText('COMP : Comptabilité')).not.toBeInTheDocument();
  fireEvent.click(screen.getByLabelText('Tout sélectionner'));
  expect(screen.getByRole('button', { name: 'Classer la sélection (2)' })).toBeEnabled();

  fireEvent.change(screen.getByLabelText('Rechercher'), { target: { value: 'elevage' } });
  expect(screen.getByLabelText('ELEV : Élevage')).toBeChecked();
  fireEvent.change(screen.getByLabelText('Rechercher'), { target: { value: 'COUTURE' } });
  cliquer('Classer la sélection (1)');
  const tiroir = screen.getByRole('dialog', { name: 'Classer la sélection' });
  fireEvent.click(within(tiroir).getByLabelText('Commercial'));
  fireEvent.click(within(tiroir).getByLabelText('Industriel'));
  expect(within(tiroir).getByLabelText('Ancienne (désactivée)')).toBeInTheDocument();
  fireEvent.click(within(tiroir).getByRole('button', { name: 'Enregistrer' }));

  expect(await screen.findByText('Spécialités modifiées : 1.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({
    action: 'ajouter',
    specialites: [1],
    natures: [7, 8],
  });
  // Classée, elle quitte le filtre « sans nature ».
  expect(await screen.findByText('Aucun élément ne correspond.')).toBeInTheDocument();
});

test('classer sans choisir de nature : le refus est expliqué', async () => {
  serveur({
    [`GET ${SPECIALITES}`]: [200, { specialites: [aClasser(1, 'COUT', 'Couture', [])], natures }],
    [`POST ${SPECIALITES}/natures`]: [422, { message: 'Certaines informations sont invalides.', violations: [
      { champ: 'natures', cle: 'x', message: 'Choisissez au moins une nature.' },
    ] }],
  });
  ouvrir('/administration/specialites');
  fireEvent.click(await screen.findByLabelText('COUT : Couture'));
  cliquer('Classer la sélection (1)');
  cliquer('Enregistrer');
  expect(await screen.findByText('Choisissez au moins une nature.')).toBeInTheDocument();
  expect(screen.getByLabelText('COUT : Couture')).toBeChecked();
});

const SEQUENCE = '/api/admin/sequence';
const sequence = {
  initialisee: false, derniere_valeur: 0, maximum: 9999, seuil_alerte: 9000, origine: null, motif: null, auteur: null, initialisee_le: null,
  import_en_cours: false, import_interrompu: false, proposition: null, non_conformes: { nombre: 0, plus_grand: null },
};

test('séquence : bannière, confirmation puis initialisation', async () => {
  const appels = serveur({
    [`GET ${SEQUENCE}/etat`]: [200, { initialisee: false }],
    [`GET ${SEQUENCE}`]: [200, sequence],
    [`PUT ${SEQUENCE}`]: [
      200,
      { ...sequence, initialisee: true, derniere_valeur: 123, origine: 'MANUELLE', motif: 'Registre', auteur: 'admin@minesec.test', initialisee_le: '2026-12-26T10:00:00+00:00' },
    ],
  });
  ouvrir('/administration');
  fireEvent.click(await screen.findByRole('link', { name: 'Initialiser la séquence' }));

  fireEvent.change(await screen.findByLabelText("Dernier numéro d'ordre déjà attribué"), { target: { value: '123' } });
  fireEvent.change(screen.getByLabelText('Motif'), { target: { value: 'Registre' } });
  cliquer('Continuer');
  expect(await screen.findByText('Le prochain matricule portera le numéro 0124.')).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.startsWith('PUT'))).toBe(false);

  cliquer('Corriger');
  expect(screen.getByLabelText('Motif')).toHaveValue('Registre');
  cliquer('Continuer');
  cliquer('Confirmer définitivement');
  expect(await screen.findByText('Séquence enregistrée.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ valeur: 123, motif: 'Registre', confirmation: true });
  expect(screen.getByText(/Valeur fixée le 26\/12\/2026 par admin@minesec.test/)).toBeInTheDocument();

  fireEvent.click(screen.getByRole('link', { name: 'Toutes les listes' }));
  await screen.findByRole('link', { name: 'Spécialités' });
  expect(screen.queryByText(/n'est pas initialisée/)).not.toBeInTheDocument();
});

test('séquence : un refus du serveur ramène au formulaire, saisie conservée', async () => {
  serveur({
    [`GET ${SEQUENCE}`]: [200, sequence],
    [`PUT ${SEQUENCE}`]: [422, { message: 'Certaines informations sont invalides.', violations: [
      { champ: 'valeur', cle: 'x', message: 'La valeur ne peut pas être inférieure à la valeur actuelle : 50.' },
    ] }],
  });
  ouvrir('/administration/sequence');
  fireEvent.change(await screen.findByLabelText("Dernier numéro d'ordre déjà attribué"), { target: { value: '9999' } });
  fireEvent.change(screen.getByLabelText('Motif'), { target: { value: 'Registre' } });
  cliquer('Continuer');
  expect(await screen.findByText(/Tous les numéros sont utilisés/)).toBeInTheDocument();
  cliquer('Confirmer définitivement');
  expect(await screen.findByText(/valeur actuelle : 50/)).toBeInTheDocument();
  expect(screen.getByLabelText("Dernier numéro d'ordre déjà attribué")).toHaveValue(9999);
});

test('séquence : bientôt épuisée', async () => {
  serveur({ [`GET ${SEQUENCE}`]: [200, { ...sequence, initialisee: true, derniere_valeur: 9100 }] });
  ouvrir('/administration/sequence');
  expect(await screen.findByText(/Il reste 899 numéros/)).toBeInTheDocument();
});

test('une direction ne voit que les listes qui lui sont confiées', async () => {
  const directeur = session('DIRECTEUR');
  const appels = serveur({
    'GET /api/session': [200, { ...directeur, utilisateur: { ...directeur.utilisateur, permissions: ['referentiel.gerer_famille'] } }],
  });
  ouvrir('/');
  fireEvent.click(await screen.findByRole('link', { name: 'Administration' }));
  fireEvent.click(await screen.findByRole('link', { name: 'Spécialités' }));
  await screen.findByRole('link', { name: 'Couture' });
  expect(screen.queryByRole('link', { name: /Classer/ })).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole('link', { name: 'Toutes les listes' }));
  await screen.findByText('Vous gérez les listes confiées à votre direction.');
  expect(screen.queryByRole('link', { name: 'Listes confiées aux directions' })).not.toBeInTheDocument();
  // Réservé au super-administrateur : l'appel serait refusé.
  expect(appels.filter(({ cle }) => cle.includes('/admin/sequence'))).toEqual([]);
});

test('activer la délégation d’une direction', async () => {
  const delegation = { id: 2, direction: 'DESTP', famille: 'Enseignement technique', actif: false };
  const appels = serveur({
    'GET /api/admin/delegations': [200, [delegation]],
    'PUT /api/admin/delegations/2': [200, [{ ...delegation, actif: true }]],
  });
  ouvrir('/administration');
  fireEvent.click(await screen.findByRole('link', { name: 'Listes confiées aux directions' }));
  const choix = await screen.findByRole('checkbox', { name: 'DESTP : Enseignement technique' });
  expect(choix).not.toBeChecked();
  fireEvent.click(choix);
  await screen.findByText('Modification enregistrée.');
  expect(choix).toBeChecked();
  expect(appels.at(-1)?.donnees).toEqual({ actif: true });
});

test('ajouter puis retirer une graphie d’import', async () => {
  const listes = [{ nom: 'nature_technique', libelle: 'Natures techniques' }];
  const alias = { id: 3, liste: 'nature_technique', alias: 'COMMERCE', cible: 'Commercial' };
  const appels = serveur({
    'GET /api/admin/alias-import': [200, { listes, alias: [] }],
    'POST /api/admin/alias-import': [201, { listes, alias: [alias] }],
    'DELETE /api/admin/alias-import/3': [200, { listes, alias: [] }],
  });
  ouvrir('/administration/alias');
  expect(await screen.findByText('Aucune graphie enregistrée.')).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Liste'), { target: { value: 'nature_technique' } });
  await screen.findByRole('option', { name: 'Commercial' });
  // Un élément désactivé n'est pas proposé.
  expect(screen.queryByRole('option', { name: 'Ancienne' })).not.toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Élément désigné'), { target: { value: '7' } });
  fireEvent.change(screen.getByLabelText(/Graphie du fichier/), { target: { value: ' commerce ' } });
  cliquer('Ajouter');
  expect(await screen.findByText('Graphie ajoutée.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle === 'POST /api/admin/alias-import')?.donnees).toEqual({ liste: 'nature_technique', alias: 'commerce', cible: 7 });

  cliquer('Retirer : COMMERCE');
  expect(await screen.findByText('Graphie retirée.')).toBeInTheDocument();
});

test('confirmer la séquence proposée par l’import, une fois tous les fichiers importés', async () => {
  const proposition = { valeur: 4526, importes: 1180, fichiers: ['DESG.xlsx', 'DESTP.xlsx'], plus_grands: [{ etablissement: 7, nom: 'Lycée Lointain', matricule: '2FA1GSFJP14526099', numero: 4526 }], isoles: [4526] };
  const appels = serveur({
    [`GET ${SEQUENCE}`]: [200, { ...sequence, proposition, non_conformes: { nombre: 9, plus_grand: 5001 } }],
    [`PUT ${SEQUENCE}/import`]: [200, { ...sequence, initialisee: true, derniere_valeur: 4526, origine: 'IMPORT', motif: 'DESG.xlsx, DESTP.xlsx' }],
  });
  ouvrir('/administration/sequence');
  expect(await screen.findByText('Fichiers importés : DESG.xlsx, DESTP.xlsx.')).toBeInTheDocument();
  expect(screen.getByText(/semble porter le numéro 5001/)).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Ouvrir les imports' })).toHaveAttribute('href', '/imports');
  const bouton = screen.getByRole('button', { name: 'Fixer la séquence à 4526' });
  expect(bouton).toBeDisabled();
  fireEvent.click(screen.getByLabelText('Tous les établissements existants sont importés.'));
  // Un numéro isolé demande une vérification de plus.
  expect(screen.getByRole('link', { name: 'Lycée Lointain' })).toHaveAttribute('href', '/etablissements/7');
  expect(bouton).toBeDisabled();
  fireEvent.click(screen.getByLabelText("J'ai vérifié ces numéros sur les documents."));
  fireEvent.click(bouton);
  expect(await screen.findByText(/4527/)).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle === `PUT ${SEQUENCE}/import`)?.donnees).toEqual({ valeur: 4526, confirmation: true, numeros_verifies: true });
  expect(screen.queryByText('Valeur proposée par l’import')).not.toBeInTheDocument();
});

test('la séquence attend la fin d’un import', async () => {
  serveur({ [`GET ${SEQUENCE}`]: [200, { ...sequence, import_en_cours: true, proposition: { valeur: 1, importes: 1, fichiers: [], plus_grands: [], isoles: [] } }] });
  ouvrir('/administration/sequence');
  expect(await screen.findByText(/Un import est en cours\./)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: /Fixer la séquence/ })).not.toBeInTheDocument();
});
