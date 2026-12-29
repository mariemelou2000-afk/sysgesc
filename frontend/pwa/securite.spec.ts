import { expect, test } from '@playwright/test';
import { carte, categoriesMedias, catalogue, colonnes, fiche, geographie, liste, options, reponseCarte, session } from '../src/etablissements/jeu';

// La page et ses en-têtes viennent de Symfony ; seules les données sont simulées.
test.use({ serviceWorkers: 'block' });

test('la politique de sécurité laisse passer la carte, les photos et les formulaires, et rien d’autre', async ({ page }) => {
  const refus: string[] = [];
  page.on('console', (message) => {
    if (/Content Security Policy|violates the following/.test(message.text())) {
      refus.push(message.text());
    }
  });
  const reponses: Record<string, unknown> = {
    '/api/session': session,
    '/api/carte': { ...carte, tuiles: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' },
    '/api/geographie': geographie,
    '/api/filtres/catalogue': catalogue,
    '/api/etablissements/options': options,
    '/api/etablissements/colonnes': colonnes,
    '/api/etablissements/recherche': liste,
    '/api/etablissements/carte': reponseCarte,
    '/api/etablissements/7': fiche,
    '/api/etablissements/7/medias': categoriesMedias,
  };
  await page.route(({ pathname }) => pathname.startsWith('/api/'), (route) =>
    route.fulfill({ json: reponses[new URL(route.request().url()).pathname] ?? {} }),
  );
  const image = { contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"/>' };
  await page.route(/\/miniature$/, (route) => route.fulfill(image));
  let tuiles = 0;
  await page.route('https://tile.openstreetmap.org/**', (route) => {
    tuiles += 1;
    return route.fulfill(image);
  });

  const reponse = await page.goto('/etablissements/carte');
  expect(reponse?.headers()['content-security-policy']).toContain("default-src 'self'");
  await expect(page.getByRole('button', { name: 'Lycée de Garoua' })).toBeVisible();
  await expect.poll(() => tuiles).toBeGreaterThan(0);
  await page.goto('/etablissements/7');
  await page.getByRole('heading', { name: 'Logo et photos' }).scrollIntoViewIfNeeded();
  await page.goto('/etablissements/7/modifier/medias');
  await expect(page.getByLabel('Légende').first()).toBeVisible();
  expect(refus).toEqual([]);

  // Le contrôle voit bien un refus : une image d'un autre site est bloquée.
  await page.evaluate(() => {
    document.body.append(Object.assign(new Image(), { src: 'https://autre.test/x.png' }));
  });
  await expect.poll(() => refus.length).toBeGreaterThan(0);
});
