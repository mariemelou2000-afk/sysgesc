import { fireEvent, screen, within } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { depose, enCours, lignes, pret, resumeDepose, session, simule } from './jeu';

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

test('simuler, décider d’un homonyme, puis importer après confirmation', async () => {
  let lot = pret;
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/imports/4': () => [200, lot],
    'POST /api/imports/4/simulation': () => {
      lot = simule;
      return [202, enCours];
    },
    'POST /api/imports/4/execution': () => {
      lot = { ...simule, simulation: false, actions: [], termine_le: '2026-12-28T09:10:00Z' };
      return [202, { ...enCours, simulation: false }];
    },
    'GET /api/imports/4/lignes?resultat=ERREUR&page=1': [200, { ...lignes, total: 1, lignes: lignes.lignes.slice(2) }],
    'GET /api/imports/4/lignes?resultat=&page=1': [200, lignes],
    'PUT /api/imports/4/lignes/2': [204],
  });
  ouvrir('/imports/4');
  fireEvent.click(await screen.findByRole('button', { name: 'Lancer la simulation' }));
  expect(await screen.findByText('Lignes traitées : 400 sur 1250')).toBeInTheDocument();
  expect(screen.getByRole('progressbar', { name: 'Simulation en cours' })).toHaveAttribute('value', '400');
  expect(screen.queryByRole('button', { name: /simulation|Importer/ })).not.toBeInTheDocument();

  // L'avancement est relu sans rien demander ; les erreurs s'affichent d'abord.
  expect(await screen.findByText('Simulation terminée : rien n’a encore été importé.', {}, { timeout: 5000 })).toBeInTheDocument();
  expect(await screen.findByText('Matricule : Cette information est obligatoire.')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Télécharger le rapport (Excel)' })).toHaveAttribute('href', '/api/imports/4/rapport.xlsx');
  fireEvent.change(screen.getByLabelText('Afficher'), { target: { value: '' } });
  fireEvent.click(await screen.findByRole('checkbox', { name: 'Créer quand même : Lycée de Bonabéri' }));
  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle === 'PUT /api/imports/4/lignes/2')?.donnees).toEqual({ creer: true });
  });

  cliquer('Importer ces établissements');
  expect(screen.getByText(/Établissements à créer : 1.180\. À mettre à jour : 40/)).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.endsWith('/execution'))).toBe(false);
  cliquer("Lancer l'import");
  expect(await screen.findByRole('progressbar', { name: 'Import en cours' })).toBeInTheDocument();
  expect(await screen.findByText('Import terminé.', {}, { timeout: 5000 })).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: /Importer|Simuler/ })).not.toBeInTheDocument();
}, 15_000);

test('un import interrompu se reprend', async () => {
  const appels = simulerServeur({
    'GET /api/session': [200, session],
    'GET /api/imports/4': [200, { ...enCours, simulation: false, statut: 'ECHEC', actions: ['reprendre'], avertissements: ['Le traitement s’est arrêté.'] }],
    'GET /api/imports/4/lignes?resultat=ERREUR&page=1': [200, lignes],
    'POST /api/imports/4/execution': [202, { ...enCours, simulation: false }],
  });
  ouvrir('/imports/4');
  fireEvent.click(await screen.findByRole('button', { name: "Reprendre l'import" }));
  expect(await screen.findByRole('progressbar')).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle === 'POST /api/imports/4/execution')).toBe(true);
});
