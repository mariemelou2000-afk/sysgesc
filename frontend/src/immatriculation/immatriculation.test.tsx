import { cleanup, fireEvent, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { fiche, liste, session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { apercuCorrection, apercuImporte, aValider } from './jeu';

const API = '/api/etablissements';
const serveur = (reponses: Parameters<typeof simulerServeur>[0]) =>
  simulerServeur({ 'GET /api/session': [200, session], ...reponses });
const cliquer = (name: string) => fireEvent.click(screen.getByRole('button', { name }));

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

test('valider : année proposée, corrigée, puis matricule affiché', async () => {
  const validee = { ...aValider, statut_dossier: 'VALIDE', matricule: '2FA1GSFJP14526099', dossier: { ...aValider.dossier, statut: 'VALIDE', actions: [], valide_le: '2026-12-28T10:00:00+00:00', valide_par: 'Paul Test' } };
  const appels = serveur({ [`GET ${API}/7`]: [200, aValider], [`POST ${API}/7/dossier/validation`]: [200, validee] });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Valider' }));
  const annee = screen.getByLabelText("Année d'ouverture codée dans le matricule");
  expect(annee).toHaveValue(2026);
  fireEvent.change(annee, { target: { value: '1999' } });
  cliquer('Valider et attribuer le matricule');
  expect(await screen.findByText('Matricule attribué : 2FA1GSFJP14526099')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('POST'))).toMatchObject({ donnees: { annee: 1999 }, entetes: { 'X-Empreinte': 'd0' } });
});

test('renvoyer et rejeter : texte obligatoire ; un refus du serveur est expliqué', async () => {
  const appels = serveur({
    [`GET ${API}/7`]: [200, aValider],
    [`POST ${API}/7/dossier/renvoi`]: [409, { cle: 'x', message: 'Un autre utilisateur a modifié la fiche.' }],
    [`POST ${API}/7/dossier/rejet`]: [200, { ...aValider, statut_dossier: 'REJETE', dossier: { ...aValider.dossier, statut: 'REJETE', actions: [], motif_rejet: 'Arrêté non conforme' } }],
  });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Renvoyer pour correction' }));
  expect(screen.getByLabelText("Ce qu'il faut corriger")).toBeRequired();
  fireEvent.change(screen.getByLabelText("Ce qu'il faut corriger"), { target: { value: 'La date' } });
  cliquer('Renvoyer le dossier');
  expect(await screen.findByText('Un autre utilisateur a modifié la fiche.')).toBeInTheDocument();

  cliquer('Rejeter');
  fireEvent.change(screen.getByLabelText('Motif du rejet'), { target: { value: 'Arrêté non conforme' } });
  cliquer('Rejeter le dossier');
  expect(await screen.findByText('Arrêté non conforme')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ motif: 'Arrêté non conforme' });
});

test('dossier soumis par soi-même : la validation revient à un autre', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...aValider, dossier: { ...aValider.dossier, actions: ['renvoyer', 'rejeter'], validation_par_un_autre: true } }] });
  ouvrir('/etablissements/7');
  expect(await screen.findByText(/une autre personne de votre périmètre doit le valider/)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Valider' })).not.toBeInTheDocument();
});

test('la liste des dossiers à valider est réservée aux validateurs', async () => {
  const reponses = { [`POST ${API}/recherche`]: [200, liste] } as Parameters<typeof serveur>[0];
  const validateur = { ...session, utilisateur: { ...session.utilisateur, permissions: ['etablissement.voir', 'immatriculation.valider'] } };
  const appels = serveur({ ...reponses, 'GET /api/session': [200, validateur] });
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('link', { name: 'Dossiers à valider' }));
  expect(await screen.findByRole('heading', { name: 'Dossiers à valider' })).toBeInTheDocument();
  await vi.waitFor(() => {
    expect(appels.at(-1)?.donnees).toMatchObject({ a_valider: true });
  });

  cleanup();
  serveur({ ...reponses, 'GET /api/session': [200, { ...session, utilisateur: { ...session.utilisateur, permissions: ['etablissement.voir'] } }] });
  ouvrir('/etablissements');
  await screen.findByText(/Établissements trouvés/);
  expect(screen.queryByRole('link', { name: 'Dossiers à valider' })).not.toBeInTheDocument();
});

test('correction du matricule : aperçu, année, motif puis envoi du matricule affiché', async () => {
  const immatriculee = { ...fiche, matricule: apercuCorrection.matricule, droits: { ...fiche.droits, matricule_corriger: true } };
  const appels = serveur({
    [`GET ${API}/7`]: [200, immatriculee],
    [`GET ${API}/7/matricule`]: [200, { ...apercuCorrection, propose: apercuCorrection.matricule, blocs: apercuCorrection.blocs.map((bloc) => ({ ...bloc, corrige: false })) }],
    [`GET ${API}/7/matricule?annee=1999&blocs%5B%5D=localisation`]: [200, { ...apercuCorrection, propose: '2FB1GSFJP14526099', annee: 1999 }],
    [`POST ${API}/7/matricule`]: [200, { ...immatriculee, matricule: '2FB1GSFJP14526099' }],
  });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('link', { name: 'Corriger le matricule' }));
  // Rien n'est coché d'office : les cycles ont pu changer normalement.
  const localisation = await screen.findByLabelText('Localisation : 2FA devient 2FB');
  expect(localisation).not.toBeChecked();
  expect(screen.getByLabelText('Cycles : P1 devient 11')).not.toBeChecked();
  expect(screen.queryByLabelText(/^(Ordre|Mode)/)).not.toBeInTheDocument();
  expect(screen.queryByLabelText('Motif de la correction')).not.toBeInTheDocument();
  fireEvent.click(localisation);
  expect(screen.getByText(/2FC1GSFJP14526126 remplacé par 2FA1GSFJP14526126/)).toBeInTheDocument();

  fireEvent.change(screen.getByLabelText("Année d'ouverture codée dans le matricule"), { target: { value: '1999' } });
  cliquer('Recalculer');
  await screen.findByText('2FB1GSFJP14526099');
  fireEvent.change(screen.getByLabelText('Motif de la correction'), { target: { value: 'Mauvais arrondissement' } });
  cliquer('Remplacer définitivement le matricule');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ matricule: '2FB1GSFJP14526099', annee: 1999, motif: 'Mauvais arrondissement', blocs: ['localisation'] });
});

test('correction : sans changement ou sans droit, rien à confirmer', async () => {
  serveur({ [`GET ${API}/7/matricule`]: [200, { ...apercuCorrection, propose: apercuCorrection.matricule }] });
  ouvrir('/etablissements/7/matricule');
  await screen.findByText(/Rien à corriger pour l'instant/);
  expect(screen.queryByLabelText('Motif de la correction')).not.toBeInTheDocument();

  cleanup();
  serveur({ [`GET ${API}/7`]: [200, fiche] });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  expect(screen.queryByRole('link', { name: 'Corriger le matricule' })).not.toBeInTheDocument();
});

test('attestation signée : le matricule ne se corrige plus, son historique reste visible', async () => {
  serveur({ [`GET ${API}/7/matricule`]: [200, { mode: 'signe', matricule: apercuCorrection.matricule, historique: apercuCorrection.historique }] });
  ouvrir('/etablissements/7/matricule');
  await screen.findByText(/est définitif : une attestation signée a été déposée/);
  expect(screen.getByText(/2FC1GSFJP14526126 remplacé par/)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Recalculer' })).not.toBeInTheDocument();
});

test('matricule importé mal recopié : proposition, vérification, motif, puis envoi', async () => {
  const verifie = { ...apercuImporte, saisi: '7IH2GSFD104526126', conforme: true, avertissements: ["Le numéro d'ordre 4526 appartient déjà à un autre établissement."], blocs: apercuImporte.blocs.map((b) => (b.reconnu ? b : { ...b, valeur: '7IH', reconnu: true })) };
  const appels = serveur({
    [`GET ${API}/7`]: [200, fiche],
    [`GET ${API}/7/matricule`]: [200, apercuImporte],
    [`GET ${API}/7/matricule?saisie=7IH2GSFD104526126`]: [200, verifie],
    [`POST ${API}/7/matricule/saisie`]: [200, fiche],
  });
  ouvrir('/etablissements/7/matricule');
  expect(await screen.findByText('71H : non reconnu')).toBeInTheDocument();
  expect(screen.getByLabelText(/Matricule du document/)).toHaveValue('7IH2GSFD104526126');
  // Rien ne se confirme sans avoir vérifié.
  expect(screen.queryByLabelText('Motif de la correction')).not.toBeInTheDocument();
  cliquer('Vérifier');
  expect(await screen.findByText(/appartient déjà à un autre/)).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText('Motif de la correction'), { target: { value: 'I recopié 1' } });
  cliquer('Remplacer définitivement par 7IH2GSFD104526126');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ matricule: '7IH2GSFD104526126', motif: 'I recopié 1' });
});
