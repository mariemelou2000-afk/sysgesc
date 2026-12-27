import { useQuery } from '@tanstack/react-query';
import { lire } from '../api/client';

export type Role =
  | 'SUPER_ADMIN'
  | 'DIRECTEUR'
  | 'RESPONSABLE'
  | 'AGENT'
  | 'CONSULTATION'
  | 'ETABLISSEMENT';

export const ETATS = ['ACTIF', 'SUSPENDU', 'DESACTIVE'] as const;

export interface Lien {
  id: number;
  code: string;
  libelle: string;
}

export interface LignePerimetre {
  direction: Lien | null;
  secteur: string | null;
  branche: Lien | null;
  global_lecture: boolean;
}

export interface Compte {
  id: number;
  email: string;
  nom: string;
  prenom: string | null;
  telephone: string | null;
  langue: 'fr' | 'en';
  role: Role;
  peut_deleguer: boolean;
  peut_gerer_referentiels: boolean;
  unite: Lien | null;
  perimetres: LignePerimetre[];
  etat: (typeof ETATS)[number];
  motif_suspension: string | null;
  cree_par: string | null;
  cree_le: string;
  derniere_connexion_le: string | null;
  /** Ce que l'utilisateur connecté peut faire sur ce compte. */
  droits: { modifier: boolean; changer_adresse: boolean; suspendre: boolean; retablir: boolean };
}

export interface Envoi extends Compte {
  courriel_envoye: boolean;
}

export interface Options {
  /** Rôles que l'utilisateur connecté peut attribuer. */
  roles: Role[];
  /** Peut-il accorder la consultation de toutes les directions ? */
  global_lecture: boolean;
  /** Peut-il habiliter un responsable à gérer des listes ? */
  peut_habiliter: boolean;
  /** Une ligne accordée doit tenir dans l'une de celles-ci ; `null` : aucune limite. */
  limites: { direction: number; secteur: string | null; branche: number | null }[] | null;
  secteurs: { code: string; libelle: string }[];
  directions: Lien[];
  branches: (Lien & { direction: number })[];
  unites: (Lien & { direction: number })[];
}

export const RACINE = '/admin/utilisateurs';
export const CLE_UTILISATEURS = ['utilisateurs'];

export function useComptes(parametres: string) {
  return useQuery({
    queryKey: [...CLE_UTILISATEURS, 'page', parametres],
    queryFn: () =>
      lire<{ utilisateurs: Compte[]; total: number; page: number; pages: number }>(
        `${RACINE}?${parametres}`,
      ),
  });
}

export function useOptions() {
  return useQuery({
    queryKey: [...CLE_UTILISATEURS, 'options'],
    queryFn: () => lire<Options>(`${RACINE}/options`),
  });
}

export function useCompte(id: string) {
  return useQuery({
    queryKey: [...CLE_UTILISATEURS, id],
    queryFn: () => lire<Compte>(`${RACINE}/${id}`),
    // Toujours relu à l'ouverture : le formulaire ne doit pas partir de valeurs dépassées.
    gcTime: 0,
  });
}

export function nomComplet({ nom, prenom }: Compte): string {
  return prenom ? `${prenom} ${nom}` : nom;
}
