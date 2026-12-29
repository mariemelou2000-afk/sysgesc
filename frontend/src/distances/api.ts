import { useQuery } from '@tanstack/react-query';
import { ecrire } from '../api/client';
import type { Point } from '../carte/creerCarte';
import { RACINE } from '../etablissements/api';
import type { Resultat } from '../recherche/api';

export interface Lieu extends Point {
  id: number | null;
  nom: string | null;
  matricule: string | null;
  type: string | null;
  ordre: string | null;
  statut: string | null;
}
export type LieuDemande = { etablissement: number } | Point;
export interface Trajet {
  points: Lieu[];
  /** Mètres. */
  segments: number[];
  total: number;
}
export interface Matrice {
  etablissements: (Lieu & { id: number; nom: string })[];
  distances: number[][];
}

export const RACINE_DISTANCES = '/distances';
export const MATRICE_MAXIMUM = 20;

export const useTrajet = (points: LieuDemande[]) =>
  useQuery({ queryKey: ['distances', points], queryFn: () => ecrire<Trajet>('POST', RACINE_DISTANCES, { points }), enabled: points.length > 1, retry: false });

export const useMatrice = (etablissements: number[]) =>
  useQuery({ queryKey: ['distances', 'matrice', etablissements], queryFn: () => ecrire<Matrice>('POST', `${RACINE_DISTANCES}/matrice`, { etablissements }), enabled: etablissements.length > 1, retry: false });

/** Seulement les établissements placés sur la carte : les autres ne se mesurent pas. */
export const chercherPlaces = (recherche: string) =>
  ecrire<Resultat>('POST', `${RACINE}/recherche`, { recherche, filtre: { champ: 'POSITION', operateur: 'un', valeur: ['VALIDEE'] }, colonnes: ['ARRONDISSEMENT'] });
