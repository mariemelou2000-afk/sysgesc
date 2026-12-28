import { fireEvent, screen } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { immatriculee } from '../attestation/jeu';
import { session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { compteActif, etatCompte } from './jeu';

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
    [`POST /api${ADRESSE}/suspension`]: [200, { ...etatCompte, compte: { ...compteActif, etat: 'SUSPENDU', motif_suspension: 'Chef contesté' } }],
    [`DELETE /api${ADRESSE}/suspension`]: [200, etatCompte],
  });
  ouvrir(ADRESSE);
  await screen.findByText('Actif');
  cliquer('Suspendre le compte');
  fireEvent.change(await screen.findByLabelText('Motif'), { target: { value: 'Chef contesté' } });
  valider('Suspendre le compte');
  expect(await screen.findByText('Motif de la suspension : Chef contesté')).toBeInTheDocument();
  expect(appels.at(-1)?.donnees).toEqual({ motif: 'Chef contesté' });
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
