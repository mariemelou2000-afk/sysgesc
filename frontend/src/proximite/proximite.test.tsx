import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import type { ProprietesCarte } from '../carte/CarteInteractive';
import { carte, liste, session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { crans } from './api';
import { avecProximite, optionsProximite, proximite } from './jeu';

vi.mock('../carte/CarteInteractive', () => ({
  default: ({ marqueurs, formes, onPointer }: ProprietesCarte) => (
    <button type="button" data-formes={JSON.stringify(formes)} onClick={() => onPointer?.({ latitude: 3.85, longitude: 11.5 })}>
      carte : {marqueurs.map(({ texte, titre }) => texte ?? titre).join(' ')}
    </button>
  ),
}));

const PROXIMITE = 'POST /api/proximite';
function serveur(compte = avecProximite) {
  const appels = simulerServeur({
    'GET /api/session': [200, compte],
    'GET /api/carte': [200, carte],
    'GET /api/proximite': [200, optionsProximite],
    'POST /api/etablissements/recherche': [200, liste],
    [PROXIMITE]: [200, proximite],
  });
  return () => appels.findLast(({ cle }) => cle === PROXIMITE)?.donnees;
}

function chercher() {
  fireEvent.click(screen.getByRole('button', { name: 'Chercher les voisins' }));
}

afterEach(() => {
  Reflect.deleteProperty(navigator, 'geolocation');
});

test('autour d’un établissement : voisins, compteurs et limites de l’exception', async () => {
  const demande = serveur();
  ouvrir('/proximite?etablissement=7');
  expect(await screen.findByText('Établissements trouvés à 1 km ou moins : 2')).toBeInTheDocument();
  expect(demande()).toEqual({ centre: 'ETABLISSEMENT', etablissement: 7, rayon_m: 1000, inactifs: false });
  // CA : jamais « aucun voisin » sans rappeler ceux qui ne sont pas localisés.
  expect(screen.getByText(/impossibles à détecter : 3 dans l'arrondissement Yaoundé 1, 12 dans le département Mfoundi/)).toBeInTheDocument();
  expect(screen.queryByText(/estimé d'après/)).not.toBeInTheDocument();
  const tableau = within(screen.getByRole('table', { name: 'Établissements proches' }));
  expect(tableau.getByRole('link', { name: 'Lycée de Garoua' })).toHaveAttribute('href', '/etablissements/8');
  expect(tableau.getByText(/Collège Voisin/)).toBeInTheDocument();
  expect(tableau.getAllByRole('link')).toHaveLength(1);
  expect(tableau.getByText('Hors de votre périmètre')).toBeInTheDocument();
  expect(tableau.getByText('220 m')).toBeInTheDocument();
  expect(await screen.findByRole('button', { name: 'carte : 1 2 Lycée de Test' })).toBeInTheDocument();
});

test('un point touché, un autre rayon et des filtres', async () => {
  const demande = serveur();
  ouvrir('/proximite');
  expect(await screen.findByText('Aucun lieu choisi')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Chercher les voisins' })).toBeDisabled();
  expect(screen.getByText("Recherches restantes aujourd'hui : 10")).toBeInTheDocument();
  fireEvent.click(await screen.findByRole('button', { name: /^carte/ }));
  // Le nombre de recherches est compté : choisir un lieu n'en lance aucune.
  expect(await screen.findByText(/^Point 3,85/)).toBeInTheDocument();
  expect(demande()).toBeUndefined();
  chercher();
  expect(await screen.findByText('Établissements trouvés à 1 km ou moins : 2')).toBeInTheDocument();
  expect(demande()).toMatchObject({ centre: 'POINT', latitude: 3.85, longitude: 11.5 });
  expect(screen.getByText("Recherches restantes aujourd'hui : 9")).toBeInTheDocument();

  fireEvent.change(screen.getByRole('slider', { name: 'Rayon : 1 km' }), { target: { value: '10' } });
  expect(screen.getByRole('slider', { name: 'Rayon : 1,5 km' })).toHaveAttribute('aria-valuetext', '1,5 km');
  // Les résultats affichés ne correspondraient plus aux critères.
  expect(screen.queryByRole('table')).not.toBeInTheDocument();
  expect(screen.getByText(/Les critères ont changé/)).toBeInTheDocument();
  fireEvent.click(screen.getByText('Filtrer les établissements'));
  fireEvent.click(screen.getByRole('checkbox', { name: 'Privé' }));
  fireEvent.click(screen.getByRole('checkbox', { name: 'Inclure les établissements fermés ou clandestins' }));
  fireEvent.submit(screen.getByRole('slider').closest('form') as HTMLFormElement);
  await screen.findByRole('table');
  expect(demande()).toEqual({ centre: 'POINT', latitude: 3.85, longitude: 11.5, rayon_m: 1500, inactifs: true, secteurs: ['PRIVE'] });
});

test('ma position, avec l’accord de la personne', async () => {
  const demande = serveur();
  const getCurrentPosition = vi.fn((trouver: PositionCallback) => {
    trouver({ coords: { latitude: 3.9, longitude: 11.6, accuracy: 30 } } as GeolocationPosition);
  });
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition } });
  ouvrir('/proximite');
  await screen.findByText(/Elle n'est pas enregistrée/);
  expect(getCurrentPosition).not.toHaveBeenCalled();
  fireEvent.click(screen.getByRole('button', { name: 'Autour de ma position' }));
  expect(await screen.findByText('Ma position, à 30 m près')).toBeInTheDocument();
  expect(demande()).toBeUndefined();
  chercher();
  await screen.findByRole('table');
  expect(demande()).toMatchObject({ centre: 'MA_POSITION', latitude: 3.9, longitude: 11.6 });
});

test('plafond du jour atteint : le refus s’affiche, et la même recherche peut être redemandée', async () => {
  const appels = simulerServeur({
    'GET /api/session': [200, avecProximite],
    'GET /api/carte': [200, carte],
    'GET /api/proximite': [200, { ...optionsProximite, restantes: 0 }],
    'POST /api/etablissements/recherche': [200, liste],
    [PROXIMITE]: [429, { cle: 'proximite.plafond_quotidien', message: 'Réessayez demain.' }],
  });
  ouvrir('/proximite?etablissement=7');
  expect(await screen.findByText('Réessayez demain.')).toBeInTheDocument();
  expect(screen.queryByRole('table')).not.toBeInTheDocument();
  chercher();
  await waitFor(() => {
    expect(appels.filter(({ cle }) => cle === PROXIMITE)).toHaveLength(2);
  });
});

test('sans la permission, aucun lien ne mène à la recherche', async () => {
  serveur(session);
  ouvrir('/etablissements/carte');
  await screen.findByRole('link', { name: 'Mesurer une distance' });
  expect(screen.queryByRole('link', { name: 'Chercher les établissements proches' })).not.toBeInTheDocument();
});

test('le curseur va de 100 m à 50 km', () => {
  const rayons = crans(100, 50_000);
  expect([rayons[0], rayons[9], rayons[10], rayons.at(-1)]).toEqual([100, 1000, 1500, 50_000]);
});
