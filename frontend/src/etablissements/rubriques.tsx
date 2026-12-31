import type { ReactNode } from 'react';
import type { Fiche, OptionsSaisie } from './api';
import { lireActes, SaisieActes } from './SaisieActes';
import { lireChefs, SaisieChefs } from './SaisieChefs';
import { lireClasses, SaisieClasses } from './SaisieClasses';
import { lireContacts, SaisieContacts } from './SaisieContacts';
import { lireDevise, SaisieDevise } from './SaisieDevise';
import { lireEquipements, SaisieEquipements } from './SaisieEquipements';
import { lireFondateur, SaisieFondateur } from './SaisieFondateur';
import { lireIdentite, SaisieIdentite } from './SaisieIdentite';
import { lireLocalisation, SaisieLocalisation } from './SaisieLocalisation';
import { SaisieMedias } from './SaisieMedias';
import { SaisiePieces } from './SaisiePieces';
import { lirePosition, SaisiePosition } from './SaisiePosition';
import { lireProfil, SaisieProfil } from './SaisieProfil';
import { lireStatut, SaisieStatut } from './SaisieStatut';

export interface ProprietesSaisie {
  /** Absente : la fiche n'est pas encore créée. */
  fiche?: Fiche | undefined;
  options: OptionsSaisie;
  erreur: Error | null;
  /** Reçoit la fiche changée par une rubrique qui s'enregistre au fur et à mesure. */
  onFiche: (fiche: Fiche) => void;
}

interface Rubrique {
  droit: keyof Fiche['droits'];
  /** Ouverte aux comptes d'établissement, qui ne lisent pas les listes de choix. */
  sansListes?: boolean;
  saisie: (proprietes: ProprietesSaisie) => ReactNode;
  /** Corps envoyé à PUT /etablissements/{id}/{rubrique} ; absent : chaque élément s'enregistre seul. */
  lire?: (donnees: FormData) => unknown;
}

/** Rubriques communes à la création par étapes et à la modification. */
export const RUBRIQUES = {
  identite: { droit: 'immatriculation', saisie: (p) => <SaisieIdentite {...p} />, lire: lireIdentite },
  devise: { droit: 'devise', sansListes: true, saisie: (p) => <SaisieDevise {...p} />, lire: lireDevise },
  statut: {
    droit: 'modifier',
    saisie: ({ fiche, options, erreur }) => (
      <SaisieStatut statuts={options.statuts} raisons={options.raisons} actuel={fiche?.statut} erreur={erreur} />
    ),
    lire: lireStatut,
  },
  // Repart de la fiche dès qu'un acte est créé : le renvoyer ne doit pas en ajouter un second.
  actes: {
    droit: 'actes',
    saisie: (p) => <SaisieActes key={p.fiche?.actes.map(({ id }) => id).join()} {...p} />,
    lire: lireActes,
  },
  localisation: {
    droit: 'immatriculation',
    saisie: (p) => <SaisieLocalisation {...p} />,
    lire: lireLocalisation,
  },
  position: {
    droit: 'position',
    sansListes: true,
    saisie: (p) => <SaisiePosition {...p} />,
    lire: lirePosition,
  },
  contacts: {
    droit: 'contacts',
    sansListes: true,
    saisie: (p) => <SaisieContacts {...p} />,
    lire: lireContacts,
  },
  profil: { droit: 'immatriculation', saisie: (p) => <SaisieProfil {...p} />, lire: lireProfil },
  fondateur: { droit: 'immatriculation', saisie: (p) => <SaisieFondateur {...p} />, lire: lireFondateur },
  classes: { droit: 'classes', sansListes: true, saisie: (p) => <SaisieClasses {...p} />, lire: lireClasses },
  equipements: { droit: 'equipements', sansListes: true, saisie: (p) => <SaisieEquipements {...p} />, lire: lireEquipements },
  medias: { droit: 'medias', sansListes: true, saisie: (p) => <SaisieMedias {...p} /> },
  // Repart de la fiche dès qu'un chef est créé, comme pour les actes.
  chefs: {
    droit: 'chefs',
    sansListes: true,
    saisie: (p) => <SaisieChefs key={p.fiche?.chefs?.map(({ id }) => id).join()} {...p} />,
    lire: lireChefs,
  },
  pieces: { droit: 'actes', saisie: (p) => <SaisiePieces {...p} /> },
} satisfies Record<string, Rubrique>;

export type CleRubrique = keyof typeof RUBRIQUES;

export const rubrique = (cle: CleRubrique): Rubrique => RUBRIQUES[cle];

export function estRubrique(cle: string): cle is CleRubrique {
  return cle in RUBRIQUES;
}
