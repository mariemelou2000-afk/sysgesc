import { useQuery } from '@tanstack/react-query';
import { lire } from '../api/client';

/** Petit calcul demandé au navigateur, contre les robots ; ne sert qu'une fois. */
export interface Defi {
  sel: string;
  /** Premiers bits à zéro de l'empreinte. */
  bits: number;
  /** Délai minimal avant l'envoi. */
  secondes: number;
}

/** Avancement gardé par le serveur : la page reprend où elle en était. */
export interface Avancement {
  etape: 'identification' | 'code' | 'compte' | 'confirmation';
  /** Adresse masquée où le code est parti. */
  contact: string | null;
  reference_requise: boolean;
  code_requis: boolean;
  demande_manuelle: boolean;
  defi: Defi;
}

export const CLE_INSCRIPTION = ['inscription'];

/** Le défi ne sert qu'une fois : il n'est renouvelé qu'à l'ouverture de la page ou après un essai refusé. */
export const useAvancement = () =>
  useQuery({ queryKey: CLE_INSCRIPTION, queryFn: () => lire<Avancement>('/inscription'), retry: false, refetchOnWindowFocus: false, refetchOnReconnect: false });
