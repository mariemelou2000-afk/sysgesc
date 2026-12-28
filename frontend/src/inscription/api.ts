/** Avancement gardé par le serveur : la page reprend où elle en était. */
export interface Avancement {
  etape: 'identification' | 'code' | 'compte' | 'confirmation';
  /** Adresse masquée où le code est parti. */
  contact: string | null;
  reference_requise: boolean;
  code_requis: boolean;
}

export const CLE_INSCRIPTION = ['inscription'];
