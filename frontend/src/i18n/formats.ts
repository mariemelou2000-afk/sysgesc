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

/** À 10 m près : mètres sous un kilomètre, kilomètres au-delà. */
export function formaterDistance(metres: number, langue: Langue): string {
  const arrondie = Math.round(metres / 10) * 10;
  return arrondie < 1000 ? `${String(arrondie)} m` : `${new Intl.NumberFormat(REGIONS[langue], { maximumFractionDigits: 2 }).format(arrondie / 1000)} km`;
}

/** Degrés décimaux, à une dizaine de centimètres près. */
export function formaterCoordonnee(degres: number, langue: Langue): string {
  return new Intl.NumberFormat(REGIONS[langue], { maximumFractionDigits: 6 }).format(degres);
}

/** Poids d'un fichier, arrondi. */
export function formaterTaille(octets: number, langue: Langue): string {
  const enMo = octets >= 1_000_000;
  return new Intl.NumberFormat(REGIONS[langue], {
    style: 'unit',
    unit: enMo ? 'megabyte' : 'kilobyte',
    maximumFractionDigits: enMo ? 1 : 0,
  }).format(enMo ? octets / 1_000_000 : Math.max(1, octets / 1000));
}

/** AAAA-MM-JJ au Cameroun : valeur d'un champ de type date. */
export function aujourdhui(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: FUSEAU }).format(new Date());
}

/** Date sans heure reçue en AAAA-MM-JJ. */
export function formaterJour(jour: string, langue: Langue): string {
  return formaterDate(new Date(`${jour}T12:00:00Z`), langue);
}
