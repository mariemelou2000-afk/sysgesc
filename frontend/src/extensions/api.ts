import type { Lien } from '../api/types';

export const EXTENSIONS = '/extensions-techniques';
export const CLE_EXTENSIONS = ['extensions-techniques'];

/** Tout ce que la DESTP voit d'un établissement de la DESG : ni identifiant, ni lien vers sa fiche (docs/03, exception B). */
export interface EtablissementMinimal {
  nom: string;
  matricule: string | null;
  type: string;
  ordre: string;
  secteur: string;
  sous_systeme: string | null;
  arrondissement: string | null;
  statut: string;
}

/** Libellés de la liste des directions. */
export interface Directions {
  origine: string;
  destination: string;
}

export interface ExtensionTechnique {
  id: number;
  directions: Directions;
  etablissement: EtablissementMinimal;
  reference: string;
  date: string;
  objet: string | null;
  natures: Lien[];
  piece: { nom: string; taille: number } | null;
  /** `null` : l'utilisateur ne peut pas appliquer ; vide : rien ne l'empêche. */
  obstacles: string[] | null;
}

export interface ReponseRecherche {
  resultats: EtablissementMinimal[];
  /** Recherches encore possibles aujourd'hui pour ce compte. */
  restantes: number;
}

export interface ListeExtensions {
  directions: Directions;
  natures: Lien[];
  extensions: ExtensionTechnique[];
}
