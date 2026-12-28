import { fireEvent, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import type { ProprietesCarte } from '../carte/CarteInteractive';
import { carte, colonnes, catalogue, liste, matrice, session, trajet } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';

vi.mock('../carte/CarteInteractive', () => ({
  default: ({ marqueurs, onPointer }: ProprietesCarte) => (
    <button type="button" onClick={() => onPointer?.({ latitude: 3.84800049, longitude: 11.5021 })}>
      carte simulée : {marqueurs.length}
    </button>
  ),
}));

function serveur() {
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/carte': [200, carte],
    'GET /api/filtres/catalogue': [200, catalogue],
    'GET /api/etablissements/colonnes': [200, colonnes],
    'POST /api/etablissements/recherche': [200, liste],
    'POST /api/distances': [200, trajet],
    'POST /api/distances/matrice': [200, matrice],
    'POST /api/distances/matrice.csv': [200, {}],
  });
  return (cle: string) => appels.findLast((appel) => appel.cle === cle)?.donnees;
}

test('un trajet : carte, établissement et coordonnées', async () => {
  const recu = serveur();
  ouvrir('/distances');
  fireEvent.click(await screen.findByRole('button', { name: 'carte simulée : 0' }));
  expect(screen.getByRole('button', { name: 'carte simulée : 1' })).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Établissement : nom ou matricule'), { target: { value: 'lycée' } });
  fireEvent.click(screen.getByRole('button', { name: 'Chercher' }));
  fireEvent.click(await screen.findByRole('button', { name: /^Lycée de Test/ }));
  expect(recu('POST /api/etablissements/recherche')).toMatchObject({ recherche: 'lycée', filtre: { champ: 'POSITION', operateur: 'un', valeur: ['VALIDEE'] } });
  expect(await screen.findByText('Distance en ligne droite : 1 km (1 001 m)')).toBeInTheDocument();
  expect(recu('POST /api/distances')).toEqual({ points: [{ latitude: 3.848, longitude: 11.5021 }, { etablissement: 7 }] });

  fireEvent.change(screen.getByLabelText('Latitude'), { target: { value: '4,05' } });
  fireEvent.change(screen.getByLabelText('Longitude'), { target: { value: '9.75' } });
  fireEvent.click(screen.getByRole('button', { name: 'Ajouter ces coordonnées' }));
  await vi.waitFor(() => {
    expect(recu('POST /api/distances')).toHaveProperty('points.2', { latitude: 4.05, longitude: 9.75 });
  });
  fireEvent.click(screen.getByRole('button', { name: 'Retirer le point 1' }));
  expect(screen.getAllByRole('button', { name: /^Retirer/ })).toHaveLength(2);
  fireEvent.click(screen.getByRole('button', { name: 'Tout effacer' }));
  expect(screen.getByText('Choisissez au moins deux points.')).toBeInTheDocument();
});

test('la sélection de la liste mène au tableau des distances, qui s’exporte', async () => {
  const recu = serveur();
  const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
  URL.createObjectURL = () => 'blob:essai';
  URL.revokeObjectURL = () => undefined;
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('checkbox', { name: 'Sélectionner Lycée de Test' }));
  expect(screen.queryByRole('link', { name: 'Mesurer les distances' })).not.toBeInTheDocument();
  fireEvent.click(screen.getAllByRole('checkbox')[1] as HTMLElement);
  fireEvent.click(screen.getByRole('link', { name: 'Mesurer les distances' }));
  expect(await screen.findByRole('columnheader', { name: 'Lycée de Garoua' })).toBeInTheDocument();
  expect(screen.getAllByText('850 m')).toHaveLength(2);
  expect(recu('POST /api/distances/matrice')).toEqual({ etablissements: liste.lignes.map(({ id }) => id) });
  fireEvent.click(screen.getByRole('button', { name: 'Exporter en CSV' }));
  await vi.waitFor(() => {
    expect(clic).toHaveBeenCalledOnce();
  });
  clic.mockRestore();
});

test('un tableau demande de 2 à 20 établissements', async () => {
  serveur();
  ouvrir('/distances/matrice?etablissements=7');
  expect(await screen.findByText('Choisissez de 2 à 20 établissements dans la liste.')).toBeInTheDocument();
});
