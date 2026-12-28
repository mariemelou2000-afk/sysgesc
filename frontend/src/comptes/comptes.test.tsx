import { fireEvent, screen } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { immatriculee } from '../attestation/jeu';
import { session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { compteActif, demande, demandes, etatCompte } from './jeu';

const ADRESSE = '/etablissements/7/compte';
const connecte = { 'GET /api/session': [200, session] as [number, unknown] };
const cliquer = (nom: string) => fireEvent.click(screen.getByRole('button', { name: nom }));
const valider = (nom: string) => fireEvent.click(screen.getAllByRole('button', { name: nom }).at(-1) as HTMLElement);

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

test('depuis la fiche, seulement avec le droit', async () => {
  simulerServeur({ ...connecte, 'GET /api/etablissements/7': [200, { ...immatriculee, droits: { ...immatriculee.droits, compte: true } }], [`GET /api${ADRESSE}`]: [200, etatCompte] });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('link', { name: "Compte de l'établissement" }));
  expect(await screen.findByText('principal@exemple.cm')).toBeInTheDocument();
});

test('sans le droit, pas de lien', async () => {
  simulerServeur({ ...connecte, 'GET /api/etablissements/7': [200, immatriculee] });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { level: 1, name: immatriculee.nom });
  expect(screen.queryByRole('link', { name: "Compte de l'établissement" })).not.toBeInTheDocument();
});

test('suspendre puis lever', async () => {
  const appels = simulerServeur({
    ...connecte,
    [`GET /api${ADRESSE}`]: [200, etatCompte],
    [`POST /api${ADRESSE}/suspension`]: [200, { ...etatCompte, compte: { ...compteActif, etat: 'SUSPENDU', provisoire_possible: false, motif_suspension: 'Chef contesté' } }],
    [`DELETE /api${ADRESSE}/suspension`]: [200, etatCompte],
  });
  ouvrir(ADRESSE);
  await screen.findByText('Actif');
  cliquer('Suspendre le compte');
  fireEvent.change(await screen.findByLabelText('Motif'), { target: { value: 'Chef contesté' } });
  valider('Suspendre le compte');
  expect(await screen.findByText('Motif de la suspension : Chef contesté')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/suspension'))?.donnees).toEqual({ motif: 'Chef contesté' });
  expect(screen.queryByRole('button', { name: 'Donner un mot de passe provisoire' })).not.toBeInTheDocument();
  cliquer('Lever la suspension');
  valider('Confirmer');
  expect(await screen.findByText('La suspension est levée.')).toBeInTheDocument();
});

test('mot de passe provisoire affiché une fois, puis réinitialisation', async () => {
  simulerServeur({
    ...connecte,
    [`GET /api${ADRESSE}`]: [200, etatCompte],
    [`POST /api${ADRESSE}/mot-de-passe-provisoire`]: [200, { ...etatCompte, mot_de_passe_provisoire: 'abcd-efgh-jkmn' }],
    [`DELETE /api${ADRESSE}`]: [200, { ...etatCompte, compte: null }],
  });
  ouvrir(ADRESSE);
  await screen.findByText('Actif');
  cliquer('Donner un mot de passe provisoire');
  valider('Confirmer');
  expect(await screen.findByText('abcd-efgh-jkmn')).toBeInTheDocument();
  cliquer('Réinitialiser le compte');
  valider('Confirmer');
  expect(await screen.findByText(/n'a pas de compte/)).toBeInTheDocument();
  expect(screen.queryByText('abcd-efgh-jkmn')).not.toBeInTheDocument();
});

test('établissement qui ne peut pas avoir de compte', async () => {
  simulerServeur({ ...connecte, [`GET /api${ADRESSE}`]: [200, { ...etatCompte, eligible: false, compte: null }] });
  ouvrir(ADRESSE);
  expect(await screen.findByText(/ouvert et fonctionnel/)).toBeInTheDocument();
});

test('demande : de la liste à l\'approbation', async () => {
  simulerServeur({
    'GET /api/session': [200, { ...session, utilisateur: { ...session.utilisateur, permissions: [...session.utilisateur.permissions, 'compte_etablissement.gerer'] } }],
    'GET /api/demandes-compte?': [200, demandes],
    'GET /api/demandes-compte/3': [200, demande],
    'POST /api/demandes-compte/3/approbation': [200, { ...demande, statut: 'APPROUVEE', traite_par: 'Marthe Test', traite_le: '2026-12-28T11:00:00+00:00', courriel_envoye: false }],
  });
  ouvrir('/etablissements');
  fireEvent.click(await screen.findByRole('link', { name: 'Demandes de compte' }));
  fireEvent.click(await screen.findByRole('link', { name: 'Lycée de Test' }));
  expect(await screen.findByText('Ne correspond pas au dossier')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: /nomination.pdf/ })).toHaveAttribute('href', '/api/demandes-compte/3/justificatif');
  cliquer('Approuver');
  valider('Approuver');
  expect(await screen.findByText(/le courriel n'est pas parti/)).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Voir le compte' })).toHaveAttribute('href', '/etablissements/7/compte');
  expect(screen.queryByRole('button', { name: 'Approuver' })).not.toBeInTheDocument();
});

test('demande : rejet motivé', async () => {
  const appels = simulerServeur({
    ...connecte,
    'GET /api/demandes-compte/3': [200, demande],
    'POST /api/demandes-compte/3/rejet': [200, { ...demande, statut: 'REJETEE', motif: 'Illisible', traite_par: 'Marthe Test', traite_le: '2026-12-28T11:00:00+00:00' }],
  });
  ouvrir('/demandes-compte/3');
  await screen.findByText('En attente');
  cliquer('Rejeter');
  fireEvent.change(await screen.findByLabelText('Motif'), { target: { value: 'Illisible' } });
  valider('Rejeter');
  expect(await screen.findByText('Motif du rejet : Illisible')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/rejet'))?.donnees).toEqual({ motif: 'Illisible' });
});

test("demande : pas d'approbation si l'établissement a déjà un compte", async () => {
  simulerServeur({ ...connecte, 'GET /api/demandes-compte/3': [200, { ...demande, deja_un_compte: true }] });
  ouvrir('/demandes-compte/3');
  expect(await screen.findByRole('button', { name: 'Approuver' })).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Rejeter' })).toBeEnabled();
});
