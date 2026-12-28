import { fireEvent, screen, within } from '@testing-library/react';
import { expect, test } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { depose, pret, resumeDepose, session } from './jeu';

const cliquer = (nom: string) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};

test('télécharger le modèle, envoyer le fichier, puis désigner la colonne manquante', async () => {
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/imports': [200, [resumeDepose]],
    'POST /api/imports': [201, depose],
    'GET /api/imports/4': [200, depose],
    'PUT /api/imports/4/correspondance': [200, pret],
  });
  const routeur = ouvrir('/imports');
  expect(await screen.findByRole('link', { name: 'Télécharger le modèle' })).toHaveAttribute('href', '/api/imports/modele');
  const ligne = await screen.findByRole('row', { name: /Etablissements-DESG/ });
  expect(within(ligne).getByText('À simuler')).toBeInTheDocument();

  fireEvent.change(screen.getByLabelText('Envoyer un fichier'), { target: { files: [new File(['x'], 'liste.xlsx')] } });
  expect(await screen.findByText('Colonnes indispensables à désigner : Matricule.')).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/imports/4');
  expect(screen.getByText(/ne vient pas du modèle/)).toBeInTheDocument();
  expect(screen.getByText('Colonnes ignorées : N° immatriculation, Observations.')).toBeInTheDocument();

  const champ = screen.getByLabelText('N° immatriculation');
  expect(champ).toHaveAccessibleDescription('Exemple : 7IH2GSFD104526126');
  fireEvent.change(champ, { target: { value: 'matricule' } });
  cliquer('Enregistrer la correspondance');
  expect(await screen.findByText('Correspondance enregistrée.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ colonnes: { 0: 'matricule', 1: 'nom', 2: 'ordre', 3: 'type_enseignement', 4: null } });
  // Tout est désigné : le détail se replie, sans disparaître.
  expect(screen.queryByLabelText('Nom')).not.toBeInTheDocument();
  cliquer('Vérifier ou modifier la correspondance');
  expect(screen.getByLabelText('Nom')).toHaveValue('nom');
});

test('un fichier refusé garde l’écran, avec le message du serveur', async () => {
  simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/imports': [200, []],
    'POST /api/imports': [422, { message: 'x', violations: [{ champ: 'fichier', cle: 'import.modele_ancien', message: 'Téléchargez le nouveau modèle : celui-ci est trop ancien.' }] }],
  });
  ouvrir('/imports');
  expect(await screen.findByText('Aucun import pour le moment.')).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Envoyer un fichier'), { target: { files: [new File(['x'], 'ancien.xlsx')] } });
  expect(await screen.findByRole('alert')).toHaveTextContent('Téléchargez le nouveau modèle');
});
