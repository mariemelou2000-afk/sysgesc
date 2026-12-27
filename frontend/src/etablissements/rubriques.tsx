import type { ReactNode } from 'react';
import type { Fiche, OptionsSaisie } from './api';
import { lireContacts, SaisieContacts } from './SaisieContacts';
import { lireIdentite, SaisieIdentite } from './SaisieIdentite';
import { lireLocalisation, SaisieLocalisation } from './SaisieLocalisation';
import { lireProfil, SaisieProfil } from './SaisieProfil';

export interface ProprietesSaisie {
  /** Absente : la fiche n'est pas encore créée. */
  fiche?: Fiche | undefined;
  options: OptionsSaisie;
  erreur: Error | null;
}

interface Rubrique {
  droit: keyof Fiche['droits'];
  saisie: (proprietes: ProprietesSaisie) => ReactNode;
  /** Corps envoyé à PUT /etablissements/{id}/{rubrique}. */
  lire: (donnees: FormData) => unknown;
}

/** Rubriques d'un seul formulaire, communes à la création par étapes et à la modification. */
export const RUBRIQUES = {
  identite: { droit: 'modifier', saisie: (p) => <SaisieIdentite {...p} />, lire: lireIdentite },
  localisation: {
    droit: 'modifier',
    saisie: (p) => <SaisieLocalisation {...p} />,
    lire: lireLocalisation,
  },
  contacts: { droit: 'contacts', saisie: (p) => <SaisieContacts {...p} />, lire: lireContacts },
  profil: { droit: 'modifier', saisie: (p) => <SaisieProfil {...p} />, lire: lireProfil },
} satisfies Record<string, Rubrique>;

export type CleRubrique = keyof typeof RUBRIQUES;

export function estRubrique(cle: string): cle is CleRubrique {
  return cle in RUBRIQUES;
}
