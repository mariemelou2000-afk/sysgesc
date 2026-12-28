import { useQuery } from '@tanstack/react-query';
import { lire } from '../api/client';

export interface ResumeImport {
  id: number;
  nom: string;
  statut: 'DEPOSE' | 'EN_COURS' | 'TERMINE' | 'ECHEC';
  /** Dernier traitement lancé : simulation, ou exécution. */
  simulation: boolean;
  nombre_lignes: number;
  /** Dernière ligne traitée. */
  position: number;
  auteur: string;
  cree_le: string;
  termine_le: string | null;
}

export interface ColonneFichier {
  position: number;
  entete: string;
  /** `null` : colonne ignorée. */
  champ: string | null;
  exemple: string;
}

export interface DetailImport extends ResumeImport {
  avertissements: string[];
  colonnes: ColonneFichier[];
  champs: { code: string; libelle: string; indispensable: boolean }[];
  /** Libellés des colonnes indispensables que rien ne désigne encore. */
  manquantes: string[];
}

export const RACINE = '/imports';
export const CLE_IMPORTS = ['imports'];
export const cleImport = (id: string | number) => [...CLE_IMPORTS, String(id)];

export function useImports() {
  return useQuery({ queryKey: CLE_IMPORTS, queryFn: () => lire<ResumeImport[]>(RACINE) });
}

export function useImport(id: string) {
  return useQuery({ queryKey: cleImport(id), queryFn: () => lire<DetailImport>(`${RACINE}/${id}`) });
}

/** Un seul mot pour l'utilisateur : le traitement et son avancement. */
export function etat({ statut, simulation }: ResumeImport) {
  switch (statut) {
    case 'EN_COURS':
      return simulation ? 'SIMULATION' : 'EXECUTION';
    case 'TERMINE':
      return simulation ? 'SIMULE' : 'IMPORTE';
    default:
      return statut;
  }
}
