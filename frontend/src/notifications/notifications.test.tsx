import { fireEvent, screen, within } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

const API = '/api/notifications';
const notification = (id: number, autres = {}) => ({
  id, type: 'ESSAI', message: `Message ${String(id)}`, lien: null, lue: false, cree_le: '2026-12-27T10:30:00+00:00', ...autres,
});
const session = {
  utilisateur: { email: 'agent@minesec.test', role: 'AGENT', langue: 'fr', permissions: [] },
  jeton_csrf: 'jeton',
};

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  let liste = [notification(2, { lien: '/connexion' }), notification(1)];
  const nonLues = () => liste.filter(({ lue }) => !lue).length;
  return simulerServeur({
    'GET /api/session': [200, session],
    [`GET ${API}/nombre`]: () => [200, { non_lues: nonLues() }],
    [`GET ${API}?page=1`]: () => [200, { notifications: liste, non_lues: nonLues(), page: 1, pages: 1 }],
    [`POST ${API}/1/lecture`]: () => {
      liste = liste.map((n) => (n.id === 1 ? { ...n, lue: true } : n));
      return [200, { non_lues: nonLues() }];
    },
    [`POST ${API}/2/lecture`]: () => [200, { non_lues: 0 }],
    [`POST ${API}/lecture`]: () => {
      liste = liste.map((n) => ({ ...n, lue: true }));
      return [200, { non_lues: 0 }];
    },
    [`GET ${API}/preferences`]: [200, []],
    ...autres,
  });
}

test('le badge mène au centre et suit les lectures', async () => {
  serveur();
  ouvrir('/');
  fireEvent.click(await screen.findByRole('link', { name: 'Notifications non lues : 2' }));
  const premiere = await screen.findByText('Message 1');
  // 10 h 30 en temps universel : 11 h 30 à Douala.
  expect(screen.getAllByText(/27\/12\/2026.*11:30/)).toHaveLength(2);

  fireEvent.click(within(premiere.closest('li') ?? premiere).getByRole('button', { name: 'Marquer comme lue' }));
  await screen.findByRole('link', { name: 'Notifications non lues : 1' });
  fireEvent.click(screen.getByRole('button', { name: 'Tout marquer comme lu' }));
  await screen.findByRole('link', { name: 'Notifications' });
  expect(screen.queryByText('Non lue')).not.toBeInTheDocument();
  expect(screen.queryByText('Recevoir les notifications')).not.toBeInTheDocument();
});

test('ouvrir une notification la marque comme lue', async () => {
  const appels = serveur();
  const routeur = ouvrir('/notifications');
  fireEvent.click(await screen.findByRole('link', { name: 'Ouvrir' }));
  await vi.waitFor(() => {
    expect(appels.map(({ cle }) => cle)).toContain(`POST ${API}/2/lecture`);
  });
  expect(routeur.state.location.pathname).toBe('/connexion');
});

test('le nombre est relu à chaque écran et au retour sur la fenêtre, jamais seul', async () => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  try {
    const appels = serveur();
    const relectures = () => appels.filter(({ cle }) => cle === `GET ${API}/nombre`).length;
    const routeur = ouvrir('/');
    await screen.findByRole('link', { name: 'Notifications non lues : 2' });
    expect(relectures()).toBe(1);
    await vi.advanceTimersByTimeAsync(3 * 3600 * 1000);
    expect(relectures()).toBe(1);
    window.dispatchEvent(new Event('visibilitychange'));
    await vi.waitFor(() => {
      expect(relectures()).toBe(2);
    });
    await routeur.navigate('/notifications');
    await vi.waitFor(() => {
      expect(relectures()).toBe(3);
    });
  } finally {
    vi.useRealTimers();
  }
});

test('chaque canal se règle séparément', async () => {
  const preference = { type: 'ESSAI', libelle: 'Position à valider', application: true, courriel: true };
  const appels = serveur({
    [`GET ${API}/preferences`]: [200, [preference]],
    [`PUT ${API}/preferences/ESSAI/COURRIEL`]: [200, [{ ...preference, courriel: false }]],
  });
  ouvrir('/notifications');
  const groupe = within(await screen.findByRole('group', { name: 'Position à valider' }));
  fireEvent.click(groupe.getByRole('checkbox', { name: 'Par courriel' }));
  await vi.waitFor(() => {
    expect(groupe.getByRole('checkbox', { name: 'Par courriel' })).not.toBeChecked();
  });
  expect(groupe.getByRole('checkbox', { name: "Dans l'application" })).toBeChecked();
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ actif: false });
});

test('un visiteur non connecté n’a pas de badge', async () => {
  const appels = simulerServeur({});
  ouvrir('/');
  await screen.findByRole('link', { name: 'Se connecter' });
  expect(appels.map(({ cle }) => cle)).not.toContain(`GET ${API}/nombre`);
});
