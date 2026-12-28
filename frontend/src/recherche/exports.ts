import { useQuery } from '@tanstack/react-query';
import { lire } from '../api/client';

export interface Export {
  id: number;
  format: 'csv' | 'xlsx';
  statut: 'EN_COURS' | 'PRET' | 'ERREUR' | 'EXPIRE';
  nombre_lignes: number | null;
  cree_le: string;
  expire_le: string;
}

export const FORMATS = ['xlsx', 'csv'] as const;
export const RACINE_EXPORTS = '/exports';
export const CLE_EXPORTS = ['exports'];

export const useExports = () =>
  useQuery({
    queryKey: CLE_EXPORTS,
    queryFn: () => lire<Export[]>(RACINE_EXPORTS),
    // La tâche planifiée passe chaque minute.
    refetchInterval: ({ state }) => (state.data?.some(({ statut }) => statut === 'EN_COURS') ? 15_000 : false),
  });

export const adresseFichier = ({ id }: Export) => `/api${RACINE_EXPORTS}/${String(id)}/fichier`;

export function telecharger(fichier: Export): void {
  const lien = document.createElement('a');
  lien.href = adresseFichier(fichier);
  lien.download = '';
  lien.click();
}
