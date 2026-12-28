import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { avecFiltres, catalogue, colonnes, enregistres, exportsDemandes, fiche, liste, session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { ecrireEtat, lireEtat, type Etat } from './etat';
import { arbre, saisir, type Noeud } from './filtres';

const API = '/api/etablissements';
const RECHERCHE = `POST ${API}/recherche`;

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/filtres/catalogue': [200, catalogue],
    [`GET ${API}/colonnes`]: [200, colonnes],
    [RECHERCHE]: [200, liste],
    [`GET ${API}/7`]: [200, fiche],
    ...autres,
  });
  return { appels, derniere: () => appels.findLast(({ cle }) => cle === RECHERCHE)?.donnees };
}
const cliquer = (nom: string | RegExp) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};
const adresse = (etat: Partial<Etat>) => {
  const { search, hash } = ecrireEtat({ aValider: false, mots: '', filtre: null, tri: 'NOM', decroissant: false, page: 1, parPage: null, illisible: false, ...etat });
  return `/etablissements${search}${hash}`;
};
const prive: Noeud = { groupe: 'ET', elements: [{ champ: 'ORDRE', operateur: 'parmi', valeur: ['PRIVE_LAIC'] }] };

test('l’adresse garde tout l’état, et refuse un filtre illisible', () => {
  const etat: Etat = {
    aValider: true, mots: 'lycée & co', tri: 'ORDRE', decroissant: true, page: 3, parPage: 50, illisible: false,
    filtre: { groupe: 'ET', elements: [{ champ: 'NOM', operateur: 'contient', valeur: 'a#b%' }, { groupe: 'NON', elements: [{ champ: 'STATUT', operateur: 'vide' }] }] },
  };
  expect(lireEtat(ecrireEtat(etat))).toEqual(etat);
  expect(ecrireEtat(etat).search).toBe('?a_valider=1');
  for (const f of ['{', '"x"', '{"groupe":"XOR","elements":[]}', '{"groupe":"ET","elements":[1]}', '{"champ":1}']) {
    expect(lireEtat({ search: '', hash: `#${new URLSearchParams({ f }).toString()}` })).toMatchObject({ filtre: null, illisible: true });
  }
});

test('chaque comparaison se saisit et se relit sans perte', () => {
  const valeurs: Noeud[] = [
    { champ: 'NOM', operateur: 'contient', valeur: 'lycée' }, { champ: 'ORDRE', operateur: 'hors', valeur: ['PUBLIC'] },
    { champ: 'DATE_OUVERTURE', operateur: 'entre', valeur: { de: '2020-01-01', a: '2021-01-01' } }, { champ: 'DATE_OUVERTURE', operateur: 'derniers_jours', valeur: 30 },
    { champ: 'ANNEE_OUVERTURE', operateur: 'entre', valeur: { de: 1990, a: 2000 } }, { champ: 'LOCAL_INFIRMERIE', operateur: 'non' },
    { champ: 'LIEU', operateur: 'rayon', valeur: { latitude: 3.8, longitude: 11.5, rayon_m: 1500 } },
    { groupe: 'OU', elements: [{ champ: 'ORDRE', operateur: 'vide' }] },
  ];
  for (const valeur of valeurs) {
    expect(arbre(saisir(valeur), catalogue)).toEqual(valeur);
  }
  // Rien de rempli : aucun filtre, plutôt qu'un filtre vide.
  expect(arbre(saisir({ groupe: 'ET', elements: [{ champ: 'NOM', operateur: 'contient' }, { champ: 'ORDRE', operateur: 'parmi', valeur: [] }] }), catalogue)).toBeNull();
});

test('l’état est restauré depuis l’adresse, et un filtre actif se retire', async () => {
  const { derniere } = serveur();
  const routeur = ouvrir(adresse({ mots: 'lycée', filtre: { groupe: 'ET', elements: [...prive.elements, { champ: 'COMMODITE_AIRE_JEU', operateur: 'oui' }] }, tri: 'ORDRE', decroissant: true, page: 2 }));
  expect(await screen.findByRole('button', { name: 'Retirer le filtre : Ordre : Privé laïc' })).toBeInTheDocument();
  expect(derniere()).toMatchObject({ recherche: 'lycée', tri: 'ORDRE', decroissant: true, page: 2, a_valider: false });
  expect(screen.getByRole('searchbox', { name: 'Nom, matricule ou ville' })).toHaveValue('lycée');
  expect(await screen.findByText('Établissements trouvés : 6 200')).toBeInTheDocument();

  cliquer('Retirer le filtre : Aire de jeu : oui');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ filtre: prive, page: 1, tri: 'ORDRE' });
  });
  cliquer('Tout effacer');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ filtre: null, recherche: '' });
  });
  expect(routeur.state.location.hash).toBe('#tri=-ORDRE');
});

test('tous les filtres du catalogue sont accessibles', async () => {
  const { derniere } = serveur();
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('button', { name: 'Filtres' }));
  const ajout = screen.getByLabelText('Ajouter un filtre');
  const codes = within(ajout).getAllByRole('option').map((option) => (option as HTMLOptionElement).value).filter(Boolean);
  expect(codes).toEqual(catalogue.groupes.flatMap(({ champs }) => champs.map(({ code }) => code)));

  fireEvent.click(screen.getByLabelText('Privé laïc'));
  fireEvent.click(screen.getByLabelText('Douala 1 (Wouri)'));
  fireEvent.change(ajout, { target: { value: 'ANNEE_OUVERTURE' } });
  fireEvent.change(screen.getByLabelText('Nombre'), { target: { value: '1990' } });
  fireEvent.change(ajout, { target: { value: 'LOCAL_INFIRMERIE' } });
  cliquer('Afficher');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({
      filtre: {
        groupe: 'ET',
        elements: [
          { champ: 'ARRONDISSEMENT', operateur: 'parmi', valeur: ['DOUALA_1'] }, { champ: 'ORDRE', operateur: 'parmi', valeur: ['PRIVE_LAIC'] },
          { champ: 'ANNEE_OUVERTURE', operateur: 'minimum', valeur: 1990 }, { champ: 'LOCAL_INFIRMERIE', operateur: 'oui' },
        ],
      },
    });
  });
  expect(screen.getByRole('button', { name: 'Filtres (4)' })).toBeInTheDocument();
  expect(screen.getByText("Année d'ouverture : au moins 1990")).toBeInTheDocument();
});

test('combinaisons avancées : un groupe dans un autre', async () => {
  const { derniere } = serveur();
  ouvrir(adresse({ filtre: prive }));
  fireEvent.click(await screen.findByRole('button', { name: 'Filtres (1)' }));
  cliquer('Combinaisons avancées');
  cliquer('Ajouter un groupe');
  const groupe = within(screen.getByRole('group', { name: 'Groupe' }));
  fireEvent.change(groupe.getByLabelText("L'établissement répond à"), { target: { value: 'NON' } });
  fireEvent.change(groupe.getByLabelText('Ajouter un filtre'), { target: { value: 'COMMODITE_AIRE_JEU' } });
  cliquer('Afficher');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({
      filtre: { groupe: 'ET', elements: [...prive.elements, { groupe: 'NON', elements: [{ champ: 'COMMODITE_AIRE_JEU', operateur: 'oui' }] }] },
    });
  });
  expect(screen.getByText('Aucune : Aire de jeu : oui')).toBeInTheDocument();
});

test('tri, colonnes et sélection', async () => {
  const { appels, derniere } = serveur({ [`PUT ${API}/colonnes`]: [200, { ...colonnes, choisies: ['MATRICULE'] }] });
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('button', { name: 'Ordre' }));
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ tri: 'ORDRE', decroissant: false });
  });
  expect(screen.getByRole('columnheader', { name: 'Ordre' })).toHaveAttribute('aria-sort', 'ascending');
  cliquer('Ordre croissant');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ tri: 'ORDRE', decroissant: true });
  });

  cliquer('Colonnes');
  fireEvent.click(screen.getByRole('checkbox', { name: 'Statut' }));
  cliquer('Enregistrer mes colonnes');
  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ colonnes: ['MATRICULE', 'TYPE_ENSEIGNEMENT', 'ORDRE', 'REGION', 'ARRONDISSEMENT'] });
  });

  fireEvent.click(screen.getByRole('checkbox', { name: 'Sélectionner Lycée de Test' }));
  expect(screen.getByText('Établissements sélectionnés : 1')).toBeInTheDocument();
  cliquer('Vider la sélection');
  expect(screen.queryByText(/sélectionnés/)).not.toBeInTheDocument();
});

test('la fiche ramène à la même recherche', async () => {
  serveur();
  const depart = adresse({ filtre: prive });
  ouvrir(depart);
  fireEvent.click(await screen.findByRole('link', { name: 'Lycée de Test' }));
  expect(await screen.findByRole('link', { name: 'Retour à la liste' })).toHaveAttribute('href', depart);
});

test('un lien illisible se dit, un filtre refusé par le serveur aussi', async () => {
  serveur();
  ouvrir('/etablissements#f=%7B');
  expect(await screen.findByText(/illisibles : la liste complète/)).toBeInTheDocument();
  cleanup();
  serveur({ [RECHERCHE]: [422, { cle: 'recherche.filtre_inconnu', message: "Un des filtres n'existe pas." }] });
  ouvrir(adresse({ filtre: prive }));
  expect(await screen.findByText("Un des filtres n'existe pas.")).toBeInTheDocument();
});

test('filtres enregistrés : ouvrir, enregistrer, supprimer', async () => {
  const { derniere, appels } = serveur({
    'GET /api/session': [200, avecFiltres],
    'GET /api/filtres': [200, enregistres],
    'POST /api/filtres': [422, { cle: 'erreur.saisie', message: 'Saisie incorrecte.', violations: [{ champ: 'nom', cle: 'x', message: 'Nom déjà pris.' }] }],
    'DELETE /api/filtres/1': [200, []],
  });
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('button', { name: 'Filtres enregistrés' }));
  expect(screen.getByRole('button', { name: 'Enregistrer' })).toBeDisabled();
  expect(screen.getByText('Partagé par Awa Bello')).toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Ancien critère' })).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Supprimer le filtre : Privés' })).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole('link', { name: 'Privés' }));
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ recherche: 'lycée', filtre: prive });
  });
  expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

  cliquer('Filtres enregistrés');
  fireEvent.change(screen.getByLabelText('Nom du filtre'), { target: { value: 'Les miens' } });
  fireEvent.change(screen.getByLabelText('Proposé à'), { target: { value: 'DIRECTION' } });
  cliquer('Enregistrer');
  expect(await screen.findByText('Saisie incorrecte.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle === 'POST /api/filtres')?.donnees).toEqual({ nom: 'Les miens', portee: 'DIRECTION', recherche: 'lycée', filtre: prive });
  cliquer('Filtres enregistrés');
  expect(screen.getByLabelText('Nom du filtre')).toHaveValue('Les miens');
  expect(screen.getByText('Nom déjà pris.')).toBeInTheDocument();
  cliquer('Supprimer le filtre : Ancien critère');
  expect(await screen.findByText('Aucun filtre enregistré.')).toBeInTheDocument();
});

test('exporter : le résultat, puis la sélection en différé', async () => {
  const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
  const pret = { id: 5, format: 'xlsx', statut: 'PRET', nombre_lignes: 2, cree_le: '2026-12-28T10:00:00+00:00', expire_le: '2026-12-30T10:00:00+00:00' };
  let recu: unknown = pret;
  const { appels } = serveur({ 'POST /api/exports': () => [201, recu] });
  const demandes = () => appels.filter(({ cle }) => cle === 'POST /api/exports').map(({ donnees }) => donnees);
  ouvrir(adresse({ filtre: prive, tri: 'ORDRE' }));
  fireEvent.click(await screen.findByRole('button', { name: 'Exporter' }));
  const tiroir = within(screen.getByRole('dialog'));
  fireEvent.click(tiroir.getByRole('checkbox', { name: 'Statut' }));
  fireEvent.click(tiroir.getByRole('button', { name: 'Exporter' }));
  expect(await screen.findByRole('link', { name: 'Télécharger' })).toHaveAttribute('href', '/api/exports/5/fichier');
  expect(clic).toHaveBeenCalledOnce();
  expect(demandes()).toEqual([{
    format: 'xlsx',
    recherche: { recherche: '', filtre: prive, a_valider: false, colonnes: ['NOM', 'MATRICULE', 'TYPE_ENSEIGNEMENT', 'ORDRE', 'REGION', 'ARRONDISSEMENT'], tri: 'ORDRE', decroissant: false },
  }]);

  recu = { ...pret, statut: 'EN_COURS' };
  fireEvent.click(screen.getByRole('checkbox', { name: 'Sélectionner Lycée de Test' }));
  cliquer('Exporter');
  fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Exporter' }));
  expect(await screen.findByText(/une notification vous dira/)).toBeInTheDocument();
  expect(demandes()[1]).toMatchObject({ recherche: { selection: [7] } });
  expect(demandes()[1]).not.toHaveProperty('recherche.filtre');
  expect(clic).toHaveBeenCalledOnce();
  clic.mockRestore();
});

test('mes exports ; sans le droit, rien à exporter', async () => {
  serveur({ 'GET /api/exports': [200, exportsDemandes] });
  ouvrir('/exports');
  expect(await screen.findByRole('link', { name: 'Télécharger' })).toHaveAttribute('href', '/api/exports/5/fichier');
  expect(screen.getByText('En préparation')).toBeInTheDocument();
  cleanup();
  serveur({ 'GET /api/session': [200, { ...session, utilisateur: { ...session.utilisateur, permissions: ['etablissement.voir'] } }] });
  ouvrir('/etablissements');
  await screen.findByRole('button', { name: 'Colonnes' });
  expect(screen.queryByRole('button', { name: 'Exporter' })).not.toBeInTheDocument();
});
