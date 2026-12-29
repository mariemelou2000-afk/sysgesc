import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { carte, catalogue, colonnes, fiche, liste, reponseCarte, session, trajet } from '../etablissements/jeu';
import { lireEtat } from '../recherche/etat';
import { ouvrir, simulerServeur } from '../tests/serveur';
import type { ProprietesCarte } from './CarteInteractive';
import { apercuDistance, empriseCercle } from './geometrie';

const CARTE = 'POST /api/etablissements/carte';
const PAYS = { sud: 1.6, nord: 13.1, ouest: 8.4, est: 16.3, zoom: 6 };

// La carte réelle est contrôlée dans un navigateur (frontend/visuel).
vi.mock('./CarteInteractive', () => ({
  default: ({ marqueurs, formes, cadrage, bulle, onMarqueur, onVue, onPointer }: ProprietesCarte) => (
    <div data-testid="carte" data-cadrage={cadrage ? JSON.stringify(cadrage.emprise) : ''} data-formes={JSON.stringify(formes)}>
      <button type="button" onClick={() => onVue?.(PAYS)}>vue</button>
      <button type="button" onClick={() => onPointer?.({ latitude: 4, longitude: 10 })}>point A</button>
      <button type="button" onClick={() => onPointer?.({ latitude: 4.009, longitude: 10 })}>point B</button>
      {marqueurs.map(({ cle, titre, classe }) => (
        <button key={cle} type="button" className={classe} onClick={() => onMarqueur?.(cle)}>{titre}</button>
      ))}
      {bulle && <div role="dialog">{bulle.contenu}</div>}
    </div>
  ),
}));

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
});

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/carte': [200, carte],
    'GET /api/filtres/catalogue': [200, catalogue],
    'GET /api/etablissements/colonnes': [200, colonnes],
    'POST /api/etablissements/recherche': [200, liste],
    'GET /api/etablissements/7': [200, fiche],
    [CARTE]: [200, reponseCarte],
    ...autres,
  });
  return { appels, derniere: () => appels.findLast(({ cle }) => cle === CARTE)?.donnees };
}
const cliquer = (nom: string | RegExp) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};

test('la carte garde les filtres, la légende et le lien vers la fiche', async () => {
  const { derniere } = serveur();
  ouvrir('/etablissements/carte#q=lycée');
  fireEvent.click(await screen.findByRole('button', { name: 'vue' }));
  expect(screen.getByRole('heading', { name: 'Établissements' })).toBeInTheDocument();
  expect(await screen.findByText(/Établissements sur la carte : 45/)).toHaveTextContent('Sans position validée, donc absents de la carte : 3.');
  expect(derniere()).toMatchObject({ ...PAYS, couleur: 'SECTEUR', recherche: { recherche: 'lycée', filtre: null } });
  expect(screen.getByTestId('carte')).toHaveAttribute('data-cadrage', JSON.stringify(reponseCarte.emprise));
  expect(within(screen.getByRole('list', { name: 'Légende' })).getByText('Privé')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Lycée de Test' })).toHaveClass('teinte-2');
  expect(lireEtat({ search: '', hash: new URL(screen.getByRole('link', { name: 'Voir la liste' }).getAttribute('href') ?? '', 'http://x').hash }).filtre)
    .toEqual({ groupe: 'ET', elements: [{ champ: 'POSITION', operateur: 'aucun', valeur: ['VALIDEE'] }] });

  cliquer('Lycée de Test');
  const bulle = within(screen.getByRole('dialog'));
  expect(bulle.getByText('Général, Privé laïc')).toBeInTheDocument();
  fireEvent.click(bulle.getByRole('link', { name: 'Voir la fiche' }));
  expect(await screen.findByRole('link', { name: 'Retour à la liste' })).toHaveAttribute('href', '/etablissements/carte#q=lycée');
});

test('un groupe s’ouvre en approchant, ou en liste au même endroit', async () => {
  const { appels } = serveur();
  ouvrir('/etablissements/carte');
  fireEvent.click(await screen.findByRole('button', { name: 'vue' }));
  fireEvent.click(await screen.findByRole('button', { name: '42 établissements' }));
  expect(screen.getByTestId('carte')).toHaveAttribute('data-cadrage', JSON.stringify(reponseCarte.groupes[0]?.emprise));
  cliquer('2 établissements');
  expect(await screen.findByRole('link', { name: 'Lycée de Test' })).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/recherche'))?.donnees).toMatchObject({
    filtre: { groupe: 'ET', elements: [{ champ: 'LIEU', operateur: 'rectangle', valeur: reponseCarte.groupes[1]?.emprise }] },
  });
});

test('au même endroit, une liste coupée le dit et mène à la liste complète', async () => {
  serveur({ 'POST /api/etablissements/recherche': [200, { ...liste, total: 60 }] });
  ouvrir('/etablissements/carte#q=lycée');
  fireEvent.click(await screen.findByRole('button', { name: 'vue' }));
  fireEvent.click(await screen.findByRole('button', { name: '2 établissements' }));
  expect(await screen.findByText(/Les 2 premiers sont affichés/)).toBeInTheDocument();
  const lien = new URL(screen.getByRole('link', { name: 'Voir toute la liste' }).getAttribute('href') ?? '', 'http://x');
  expect(lireEtat({ search: '', hash: lien.hash })).toMatchObject({ mots: 'lycée', filtre: { elements: [{ champ: 'LIEU', valeur: reponseCarte.groupes[1]?.emprise }] } });
});

test('distances : un établissement se choisit sur la carte', async () => {
  const { appels } = serveur({ 'POST /api/distances': [200, trajet] });
  ouvrir('/distances');
  fireEvent.click(await screen.findByRole('button', { name: 'vue' }));
  expect(appels.some(({ cle }) => cle === CARTE)).toBe(false);
  cliquer('Montrer les établissements');
  cliquer('point A');
  fireEvent.click(await screen.findByRole('button', { name: 'Lycée de Test' }));
  const resume = await screen.findByRole('link', { name: 'Voir la fiche : Lycée de Test' });
  expect(resume.parentElement).toHaveTextContent('Pas encore immatriculé, Général, Privé laïc, Ouvert et fonctionnel');
  expect(appels.findLast(({ cle }) => cle === 'POST /api/distances')?.donnees).toEqual({ points: [{ latitude: 4, longitude: 10 }, { etablissement: 7 }] });
  cliquer('42 établissements');
  expect(screen.getByTestId('carte')).toHaveAttribute('data-cadrage', JSON.stringify(reponseCarte.groupes[0]?.emprise));
  cliquer('2 établissements');
  fireEvent.click(await within(screen.getByRole('dialog')).findByRole('button', { name: 'Lycée de Test' }));
  expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  expect(screen.getAllByRole('button', { name: /^Retirer/ })).toHaveLength(3);
});

test('une zone dessinée devient un filtre', async () => {
  const { derniere } = serveur();
  ouvrir('/etablissements/carte');
  await screen.findByTestId('carte');
  cliquer('vue');
  cliquer('Filtrer dans un cercle');
  expect(screen.getByText('Touchez le centre du cercle sur la carte.')).toBeInTheDocument();
  cliquer('point A');
  expect(screen.getByText('Touchez maintenant un point du bord du cercle.')).toBeInTheDocument();
  cliquer('point B');
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ recherche: { filtre: { elements: [{ champ: 'LIEU', operateur: 'rayon', valeur: { latitude: 4, longitude: 10, rayon_m: 1001 } }] } } });
  });
  expect(screen.getByTestId('carte')).toHaveAttribute('data-formes', JSON.stringify([{ type: 'cercle', centre: { latitude: 4, longitude: 10 }, rayon: 1001 }]));
});

test('la sélection de la liste se voit sur la carte', async () => {
  const { derniere } = serveur();
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('checkbox', { name: 'Sélectionner Lycée de Test' }));
  fireEvent.click(screen.getByRole('link', { name: 'Voir sur la carte' }));
  fireEvent.click(await screen.findByRole('button', { name: 'vue' }));
  await vi.waitFor(() => {
    expect(derniere()).toMatchObject({ recherche: { selection: [7] } });
  });
  cliquer('Voir tout le résultat');
  await vi.waitFor(() => {
    expect(derniere()).not.toHaveProperty('recherche.selection');
  });
});

test('« Ma position » cadre la carte sans envoyer la position', async () => {
  const { appels } = serveur();
  ouvrir('/etablissements/carte');
  await screen.findByTestId('carte');
  cliquer('Ma position');
  expect(screen.getByText(/Votre position n'est pas disponible/)).toBeInTheDocument();
  const avant = appels.length;
  Object.defineProperty(navigator, 'geolocation', {
    configurable: true,
    value: { getCurrentPosition: (reussite: PositionCallback) => { reussite({ coords: { latitude: 4, longitude: 9.75, accuracy: 20 } } as GeolocationPosition); } },
  });
  cliquer('Ma position');
  Reflect.deleteProperty(navigator, 'geolocation');
  expect(screen.getByRole('button', { name: 'Vous êtes ici' })).toBeInTheDocument();
  expect(appels).toHaveLength(avant);
});

test('aperçu des distances', () => {
  expect(apercuDistance({ latitude: 3.848, longitude: 11.5021 }, { latitude: 4.0511, longitude: 9.7679 }) / 1000).toBeCloseTo(193.697, 1);
  const { sud, nord } = empriseCercle({ latitude: 4, longitude: 10 }, 1000);
  expect(apercuDistance({ latitude: sud, longitude: 10 }, { latitude: nord, longitude: 10 })).toBeCloseTo(2000, 3);
});
