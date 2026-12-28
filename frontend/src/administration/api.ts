import { useQuery, type QueryClient } from '@tanstack/react-query';
import { lire } from '../api/client';

export interface Champ {
  nom: string;
  libelle: string;
  type: 'texte' | 'nombre' | 'booleen' | 'choix' | 'lien' | 'liens';
  requis: boolean;
  longueur: number | null;
  /** Liste liée. */
  liste: string | null;
  choix: { code: string; libelle: string }[];
}

export interface DescriptionListe {
  nom: string;
  libelle: string;
  groupe: string;
  libelle_groupe: string;
  nombre: number;
  a_verifier: number;
  traductions_manquantes: number;
  champs: Champ[];
  /** Faux : les éléments sont créés par la plateforme. */
  ajout: boolean;
}

export interface Lien {
  id: number;
  code: string;
  libelle: string;
}

export type Valeur = string | number | boolean | Lien | Lien[] | null;

export interface Element extends Lien {
  libelle_fr: string;
  libelle_en: string | null;
  traduction_manquante: boolean;
  actif: boolean;
  a_verifier: boolean;
  note: string | null;
  initial: boolean;
  utilisations: number;
  code_modifiable: boolean;
  supprimable: boolean;
  champs: Record<string, Valeur | undefined>;
}

export interface PageListe {
  liste: DescriptionListe;
  elements: Element[];
  total: number;
  page: number;
  pages: number;
}

export const CLE_REFERENTIELS = ['referentiels'];
export const RACINE = '/admin/referentiels';

export function useListes() {
  return useQuery({
    queryKey: CLE_REFERENTIELS,
    queryFn: () => lire<DescriptionListe[]>(RACINE),
  });
}

export function usePageListe(liste: string, parametres: string) {
  return useQuery({
    queryKey: [...CLE_REFERENTIELS, liste, parametres],
    queryFn: () => lire<PageListe>(`${RACINE}/${liste}?${parametres}`),
  });
}

export function useChoix(liste: string) {
  return useQuery({
    queryKey: [...CLE_REFERENTIELS, liste, 'choix'],
    queryFn: () => lire<(Lien & { actif: boolean })[]>(`${RACINE}/${liste}/choix`),
  });
}

export interface ApercuCodes {
  listes: { nom: string; libelle: string; nombre: number; sans_code: number }[];
  /** De la plus récente à la plus ancienne. */
  versions: { numero: number; commentaire: string | null; auteur: string | null; cree_le: string }[];
}

export interface Reference {
  id: number;
  libelle: string;
  actif: boolean;
}

export interface SpecialiteClassee extends Reference {
  code: string;
  acronyme: string;
  /** Code, acronymes et libellés dans les deux langues. */
  recherche: string;
  a_verifier: boolean;
  natures: number[];
}

export const RACINE_SPECIALITES = '/admin/specialites';

export function useSpecialites() {
  return useQuery({
    queryKey: [...CLE_REFERENTIELS, 'classement'],
    queryFn: () =>
      lire<{ specialites: SpecialiteClassee[]; natures: Reference[] }>(RACINE_SPECIALITES),
  });
}

export interface EtatSequence {
  initialisee: boolean;
  /** Dernier numéro d'ordre attribué. */
  derniere_valeur: number;
  maximum: number;
  /** Numéro à partir duquel les super-administrateurs sont prévenus. */
  seuil_alerte: number;
  origine: 'IMPORT' | 'MANUELLE' | null;
  motif: string | null;
  auteur: string | null;
  initialisee_le: string | null;
  import_en_cours: boolean;
  import_interrompu: boolean;
  /** Tirée des matricules importés ; `null` : la séquence les couvre déjà. */
  proposition: {
    valeur: number;
    importes: number;
    fichiers: string[];
    plus_grands: { etablissement: number; nom: string; matricule: string; numero: number }[];
    /** Numéros très au-dessus des autres, à vérifier. */
    isoles: number[];
  } | null;
  /** Importés hors format ; `plus_grand` : numéro lisible, laissé hors du calcul. */
  non_conformes: { nombre: number; plus_grand: number | null };
}

export const ADRESSE_SEQUENCE = '/admin/sequence';
const CLE_SEQUENCE = ['sequence'];

export function useSequence() {
  return useQuery({ queryKey: CLE_SEQUENCE, queryFn: () => lire<EtatSequence>(ADRESSE_SEQUENCE) });
}

const CLE_RAPPEL = ['sequence-initialisee'];

/** Pour le rappel seulement : l'état complet demande plusieurs calculs. */
export function useSequenceInitialisee(active: boolean) {
  return useQuery({
    queryKey: CLE_RAPPEL,
    queryFn: () => lire<Pick<EtatSequence, 'initialisee'>>(`${ADRESSE_SEQUENCE}/etat`),
    enabled: active,
  });
}

/** Après une écriture : l'écran et le rappel changent ensemble. */
export function recevoirSequence(requetes: QueryClient, etat: EtatSequence) {
  requetes.setQueryData(CLE_SEQUENCE, etat);
  requetes.setQueryData(CLE_RAPPEL, { initialisee: etat.initialisee });
}

export interface Combinaison {
  type_enseignement: number;
  natures: number[];
  libelle: string;
}

export interface ReglesType {
  regles: { id: number; libelle: string; code_matricule: string }[];
  /** `combinaisons` peut être plus court que `total`. */
  sans_regle: { total: number; combinaisons: Combinaison[] };
  types: { id: number; libelle: string; necessite_natures: boolean }[];
  natures: { id: number; libelle: string }[];
}

export interface CodeElement {
  id: number;
  libelle: string;
  code_matricule: string | null;
  longueur_minimale: number;
  longueur_maximale: number;
  /** Établissements immatriculés avec la valeur actuelle (RG-72). */
  etablissements: number;
  avertissements: string[];
  version: number;
}

export const RACINE_CODES = '/admin/codes';
// Sous la clé des référentiels : ajouter un élément porteur d'un code crée aussi une version.
const CLE_CODES = [...CLE_REFERENTIELS, 'codes'];

export function useApercuCodes() {
  return useQuery({ queryKey: CLE_CODES, queryFn: () => lire<ApercuCodes>(RACINE_CODES) });
}

export function useReglesType() {
  return useQuery({
    queryKey: [...CLE_CODES, 'regles'],
    queryFn: () => lire<ReglesType>(`${RACINE_CODES}/regles`),
  });
}

export function useCode(liste: string, id: string) {
  return useQuery({
    queryKey: [...CLE_CODES, liste, id],
    queryFn: () => lire<CodeElement>(`${RACINE_CODES}/${liste}/${id}`),
    gcTime: 0,
  });
}

export function useElement(liste: string, id: string | undefined) {
  return useQuery({
    queryKey: [...CLE_REFERENTIELS, liste, 'element', id],
    queryFn: () => lire<Element>(`${RACINE}/${liste}/elements/${id ?? ''}`),
    enabled: id !== undefined,
    // Toujours relu à l'ouverture : le formulaire ne doit pas partir de valeurs dépassées.
    gcTime: 0,
  });
}
