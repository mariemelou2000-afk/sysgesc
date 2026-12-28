export interface Compte {
  etat: 'ACTIF' | 'EN_ATTENTE' | 'SUSPENDU';
  motif_suspension: string | null;
  nom: string;
  prenom: string | null;
  email: string;
  email_verifie: boolean;
  telephone: string | null;
  identite_mode: 'AUTO' | 'MANUEL' | null;
  identite_le: string | null;
  cree_le: string;
  derniere_connexion_le: string | null;
  provisoire_expire_le: string | null;
}

export interface EtatCompte {
  etablissement: { id: number; nom: string };
  eligible: boolean;
  compte: Compte | null;
}
