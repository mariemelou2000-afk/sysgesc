import { expect, test } from '@playwright/test';
import { controler } from './controle';

const notification = (id: number, message: string, autres = {}) => ({
  id, type: 'ESSAI', message, lien: '/exemple', lue: false, cree_le: '2026-12-27T10:30:00+00:00', ...autres,
});

test('centre de notifications', async ({ page }) => {
  const reponses: Record<string, unknown> = {
    '/api/session': { utilisateur: { email: 'agent@minesec.test', role: 'AGENT', langue: 'fr', permissions: [] }, jeton_csrf: 'jeton' },
    '/api/notifications/nombre': { non_lues: 128 },
    '/api/notifications': {
      notifications: [
        notification(3, 'Exemple de message court.'),
        notification(2, "Exemple de message plus long, qui nomme un établissement et tient sur plusieurs lignes d'un petit téléphone."),
        notification(1, 'Exemple de message déjà lu.', { lue: true, lien: null }),
      ],
      non_lues: 128, page: 1, pages: 7,
    },
    '/api/notifications/preferences': [
      { type: 'ESSAI', libelle: 'Exemple de sujet', application: true, courriel: false },
      { type: 'AUTRE', libelle: 'Autre exemple de sujet', application: true, courriel: true },
    ],
  };
  await page.route((adresse) => adresse.pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
  );
  await page.goto('/notifications');
  await expect(page.getByRole('link', { name: 'Notifications non lues : 99+' })).toBeVisible();
  await expect(page.getByRole('group', { name: 'Exemple de sujet', exact: true })).toBeVisible();
  await controler(page, 'notifications');
});
