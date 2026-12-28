import { fireEvent, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

const connecte = { utilisateur: { email: 'agent@minesec.test', langue: 'fr' }, jeton_csrf: 'nouveau' };

function saisir(libelle: string, valeur: string) {
  fireEvent.change(screen.getByLabelText(libelle), { target: { value: valeur } });
}

function cliquer(nom: string) {
  fireEvent.click(screen.getByRole('button', { name: nom }));
}

test('connexion puis déconnexion', async () => {
  let session: unknown = { utilisateur: null, jeton_csrf: 'initial' };
  const appels = simulerServeur({
    'GET /api/session': () => [200, session],
    'POST /api/connexion': () => {
      session = connecte;
      return [200, connecte];
    },
    'POST /api/deconnexion': () => {
      session = { utilisateur: null, jeton_csrf: 'autre' };
      return [204];
    },
  });
  const routeur = ouvrir('/connexion');
  await screen.findByRole('link', { name: 'Se connecter' });
  saisir('Adresse électronique', 'agent@minesec.test');
  saisir('Mot de passe', 'secret');
  cliquer('Se connecter');

  expect(await screen.findByRole('heading', { name: /enseignement secondaire/ })).toBeInTheDocument();
  expect(screen.getByText('agent@minesec.test')).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/');
  expect(appels.find((appel) => appel.cle === 'POST /api/connexion')).toMatchObject({
    entetes: { 'X-CSRF-Token': 'initial' },
    donnees: { email: 'agent@minesec.test', mot_de_passe: 'secret' },
  });

  cliquer('Se déconnecter');
  expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  expect(appels.find((appel) => appel.cle === 'POST /api/deconnexion')?.entetes).toMatchObject({
    'X-CSRF-Token': 'nouveau',
  });
  await vi.waitFor(() => {
    expect(screen.queryByText('agent@minesec.test')).not.toBeInTheDocument();
  });
  expect(localStorage).toHaveLength(0);
  expect(sessionStorage).toHaveLength(0);
});

test('connexion refusée : le message du serveur est affiché', async () => {
  simulerServeur({
    'POST /api/connexion': [401, { cle: 'connexion.refusee', message: 'Connexion impossible.' }],
  });
  ouvrir('/connexion');
  saisir('Adresse électronique', 'agent@minesec.test');
  saisir('Mot de passe', 'faux');
  cliquer('Se connecter');

  expect(await screen.findByRole('alert')).toHaveTextContent('Connexion impossible.');
});

test('session expirée : le jeton est renouvelé et l’envoi repris une seule fois', async () => {
  let essais = 0;
  simulerServeur({
    'POST /api/mot-de-passe/demande': () => {
      essais += 1;
      return essais === 1 ? [403, { cle: 'erreur.csrf', message: 'Expirée' }] : [202, {}];
    },
  });
  ouvrir('/mot-de-passe/oublie');
  saisir('Adresse électronique', 'agent@minesec.test');
  cliquer('Recevoir un lien');

  expect(await screen.findByText(/Si un compte actif correspond/)).toBeInTheDocument();
  expect(essais).toBe(2);
});

test('nouveau mot de passe : confirmation, erreur de champ, puis succès', async () => {
  let refuse = true;
  const appels = simulerServeur({
    'POST /api/mot-de-passe/reinitialisation': () =>
      refuse
        ? [422, { message: 'Invalide', violations: [{ champ: 'mot_de_passe', cle: 'x', message: 'Trop facile' }] }]
        : [204],
  });
  ouvrir('/mot-de-passe/reinitialiser#abc123');
  saisir('Nouveau mot de passe', 'aaaaaaaaaaaa');
  saisir('Confirmer le mot de passe', 'bbbbbbbbbbbb');
  cliquer('Enregistrer');
  expect(await screen.findByText('Les deux mots de passe sont différents.')).toBeInTheDocument();
  expect(appels.some((appel) => appel.cle.startsWith('POST'))).toBe(false);

  saisir('Confirmer le mot de passe', 'aaaaaaaaaaaa');
  cliquer('Enregistrer');
  expect(await screen.findByText('Trop facile')).toBeInTheDocument();
  expect(screen.getByLabelText('Nouveau mot de passe')).toBeInvalid();

  refuse = false;
  cliquer('Enregistrer');
  expect(await screen.findByText('Votre mot de passe est modifié.')).toBeInTheDocument();
  expect(appels.find((appel) => appel.cle.startsWith('POST'))?.donnees).toEqual({
    jeton: 'abc123',
    mot_de_passe: 'aaaaaaaaaaaa',
  });
});

test('lien incomplet : aucun formulaire', () => {
  simulerServeur({});
  ouvrir('/mot-de-passe/reinitialiser');

  expect(screen.getByRole('alert')).toHaveTextContent('Le lien est incomplet');
  expect(screen.queryByRole('button', { name: 'Enregistrer' })).not.toBeInTheDocument();
});

test('mot de passe provisoire : tout écran est remplacé par le changement', async () => {
  let aChanger = true;
  const session = () => ({ utilisateur: { email: 'a@b.test', langue: 'fr', role: 'AGENT', permissions: ['etablissement.voir'], mot_de_passe_a_changer: aChanger }, jeton_csrf: 'j' });
  const appels = simulerServeur({
    'GET /api/session': () => [200, session()],
    'PUT /api/session/mot-de-passe': () => {
      aChanger = false;
      return [200, session()];
    },
  });
  ouvrir('/');
  const champ = await screen.findByLabelText('Nouveau mot de passe');
  expect(screen.queryByRole('link', { name: 'Établissements' })).not.toBeInTheDocument();
  for (const saisie of [champ, screen.getByLabelText('Confirmer le mot de passe')]) {
    fireEvent.change(saisie, { target: { value: 'Ma-Nouvelle-Phrase-2026!' } });
  }
  fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));
  expect(await screen.findByRole('link', { name: 'Établissements' })).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ mot_de_passe: 'Ma-Nouvelle-Phrase-2026!' });
});
