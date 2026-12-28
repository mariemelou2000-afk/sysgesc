/** Degrés décimaux saisis avec une virgule ou un point. */
export const DEGRES = String.raw`\s*\d{1,2}([.,]\d+)?\s*`;
const COMPLET = new RegExp(`^${DEGRES}$`);

export function nombre(saisie: string): number | null {
  return COMPLET.test(saisie) ? Number(saisie.trim().replace(',', '.')) : null;
}
