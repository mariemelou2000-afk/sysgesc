import { estGroupe, type Noeud } from './filtres';

/** Ce que l'adresse garde d'une recherche : elle se partage et survit au retour depuis une fiche. */
export interface Etat {
  aValider: boolean;
  mots: string;
  filtre: Noeud | null;
  tri: string;
  decroissant: boolean;
  page: number;
  parPage: number | null;
  /** Lien coupé ou modifié à la main. */
  illisible: boolean;
}

export const TRI_PAR_DEFAUT = 'NOM';

/**
 * Tout est placé après « # » : cette partie n'est jamais envoyée au serveur, ni écrite dans ses journaux. Un filtre
 * peut porter le nom d'une personne. Seul « ?a_valider=1 » reste dans l'adresse : des notifications y mènent.
 */
export function lireEtat({ search, hash }: { search: string; hash: string }): Etat {
  const parametres = new URLSearchParams(hash.replace(/^#/, ''));
  const entier = (nom: string) => {
    const lu = Number(parametres.get(nom));
    return Number.isInteger(lu) && lu > 0 ? lu : null;
  };
  const tri = parametres.get('tri') ?? TRI_PAR_DEFAUT;
  const { filtre, illisible } = lireFiltre(parametres.get('f'));
  return {
    aValider: new URLSearchParams(search).has('a_valider'),
    mots: parametres.get('q') ?? '',
    filtre,
    tri: tri.replace(/^-/, ''),
    decroissant: tri.startsWith('-'),
    page: entier('page') ?? 1,
    parPage: entier('par'),
    illisible,
  };
}

export function ecrireEtat({ aValider, mots, filtre, tri, decroissant, page, parPage }: Etat): { search: string; hash: string } {
  const parametres = new URLSearchParams();
  if (mots !== '') {
    parametres.set('q', mots);
  }
  if (filtre) {
    parametres.set('f', JSON.stringify(filtre));
  }
  if (tri !== TRI_PAR_DEFAUT || decroissant) {
    parametres.set('tri', (decroissant ? '-' : '') + tri);
  }
  if (parPage) {
    parametres.set('par', String(parPage));
  }
  if (page > 1) {
    parametres.set('page', String(page));
  }
  const hash = parametres.toString();
  return { search: aValider ? '?a_valider=1' : '', hash: hash && `#${hash}` };
}

function lireFiltre(texte: string | null): { filtre: Noeud | null; illisible: boolean } {
  if (texte === null) {
    return { filtre: null, illisible: false };
  }
  try {
    const lu: unknown = JSON.parse(texte);
    return estNoeud(lu) ? { filtre: lu, illisible: false } : { filtre: null, illisible: true };
  } catch {
    return { filtre: null, illisible: true };
  }
}

/** La forme seulement : le serveur contrôle les champs, les comparaisons et les valeurs. */
function estNoeud(lu: unknown): lu is Noeud {
  if (typeof lu !== 'object' || lu === null) {
    return false;
  }
  const noeud = lu as Noeud;
  return estGroupe(noeud)
    ? ['ET', 'OU', 'NON'].includes(noeud.groupe) && Array.isArray(noeud.elements) && noeud.elements.every(estNoeud)
    : typeof noeud.champ === 'string' && typeof noeud.operateur === 'string';
}
