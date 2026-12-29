import { expect, test, type Page } from '@playwright/test';
import { verifier } from '../visuel/controle';
import commun_en from '../src/i18n/en/commun.json' with { type: 'json' };
import etablissements_en from '../src/i18n/en/etablissements.json' with { type: 'json' };
import immatriculation_en from '../src/i18n/en/immatriculation.json' with { type: 'json' };
import commun_fr from '../src/i18n/fr/commun.json' with { type: 'json' };
import etablissements_fr from '../src/i18n/fr/etablissements.json' with { type: 'json' };
import immatriculation_fr from '../src/i18n/fr/immatriculation.json' with { type: 'json' };

const TEXTES = {
  fr: { commun: commun_fr, etablissements: etablissements_fr, immatriculation: immatriculation_fr },
  en: { commun: commun_en, etablissements: etablissements_en, immatriculation: immatriculation_en },
};
/** Libellés des listes livrées (referentiels/). */
const LISTES = {
  fr: { ordre: 'Public', sous_systeme: 'Francophone', cycle: 'Premier cycle', mode: 'Cours du jour', regime: 'Externat' },
  en: { ordre: 'Government', sous_systeme: 'French-speaking', cycle: '1st cycle', mode: 'Day school', regime: 'Day (no boarding)' },
};
const PDF = { name: 'arrete.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF') };

/** 3G ordinaire : 700 kbit/s, 300 ms aller-retour (docs/10 §4.2). */
async function ralentir(page: Page) {
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 300, downloadThroughput: 700_000 / 8, uploadThroughput: 700_000 / 8 });
  // Téléphone d'entrée de gamme : quatre fois plus lent que ce poste.
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
}

/** Aucune clé de traduction affichée telle quelle, ni balise oubliée. */
async function sansCle(page: Page, ecran: string) {
  const racines = Object.values(TEXTES.fr).flatMap((espace) => Object.entries(espace).filter(([, v]) => typeof v === 'object').map(([cle]) => cle));
  const texte = await page.locator('body').innerText();
  expect(texte.match(new RegExp(`(?<![\\w@/.])(${racines.join('|')})\\.[a-z_]+`, 'g')) ?? [], `${ecran} : clés affichées`).toEqual([]);
  expect(texte, `${ecran} : balise oubliée`).not.toMatch(/\{\{|\}\}/);
}

async function connecter(page: Page, langue: 'fr' | 'en', compte: string) {
  const t = TEXTES[langue].commun;
  await page.goto('/connexion');
  await page.getByRole('button', { name: langue === 'fr' ? 'Français' : 'English' }).click();
  await page.getByLabel(t.champ.email).fill(`${compte}@recette.test`);
  await page.getByLabel(t.champ.mot_de_passe, { exact: true }).fill('Okola-Lycee-2026!');
  await page.getByRole('button', { name: t.connexion.action, exact: true }).click();
  await expect(page.getByText(`${compte}@recette.test`)).toBeVisible();
  // La langue du compte l'emporte à la connexion (RG-93) : le choix se refait une fois connecté, et il est gardé.
  if (langue === 'en') {
    const garde = page.waitForResponse((r) => r.url().endsWith('/api/session/langue') && r.ok());
    await page.getByRole('button', { name: 'English' }).click();
    await garde;
  }
}

test.use({ serviceWorkers: 'block' });
test.beforeEach(async ({ page }) => {
  await page.route('https://tile.openstreetmap.org/**', (route) => route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"/>' }));
});

for (const adresse of ['/', '/connexion', '/inscription', '/verifier/0123456789abcdef0123456789abcdef']) {
  test(`premier affichage en 3G : ${adresse}`, async ({ page }) => {
    await ralentir(page);
    await page.goto(adresse, { waitUntil: 'commit' });
    // Utile : le titre de l'écran, écrit par l'application, et pas seulement le nom affiché pendant le chargement.
    const titre = await page.waitForFunction(() => document.querySelector('h1') && performance.now(), undefined, { polling: 'raf' });
    const utile = Number(await titre.jsonValue());
    const premier = await page.evaluate(() => performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? Infinity);
    console.log(`${adresse} : nom affiché à ${String(Math.round(premier))} ms, écran à ${String(Math.round(utile))} ms`);
    expect(premier).toBeLessThan(1500);
    expect(utile).toBeLessThan(3000);
  });
}

for (const langue of ['fr', 'en'] as const) {
  test(`scénario 8 : immatriculation complète sur téléphone, en ${langue}`, async ({ page }) => {
    const { commun, etablissements: t, immatriculation: i } = TEXTES[langue];
    const listes = LISTES[langue];
    const nom = `Lycée Mobile ${langue}`;
    const suivante = async (rubrique: keyof typeof t.rubrique) => {
      await sansCle(page, rubrique);
      await verifier(page, rubrique);
      await page.getByRole('button', { name: commun.etapes.suivante }).click();
    };
    const etape = (rubrique: keyof typeof t.rubrique) => expect(page.getByRole('heading', { level: 2, name: t.rubrique[rubrique] })).toBeVisible();

    await connecter(page, langue, 'agent');
    await ralentir(page);
    await page.goto('/etablissements');
    await page.getByRole('link', { name: t.liste.ajouter }).click();
    await etape('identite');
    await page.getByLabel(t.champ.nom).fill(nom);
    await page.getByLabel(t.champ.ordre, { exact: true }).selectOption(listes.ordre);
    await suivante('identite');

    await etape('actes');
    for (const [code, date] of [['CREATION', '2025-05-04'], ['OUVERTURE', '2026-09-01']] as const) {
      const acte = page.getByRole('group', { name: t.actes[code] });
      await acte.getByLabel(t.champ.reference).fill(`N° ${code}`);
      await acte.getByLabel(t.champ.date_acte).fill(date);
      await acte.locator('input[type=file]').setInputFiles(PDF);
      await expect(acte.getByRole('link', { name: /arrete\.pdf/ })).toBeVisible();
    }
    await suivante('actes');

    await etape('localisation');
    await page.getByLabel(t.localisation.recherche).fill('okola');
    await page.getByRole('button', { name: /Okola/ }).click();
    await suivante('localisation');

    await etape('position');
    await page.getByRole('button', { name: t.position.ma_position }).click();
    await expect(page.getByLabel(t.champ.latitude)).toHaveValue(langue === 'fr' ? /^4,15/ : /^4\.15/);
    await page.getByLabel(t.position.valider_maintenant).uncheck();
    await suivante('position');

    await etape('contacts');
    await page.getByLabel(t.champ.telephone).fill('699 00 11 22');
    await suivante('contacts');
    await etape('profil');
    for (const [champ, valeur] of [['sous_systeme', listes.sous_systeme], ['cycle', listes.cycle], ['mode_fonctionnement', listes.mode], ['regime', listes.regime]] as const) {
      await page.getByLabel(t.champ[champ]).selectOption(valeur);
    }
    await suivante('profil');
    await etape('fondateur');
    await page.getByLabel(t.fondateur.type_personne).selectOption(t.fondateur.MORALE);
    await page.getByLabel(t.fondateur.raison_sociale).fill('État du Cameroun');
    await suivante('fondateur');
    await etape('chefs');
    await suivante('chefs');
    await etape('pieces');
    await suivante('pieces');
    await etape('recapitulatif');
    await expect(page.getByText(i.complet)).toBeVisible();
    await sansCle(page, 'recapitulatif');
    await verifier(page, 'recapitulatif');
    await page.getByRole('button', { name: i.action.soumettre }).click();
    await expect(page.getByText(i.en_attente)).toBeVisible();
    await page.waitForURL(/\/etablissements\/\d+$/);
    const fiche = page.url();
    await page.getByRole('button', { name: commun.connexion.quitter }).click();
    await expect(page.getByRole('heading', { name: commun.connexion.titre })).toBeVisible();

    await connecter(page, langue, 'responsable');
    await page.goto(fiche);
    await page.getByRole('button', { name: t.position.valider, exact: true }).click();
    await expect(page.getByText(t.position.courante).first()).toBeVisible();
    await sansCle(page, 'fiche à valider');
    await verifier(page, 'fiche à valider');
    await page.getByRole('button', { name: i.action.valider, exact: true }).click();
    await page.getByRole('button', { name: i.validation.confirmer }).click();
    await expect(page.getByText(/5EM1GSFD10452[78]126/).first()).toBeVisible();
    await sansCle(page, 'fiche validée');
    await verifier(page, 'fiche validée');
  });
}
