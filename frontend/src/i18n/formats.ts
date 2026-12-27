import type { Langue } from './langue';

const FUSEAU = 'Africa/Douala';

// L'ordre jour/mois/année est le même dans les deux langues (docs/10 §4.1).
const REGIONS: Record<Langue, string> = { fr: 'fr-FR', en: 'en-GB' };

export function formaterDate(date: Date, langue: Langue): string {
  return new Intl.DateTimeFormat(REGIONS[langue], {
    timeZone: FUSEAU,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(date);
}

export function formaterDateHeure(date: Date, langue: Langue): string {
  const heure = new Intl.DateTimeFormat(REGIONS[langue], {
    timeZone: FUSEAU,
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
  return `${formaterDate(date, langue)} ${heure}`;
}

export function formaterNombre(nombre: number, langue: Langue): string {
  return new Intl.NumberFormat(REGIONS[langue]).format(nombre);
}

/** AAAA-MM-JJ au Cameroun : valeur d'un champ de type date. */
export function aujourdhui(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: FUSEAU }).format(new Date());
}

/** Date sans heure reçue en AAAA-MM-JJ. */
export function formaterJour(jour: string, langue: Langue): string {
  return formaterDate(new Date(`${jour}T12:00:00Z`), langue);
}
