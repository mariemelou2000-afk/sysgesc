export const LANGUES = ['fr', 'en'] as const;
export type Langue = (typeof LANGUES)[number];
export const LANGUE_PAR_DEFAUT: Langue = 'fr';

// Cookie lu aussi par le serveur (LangueListener) : l'interface et l'API ont la même langue.
const COOKIE = 'langue';
const UN_AN = 60 * 60 * 24 * 365;

export function estLangue(valeur: string | undefined): valeur is Langue {
  return LANGUES.some((langue) => langue === valeur);
}

/** Choix enregistré, sinon langue du navigateur, sinon français (RG-93). */
export function detecterLangue(
  cookies = document.cookie,
  navigateur: readonly string[] = navigator.languages,
): Langue {
  const choix = cookies
    .split('; ')
    .find((cookie) => cookie.startsWith(`${COOKIE}=`))
    ?.slice(COOKIE.length + 1);
  if (estLangue(choix)) {
    return choix;
  }
  return (
    navigateur.map((code) => code.toLowerCase().split('-')[0]).find(estLangue) ?? LANGUE_PAR_DEFAUT
  );
}

export function enregistrerLangue(langue: Langue): void {
  const securise = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie = `${COOKIE}=${langue}; Path=/; Max-Age=${String(UN_AN)}; SameSite=Lax${securise}`;
}
