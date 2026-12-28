import type { TFunction } from 'i18next';
import { formaterCoordonnee, formaterJour, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';

/** Arbre envoyé au serveur (src/Recherche/Requete/Criteres.php), qui le contrôle entièrement. */
export interface Filtre {
  champ: string;
  operateur: Operateur;
  valeur?: unknown;
}
export type Combinaison = 'ET' | 'OU' | 'NON';
export interface Groupe {
  groupe: Combinaison;
  elements: Noeud[];
}
export type Noeud = Filtre | Groupe;

export type Operateur =
  | 'contient' | 'commence_par' | 'egal' | 'different' | 'parmi' | 'hors' | 'un' | 'tous' | 'aucun' | 'oui' | 'non' | 'minimum'
  | 'maximum' | 'entre' | 'avant' | 'apres' | 'derniers_jours' | 'derniers_mois' | 'rayon' | 'rectangle' | 'vide' | 'rempli';

export interface ChampFiltrable {
  code: string;
  libelle: string;
  type: 'TEXTE' | 'LISTE' | 'MULTI' | 'BOOLEEN' | 'NOMBRE' | 'DATE' | 'GEO';
  operateurs: Operateur[];
  /** Clé dans `listes`. */
  liste: string | null;
}
export interface ValeurListe {
  code: string;
  libelle: string;
  groupe: string | null;
}
export interface Catalogue {
  groupes: { code: string; libelle: string; champs: ChampFiltrable[] }[];
  listes: Record<string, ValeurListe[]>;
}

export const estGroupe = (noeud: Noeud): noeud is Groupe => 'groupe' in noeud;
export const trouverChamp = (catalogue: Catalogue, code: string) =>
  catalogue.groupes.flatMap(({ champs }) => champs).find((champ) => champ.code === code);

/** Conditions que l'on peut retirer une à une. */
export function conditions(filtre: Noeud | null): Noeud[] {
  if (!filtre) {
    return [];
  }
  return estGroupe(filtre) && filtre.groupe === 'ET' ? filtre.elements : [filtre];
}

export function reunir(elements: Noeud[]): Noeud | null {
  return elements.length === 0 ? null : { groupe: 'ET', elements };
}

/** Saisie attendue pour une comparaison. */
export type Forme = 'aucune' | 'texte' | 'nombre' | 'nombres' | 'date' | 'dates' | 'duree' | 'liste' | 'rayon' | 'rectangle';

export function formeDe(champ: ChampFiltrable, operateur: Operateur): Forme {
  switch (operateur) {
    case 'oui':
    case 'non':
    case 'vide':
    case 'rempli':
      return 'aucune';
    case 'rayon':
    case 'rectangle':
      return operateur;
    case 'derniers_jours':
    case 'derniers_mois':
      return 'duree';
    default:
  }
  if (champ.liste) {
    return 'liste';
  }
  if (champ.type === 'DATE') {
    return operateur === 'entre' ? 'dates' : 'date';
  }
  if (champ.type === 'NOMBRE') {
    return operateur === 'entre' ? 'nombres' : 'nombre';
  }
  return 'texte';
}

// --- Brouillon : ce que le formulaire modifie, avec des textes partout et une clé par élément ---

export interface FiltreSaisi {
  cle: number;
  champ: string;
  operateur: Operateur;
  textes: Partial<Record<string, string>>;
  codes: string[];
  /** Proposé d'office, encore vide : il ne compte pas tant qu'il n'est pas rempli. */
  propose: boolean;
}
export interface GroupeSaisi {
  cle: number;
  groupe: Combinaison;
  elements: (FiltreSaisi | GroupeSaisi)[];
}
export type Saisi = FiltreSaisi | GroupeSaisi;

export const estGroupeSaisi = (element: Saisi): element is GroupeSaisi => 'groupe' in element;

let derniereCle = 0;
export const nouvelleCle = () => (derniereCle += 1);

export const nouveauFiltre = (champ: ChampFiltrable, propose = false): FiltreSaisi => ({
  cle: nouvelleCle(), champ: champ.code, operateur: champ.operateurs[0] ?? 'rempli', textes: {}, codes: [], propose,
});

const enTexte = (valeur: unknown) => (typeof valeur === 'string' || typeof valeur === 'number' ? String(valeur) : '');

export function saisir(noeud: Noeud): Saisi {
  if (estGroupe(noeud)) {
    return { cle: nouvelleCle(), groupe: noeud.groupe, elements: noeud.elements.map(saisir) };
  }
  const { champ, operateur, valeur } = noeud;
  const textes: FiltreSaisi['textes'] = {};
  if (typeof valeur === 'object' && valeur !== null && !Array.isArray(valeur)) {
    for (const [nom, v] of Object.entries(valeur)) {
      textes[nom] = nom === 'rayon_m' ? enTexte(Number(v) / 1000) : enTexte(v);
    }
  } else {
    textes['valeur'] = enTexte(valeur);
  }
  return {
    cle: nouvelleCle(), champ, operateur, textes, propose: false,
    codes: Array.isArray(valeur) ? valeur.filter((code): code is string => typeof code === 'string') : [],
  };
}

/** Arbre du brouillon, sans ce qui n'est pas rempli ; `null` : aucun filtre. */
export function arbre(saisi: Saisi, catalogue: Catalogue): Noeud | null {
  if (estGroupeSaisi(saisi)) {
    const elements = saisi.elements.map((element) => arbre(element, catalogue)).filter((element) => element !== null);
    return elements.length === 0 ? null : { groupe: saisi.groupe, elements };
  }
  const champ = trouverChamp(catalogue, saisi.champ);
  if (!champ) {
    return null;
  }
  const valeur = valeurDe(saisi, formeDe(champ, saisi.operateur));
  return valeur === undefined ? null : { champ: saisi.champ, operateur: saisi.operateur, ...(valeur !== null && { valeur }) };
}

export const NOMS_VALEURS: Record<Forme, string[]> = {
  aucune: [], liste: [], texte: ['valeur'], nombre: ['valeur'], duree: ['valeur'], date: ['valeur'],
  nombres: ['de', 'a'], dates: ['de', 'a'], rayon: ['latitude', 'longitude', 'rayon_m'], rectangle: ['sud', 'nord', 'ouest', 'est'],
};

/** `undefined` : incomplet ; `null` : cette comparaison n'attend rien. */
function valeurDe({ textes, codes, propose }: FiltreSaisi, forme: Forme): unknown {
  if (forme === 'aucune') {
    return propose ? undefined : null;
  }
  if (forme === 'liste') {
    return codes.length === 0 ? undefined : codes;
  }
  const noms = NOMS_VALEURS[forme];
  const lus = noms.map((nom) => {
    const texte = (textes[nom] ?? '').trim().replace(',', '.');
    if (texte === '' || forme === 'date' || forme === 'dates') {
      return texte;
    }
    return forme === 'texte' ? (textes[nom] ?? '').trim() : Number(texte) * (nom === 'rayon_m' ? 1000 : 1);
  });
  if (lus.some((lu) => lu === '' || Number.isNaN(lu))) {
    return undefined;
  }
  return noms[0] === 'valeur' ? lus[0] : Object.fromEntries(noms.map((nom, rang) => [nom, lus[rang]]));
}

// --- Résumé lisible ---

type Textes = TFunction<'recherche'>;

export function resumer(noeud: Noeud, catalogue: Catalogue | undefined, t: Textes, langue: Langue): string {
  if (estGroupe(noeud)) {
    return t(`resume.${noeud.groupe}`, { conditions: noeud.elements.map((e) => resumer(e, catalogue, t, langue)).join(' ; ') });
  }
  const champ = catalogue && trouverChamp(catalogue, noeud.champ);
  return champ
    ? t('resume.filtre', { champ: champ.libelle, comparaison: resumerValeur(noeud, champ, catalogue, t, langue) })
    : noeud.champ;
}

export function resumerValeur({ operateur, valeur }: Filtre, champ: ChampFiltrable, catalogue: Catalogue, t: Textes, langue: Langue): string {
  const comparaison = t(`operateur.${operateur}`);
  const parties = (typeof valeur === 'object' && valeur !== null ? valeur : {}) as Record<string, unknown>;
  const afficher = (v: unknown) => {
    if (typeof v === 'number') {
      // Une année ne prend pas d'espace.
      return v >= 1800 && v < 2200 ? String(v) : formaterNombre(v, langue);
    }
    return typeof v === 'string' ? (champ.type === 'DATE' ? formaterJour(v, langue) : v) : '';
  };
  switch (formeDe(champ, operateur)) {
    case 'aucune':
      return comparaison;
    case 'liste': {
      const codes = Array.isArray(valeur) ? (valeur as string[]) : [];
      const libelles = codes.map((code) => catalogue.listes[champ.liste ?? '']?.find((v) => v.code === code)?.libelle ?? code).join(', ');
      return operateur === 'parmi' || operateur === 'un' ? libelles : t('resume.valeur', { comparaison, valeur: libelles });
    }
    case 'nombres':
    case 'dates':
      return t('resume.entre', { de: afficher(parties['de']), a: afficher(parties['a']) });
    case 'duree':
      return t(operateur === 'derniers_jours' ? 'resume.jours' : 'resume.mois', { nombre: afficher(valeur) });
    case 'rayon':
      return t('resume.rayon', {
        rayon: formaterNombre(Number(parties['rayon_m']) / 1000, langue),
        latitude: formaterCoordonnee(Number(parties['latitude']), langue),
        longitude: formaterCoordonnee(Number(parties['longitude']), langue),
      });
    case 'rectangle':
      return t('resume.rectangle');
    default:
      return t('resume.valeur', { comparaison, valeur: afficher(valeur) });
  }
}
