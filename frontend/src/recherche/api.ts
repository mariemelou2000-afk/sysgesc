import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { ecrire, ErreurApi, lire } from '../api/client';
import { CLE_ETABLISSEMENTS, RACINE, type StatutDossier } from '../etablissements/api';
import type { Etat } from './etat';
import type { Catalogue, ChampFiltrable } from './filtres';

export interface Colonne {
  code: string;
  libelle: string;
  type: ChampFiltrable['type'];
}

export interface Ligne {
  id: number;
  nom: string;
  matricule: string | null;
  statut_dossier: StatutDossier;
  /** Par code de colonne, déjà dans la langue de l'utilisateur ; `null` : non renseigné. Dates en AAAA-MM-JJ. */
  valeurs: Partial<Record<string, string | number | null>>;
}

export interface Resultat {
  colonnes: Colonne[];
  lignes: Ligne[];
  total: number;
  page: number;
  pages: number;
  par_page: number;
}

export interface ChoixColonnes {
  colonnes: Colonne[];
  choisies: string[];
  par_defaut: string[];
  lignes_par_page: number[];
}

/** Ce que le serveur attend d'une recherche, pour la liste, la carte et l'export. */
export const criteres = ({ mots, filtre, aValider }: Etat) => ({ recherche: mots, filtre, a_valider: aValider });

export const CLE_RECHERCHE = [...CLE_ETABLISSEMENTS, 'recherche'];
const COLONNES = `${RACINE}/colonnes`;

export function useRecherche(etat: Etat) {
  const demande = { ...criteres(etat), tri: etat.tri, decroissant: etat.decroissant, page: etat.page, par_page: etat.parPage };
  return useQuery({
    queryKey: [...CLE_RECHERCHE, demande],
    queryFn: () => ecrire<Resultat>('POST', `${RACINE}/recherche`, demande),
    placeholderData: keepPreviousData,
    // Une recherche refusée le serait encore : dire tout de suite pourquoi.
    retry: (essais, erreur) => essais < 3 && !(erreur instanceof ErreurApi && erreur.statut !== undefined && erreur.statut < 500),
  });
}

export function useCatalogue() {
  return useQuery({ queryKey: ['filtres', 'catalogue'], queryFn: () => lire<Catalogue>('/filtres/catalogue'), staleTime: 60_000 });
}

export const CLE_COLONNES = ['filtres', 'colonnes'];

export function useColonnes() {
  return useQuery({ queryKey: CLE_COLONNES, queryFn: () => lire<ChoixColonnes>(COLONNES) });
}

export const enregistrerColonnes = (colonnes: string[]) => ecrire<ChoixColonnes>('PUT', COLONNES, { colonnes });
