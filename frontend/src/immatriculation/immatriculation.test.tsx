import { cleanup, fireEvent, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import { fiche, session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { apercuCorrection } from './jeu';

const API = '/api/etablissements';
const serveur = (reponses: Parameters<typeof simulerServeur>[0]) =>
  simulerServeur({ 'GET /api/session': [200, session], ...reponses });
const cliquer = (name: string) => fireEvent.click(screen.getByRole('button', { name }));

test('correction du matricule : aperçu, année, motif puis envoi du matricule affiché', async () => {
  const immatriculee = { ...fiche, matricule: apercuCorrection.matricule, droits: { ...fiche.droits, matricule_corriger: true } };
  const appels = serveur({
    [`GET ${API}/7`]: [200, immatriculee],
    [`GET ${API}/7/matricule`]: [200, apercuCorrection],
    [`GET ${API}/7/matricule?annee=1999`]: [200, { ...apercuCorrection, propose: '2FB1GSFJP14526099', annee: 1999 }],
    [`POST ${API}/7/matricule`]: [200, { ...immatriculee, matricule: '2FB1GSFJP14526099' }],
  });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('link', { name: 'Corriger le matricule' }));
  expect(await screen.findByText('2FB1GSFJP14526126')).toBeInTheDocument();
  expect(screen.getByText(/2FC1GSFJP14526126 remplacé par 2FA1GSFJP14526126/)).toBeInTheDocument();

  fireEvent.change(screen.getByLabelText("Année d'ouverture codée dans le matricule"), { target: { value: '1999' } });
  cliquer('Recalculer');
  await screen.findByText('2FB1GSFJP14526099');
  fireEvent.change(screen.getByLabelText('Motif de la correction'), { target: { value: 'Mauvais arrondissement' } });
  cliquer('Remplacer définitivement le matricule');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ matricule: '2FB1GSFJP14526099', annee: 1999, motif: 'Mauvais arrondissement' });
});

test('correction : sans changement ou sans droit, rien à confirmer', async () => {
  serveur({ [`GET ${API}/7/matricule`]: [200, { ...apercuCorrection, propose: apercuCorrection.matricule }] });
  ouvrir('/etablissements/7/matricule');
  await screen.findByText(/il n'y a rien à corriger/);
  expect(screen.queryByLabelText('Motif de la correction')).not.toBeInTheDocument();

  cleanup();
  serveur({ [`GET ${API}/7`]: [200, fiche] });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  expect(screen.queryByRole('link', { name: 'Corriger le matricule' })).not.toBeInTheDocument();
});
