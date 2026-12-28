import type { Lien } from '../api/types';

export type StatutAttestation = 'GENEREE' | 'SIGNEE' | 'REMISE' | 'ANNULEE';

export interface Attestation {
  id: number;
  statut: StatutAttestation;
  numero: string;
  /** AAAA-MM-JJ. */
  date: string | null;
  /** Adresse encodée dans le QR code. */
  verification: string;
  matricule_depasse: boolean;
  /** De la plus récente à la plus ancienne. */
  versions: { numero: number; numero_attestation: string; genere_le: string; auteur: string; provisoire: boolean }[];
}

export interface Attestations {
  /** Faux tant que le dossier n'est pas validé. */
  possible: boolean;
  gabarit_provisoire: boolean;
  /** La première, sans identifiant : en-tête limité à la direction. */
  unites: { id: number | null; libelle: string | null; numero: string; alertes: string[] }[];
  proposition: { numero: string; date: string | null; ville: string; unite: number | null; numero_rn: string | null; date_rn: string | null };
  rn_modifiable: boolean;
  /** De la plus récente à la plus ancienne. */
  attestations: Attestation[];
  droits: { generer: boolean };
}

export interface ListeGabarits {
  gabarits: {
    direction: Lien;
    secteur: 'PUBLIC' | 'PRIVE';
    actif: { id: number; version: number; nom: string; auteur: string; depose_le: string } | null;
  }[];
  balises: string[];
  indispensables: string[];
  maximum_mo: number;
}
