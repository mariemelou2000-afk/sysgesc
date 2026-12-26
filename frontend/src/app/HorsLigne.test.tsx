import { fireEvent, screen } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

afterEach(() => {
  vi.restoreAllMocks();
});

test('ouverte sans réseau, l’application l’explique puis reprend sur demande', async () => {
  vi.stubGlobal('fetch', () => Promise.reject(new TypeError('réseau')));
  ouvrir('/connexion');
  expect(await screen.findByRole('heading', { name: 'Vous êtes hors connexion' })).toBeInTheDocument();
  expect(screen.queryByLabelText('Mot de passe')).not.toBeInTheDocument();

  simulerServeur({});
  fireEvent.click(screen.getByRole('button', { name: 'Réessayer' }));
  expect(await screen.findByLabelText('Mot de passe')).toBeInTheDocument();
});

test('coupure en cours de saisie : l’écran reste et l’envoi échoue sans être repris plus tard', async () => {
  const appels = simulerServeur({});
  ouvrir('/connexion');
  await screen.findByRole('link', { name: 'Se connecter' });
  fireEvent.change(screen.getByLabelText('Mot de passe'), { target: { value: 'secret' } });
  fireEvent.change(screen.getByLabelText('Adresse électronique'), { target: { value: 'a@b.test' } });

  vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
  const envoi = vi.fn(() => Promise.reject(new TypeError('réseau')));
  vi.stubGlobal('fetch', envoi);
  fireEvent(window, new Event('offline'));

  expect(await screen.findByText(/Connexion interrompue/)).toBeInTheDocument();
  expect(screen.getByLabelText('Adresse électronique')).toHaveValue('a@b.test');
  fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
  expect(await screen.findByRole('alert')).toHaveTextContent('Le serveur ne répond pas');
  expect(envoi).toHaveBeenCalledOnce();
  expect(appels.some((appel) => appel.cle.startsWith('POST'))).toBe(false);
});

test('une erreur du serveur n’est pas prise pour une absence de réseau', async () => {
  simulerServeur({ 'GET /api/session': [500, { message: 'Erreur interne' }] });
  ouvrir('/connexion');
  await vi.waitFor(() => {
    expect(screen.getByLabelText('Mot de passe')).toBeInTheDocument();
  });
  expect(screen.queryByText('Vous êtes hors connexion')).not.toBeInTheDocument();
});
