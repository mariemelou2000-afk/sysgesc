import { fireEvent, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { detecterLangue } from '../i18n/langue';
import { ouvrir, simulerServeur } from '../tests/serveur';

test.each(['/', '/connexion', '/mot-de-passe/oublie', '/mot-de-passe/reinitialiser'])(
  'la langue se change depuis %s et reste enregistrée',
  async (adresse) => {
    const appels = simulerServeur({});
    ouvrir(adresse);
    await screen.findByRole('link', { name: 'Se connecter' });
    expect(screen.getByRole('button', { name: 'Français' })).toHaveAttribute('aria-pressed', 'true');
    const avant = appels.length;

    fireEvent.click(screen.getByRole('button', { name: 'English' }));

    expect(await screen.findByRole('link', { name: 'Sign in' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'English' })).toHaveAttribute('aria-pressed', 'true');
    expect(document.documentElement.lang).toBe('en');
    expect(document.title).toContain('Secondary education');
    expect(detecterLangue(document.cookie, ['fr'])).toBe('en');
    // Les données du serveur sont redemandées dans la nouvelle langue.
    await vi.waitFor(() => {
      expect(appels.length).toBeGreaterThan(avant);
    });
  },
);

test('la langue du compte s’applique et son changement est enregistré', async () => {
  const session = (langue: string) => ({ utilisateur: { email: 'a@b.test', langue }, jeton_csrf: 'j' });
  let langue = 'en';
  const appels = simulerServeur({
    'GET /api/session': () => [200, session(langue)],
    'PUT /api/session/langue': () => {
      langue = 'fr';
      return [200, session(langue)];
    },
  });
  ouvrir('/');
  expect(await screen.findByRole('button', { name: 'Sign out' })).toBeInTheDocument();

  fireEvent.click(screen.getByRole('button', { name: 'Français' }));

  expect(await screen.findByRole('button', { name: 'Se déconnecter' })).toBeInTheDocument();
  await vi.waitFor(() => {
    expect(appels).toContainEqual(
      expect.objectContaining({ cle: 'PUT /api/session/langue', donnees: { langue: 'fr' } }),
    );
  });
  expect(screen.getByRole('button', { name: 'Se déconnecter' })).toBeInTheDocument();
});
