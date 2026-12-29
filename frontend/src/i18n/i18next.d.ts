import 'i18next';
import type administration from './fr/administration.json';
import type attestation from './fr/attestation.json';
import type commun from './fr/commun.json';
import type comptes from './fr/comptes.json';
import type demonstration from './fr/demonstration.json';
import type distances from './fr/distances.json';
import type etablissements from './fr/etablissements.json';
import type extensions from './fr/extensions.json';
import type imports from './fr/imports.json';
import type immatriculation from './fr/immatriculation.json';
import type inscription from './fr/inscription.json';
import type notifications from './fr/notifications.json';
import type proximite from './fr/proximite.json';
import type recherche from './fr/recherche.json';
import type carte from './fr/carte.json';
import type utilisateurs from './fr/utilisateurs.json';

// Une clé absente du catalogue français est une erreur de compilation.
declare module 'i18next' {
  interface CustomTypeOptions {
    defaultNS: 'commun';
    resources: {
      administration: typeof administration;
      attestation: typeof attestation;
      commun: typeof commun;
      comptes: typeof comptes;
      demonstration: typeof demonstration;
      distances: typeof distances;
      etablissements: typeof etablissements;
      extensions: typeof extensions;
      imports: typeof imports;
      immatriculation: typeof immatriculation;
      inscription: typeof inscription;
      notifications: typeof notifications;
      proximite: typeof proximite;
      recherche: typeof recherche;
      carte: typeof carte;
      utilisateurs: typeof utilisateurs;
    };
  }
}
