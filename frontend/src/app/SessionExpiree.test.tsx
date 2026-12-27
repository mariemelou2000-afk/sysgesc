import { fireEvent, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { ecrire } from '../api/client';
import { ouvrir, simulerServeur } from '../tests/serveur';

const de = (email: string) => ({ utilisateur: { email, role: 'AGENT', langue: 'fr', permissions: [] }, jeton_csrf: 'j' });
const anonyme = { utilisateur: null, jeton_csrf: 'k' };

beforeEach(() => {
  // jsdom ne sait pas ouvrir un dialogue modal.
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
});

/** Ouvre un formulaire, commence une saisie, puis fait expirer la session côté serveur. */
async function perdreLaSession(reconnecte: string) {
  let session: unknown = de('a@b.test');
  simulerServeur({
    'GET /api/session': () => [200, session],
    'PUT /api/essai': [401, { cle: 'erreur.non_authentifie', message: 'Connectez-vous.' }],
    'POST /api/connexion': () => {
      session = de(reconnecte);
      return [200, session];
    },
  });
  const routeur = ouvrir('/demonstration/formulaire');
  await screen.findByText('a@b.test');
  fireEvent.change(await screen.findByLabelText("Nom de l'établissement"), { target: { value: 'Saisie' } });

  session = anonyme;
  await expect(ecrire('PUT', '/essai')).rejects.toThrow('Connectez-vous.');
  expect(await screen.findByRole('dialog', { name: 'Votre session a expiré' })).toBeInTheDocument();
  return routeur;
}

function seReconnecter() {
  fireEvent.change(screen.getByLabelText('Mot de passe'), { target: { value: 'secret' } });
  fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
}

test('session expirée : la même personne se reconnecte et retrouve sa saisie', async () => {
  await perdreLaSession('a@b.test');
  expect(screen.getByLabelText('Adresse électronique')).toHaveValue('a@b.test');
  seReconnecter();

  await vi.waitFor(() => {
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });
  expect(screen.getByLabelText("Nom de l'établissement")).toHaveValue('Saisie');
});

test('session expirée : une autre personne ne voit pas la saisie en cours', async () => {
  const routeur = await perdreLaSession('autre@b.test');
  seReconnecter();

  expect(await screen.findByText('autre@b.test')).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/');
  expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  expect(screen.queryByLabelText("Nom de l'établissement")).not.toBeInTheDocument();
});

test('session expirée : quitter mène à la page de connexion', async () => {
  const routeur = await perdreLaSession('a@b.test');
  fireEvent.click(screen.getByRole('button', { name: 'Quitter sans enregistrer' }));

  expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/connexion');
  expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
});
