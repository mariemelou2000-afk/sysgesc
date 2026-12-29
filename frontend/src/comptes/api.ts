export interface Compte {
  etat: 'ACTIF' | 'EN_ATTENTE' | 'SUSPENDU';
  /** Compte ouvert, ou demande approuvée dont le lien n'arrive pas. */
  provisoire_possible: boolean;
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

/** Même adresse pour l'écran et pour l'API. */
export const DEMANDES = '/demandes-compte';
export const CLE_DEMANDES = ['demandes-compte'];

export interface ResumeDemande {
  id: number;
  statut: 'EN_ATTENTE' | 'APPROUVEE' | 'REJETEE' | 'EXPIREE';
  cree_le: string;
  etablissement: { id: number; nom: string; matricule: string | null };
}

export interface PageDemandes {
  demandes: ResumeDemande[];
  total: number;
  page: number;
  pages: number;
}

export interface DetailDemande extends ResumeDemande {
  eligible: boolean;
  deja_un_compte: boolean;
  saisie: { champ: 'matricule' | 'nom' | 'chef' | 'reference'; valeur: string; concorde: boolean }[];
  demandeur: { nom: string; prenom: string | null; telephone: string | null; email: string };
  justificatif: { nom: string; taille: number; efface: boolean };
  expire_le: string;
  traite_par: string | null;
  traite_le: string | null;
  motif: string | null;
}
