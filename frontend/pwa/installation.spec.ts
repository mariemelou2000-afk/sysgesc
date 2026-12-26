import { expect, test, type Page } from '@playwright/test';

async function attendreServiceWorker(page: Page) {
  await page.goto('/');
  await page.evaluate(() => navigator.serviceWorker.ready.then(() => undefined));
}

test('l’application est installable, dans la langue affichée', async ({ page }) => {
  await attendreServiceWorker(page);
  const cdp = await page.context().newCDPSession(page);
  const manifeste = async () =>
    JSON.parse((await cdp.send('Page.getAppManifest')).data ?? '{}') as { name?: string; lang?: string };

  expect((await cdp.send('Page.getAppManifest')).errors).toEqual([]);
  // « in-incognito » : fenêtre privée utilisée par les tests, sans rapport avec l'application.
  const { installabilityErrors } = await cdp.send('Page.getInstallabilityErrors');
  expect(installabilityErrors.map((e) => e.errorId).filter((id) => id !== 'in-incognito')).toEqual([]);
  expect(await manifeste()).toMatchObject({ lang: 'fr', name: await page.title() });

  await page.getByRole('button', { name: 'English' }).click();
  await expect.poll(async () => (await manifeste()).lang).toBe('en');
});

test('sans réseau, une page l’explique puis l’application reprend', async ({ page, context }) => {
  await attendreServiceWorker(page);
  await context.setOffline(true);

  // Un écran jamais visité : la coque répond pour toutes les adresses de l'interface.
  await page.goto('/mot-de-passe/oublie');
  await expect(page.getByRole('heading', { name: 'Vous êtes hors connexion' })).toBeVisible();

  await context.setOffline(false);
  await expect(page.getByRole('heading', { name: 'Mot de passe oublié' })).toBeVisible();
});

test('aucune réponse de l’API n’est gardée sur l’appareil', async ({ page }) => {
  await attendreServiceWorker(page);
  await page.goto('/connexion');
  await expect(page.getByRole('link', { name: 'Se connecter' })).toBeVisible();
  const adresses = await page.evaluate(async () => {
    const noms = await caches.keys();
    const contenus = await Promise.all(noms.map(async (nom) => (await caches.open(nom)).keys()));
    return contenus.flat().map((requete) => new URL(requete.url).pathname);
  });

  expect(adresses).toContain('/index.html');
  expect(adresses.filter((adresse) => !/^\/(index\.html$|assets\/|pwa\/)/.test(adresse))).toEqual([]);
});
