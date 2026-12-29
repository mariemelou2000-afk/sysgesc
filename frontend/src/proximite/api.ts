import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { ecrire, lire } from '../api/client';
import type { Point } from '../carte/creerCarte';
import { CLE_ETABLISSEMENTS } from '../etablissements/api';

export type TypeCentre = 'ETABLISSEMENT' | 'POINT' | 'MA_POSITION';
export type Listes = 'secteurs' | 'ordres' | 'types' | 'sous_systemes' | 'statuts';

export interface OptionsProximite {
  /** Recherches encore possibles aujourd'hui pour ce compte. */
  restantes: number;
  rayon_minimum_m: number;
  rayon_defaut_m: number;
  rayon_maximum_m: number;
  /** Libellés des statuts absents des résultats, sauf demande contraire. */
  statuts_ecartes: string[];
  filtres: Record<Listes, { code: string; libelle: string }[]>;
}

/** Hors du périmètre, le serveur n'envoie pas d'identifiant : aucun lien n'est possible (RG-106). */
export interface Voisin extends Point {
  id?: number;
  nom: string;
  matricule: string | null;
  type: string;
  ordre: string;
  secteur: string;
  sous_systeme: string | null;
  statut: string;
  distance: number;
  hors_perimetre: boolean;
  /** Dossier d'un établissement privé : voisin privé de même type et de même sous-système. */
  concurrent?: boolean;
}

export interface Voisinage {
  rayon_m: number;
  total: number;
  resultats: Voisin[];
  sans_position: {
    approximatif: boolean;
    arrondissement: string;
    nombre_arrondissement: number;
    departement: string;
    nombre_departement: number;
  } | null;
}
export interface ReponseProximite extends Voisinage {
  centre: (Point & { id: number; nom: string }) | null;
  restantes: number;
  /** À rendre avec la même demande pour l'exporter sans que cela compte comme une autre recherche. */
  jeton: string;
}

export type DemandeProximite = { rayon_m: number; inactifs: boolean } & Partial<Record<Listes, string[]>> &
  ({ centre: 'ETABLISSEMENT'; etablissement: number } | ({ centre: 'POINT' | 'MA_POSITION' } & Point));

export const RACINE_PROXIMITE = '/proximite';

export const CLE_OPTIONS_PROXIMITE = ['proximite', 'options'];
export const useOptionsProximite = () => useQuery({ queryKey: CLE_OPTIONS_PROXIMITE, queryFn: () => lire<OptionsProximite>(RACINE_PROXIMITE) });

export const cleVerification = (id: number) => [...CLE_ETABLISSEMENTS, String(id), 'proximite'];

/** Rien n'est gardé après l'écran : la demande peut porter la position de la personne. */
export const useProximite = (demande: DemandeProximite | null) =>
  useQuery({
    queryKey: ['proximite', demande],
    queryFn: async ({ client }) => {
      const reponse = await ecrire<ReponseProximite>('POST', RACINE_PROXIMITE, demande);
      client.setQueryData<OptionsProximite>(CLE_OPTIONS_PROXIMITE, (options) => options && { ...options, restantes: reponse.restantes });
      return reponse;
    },
    enabled: demande !== null,
    placeholderData: keepPreviousData,
    gcTime: 0,
    staleTime: Infinity,
    retry: false,
  });

/** Un curseur régulier serait trop grossier près du kilomètre : chaque cran est un rayon utile. */
export function crans(minimum: number, maximum: number): number[] {
  const crans: number[] = [];
  for (let rayon = minimum; rayon < maximum; ) {
    crans.push(rayon);
    rayon += rayon < 1000 ? 100 : rayon < 5000 ? 500 : rayon < 10_000 ? 1000 : 5000;
  }
  return [...crans, maximum];
}
