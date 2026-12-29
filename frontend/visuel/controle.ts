import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

// 320 px est toléré, sans être une largeur de référence : contrôles seulement, sans capture.
const LARGEUR_SANS_CAPTURE = '320';

/** Débordement, zones tactiles et accessibilité (WCAG 2.1 AA). */
export async function verifier(page: Page, nom: string) {
  const debordement = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(debordement, `${nom} : défilement horizontal`).toBe(0);

  const tropPetits = await page
    .locator('a, button, input:not([aria-hidden] input), select')
    .filter({ visible: true })
    .evaluateAll((elements) =>
      elements
        .map((element) => ({ texte: element.outerHTML.slice(0, 80), cadre: element.getBoundingClientRect() }))
        .filter(({ cadre }) => cadre.width < 44 || cadre.height < 44)
        .map(({ texte }) => texte),
    );
  expect(tropPetits, `${nom} : zones tactiles de moins de 44 px`).toEqual([]);

  const { violations } = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  expect(
    violations.map(({ id, nodes }) => `${id} : ${nodes.map((n) => n.html).join(' | ')}`),
    `${nom} : accessibilité`,
  ).toEqual([]);
}

/** Les mêmes contrôles, puis une capture. */
export async function controler(page: Page, nom: string) {
  await verifier(page, nom);

  if (test.info().project.name !== LARGEUR_SANS_CAPTURE) {
    await expect(page).toHaveScreenshot(`${nom}.png`);
  }
}
