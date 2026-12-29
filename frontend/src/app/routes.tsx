import type { RouteObject } from 'react-router';
import { Accueil } from '../pages/Accueil';
import { Connexion } from '../pages/Connexion';
import { MotDePasseOublie } from '../pages/MotDePasseOublie';
import { ReinitialiserMotDePasse } from '../pages/ReinitialiserMotDePasse';
import { Coque } from './Coque';

// Écrans de démonstration (US-006) : « npm run dev » seulement, absents du build.
const demonstration: RouteObject[] = import.meta.env.DEV
  ? [
      {
        path: '/demonstration/liste',
        lazy: async () => ({ Component: (await import('../demonstration/Liste')).Liste }),
      },
      {
        path: '/demonstration/formulaire',
        lazy: async () => ({ Component: (await import('../demonstration/Formulaire')).Formulaire }),
      },
    ]
  : [];

// Chargés à la demande : réservés à quelques rôles, hors du budget initial (docs/10 §4.2).
const administration: RouteObject = {
  lazy: async () => ({ Component: (await import('../administration/Cadre')).Cadre }),
  children: [
      {
        path: '/administration',
        lazy: async () => ({ Component: (await import('../administration/Listes')).Listes }),
      },
      {
        path: '/administration/codes',
        lazy: async () => ({ Component: (await import('../administration/Codes')).Codes }),
      },
      {
        path: '/administration/codes/regles',
        lazy: async () => ({ Component: (await import('../administration/ReglesType')).ReglesType }),
      },
      {
        path: '/administration/codes/regles/nouvelle',
        lazy: async () => ({
          Component: (await import('../administration/NouvelleRegle')).NouvelleRegle,
        }),
      },
      {
        path: '/administration/codes/:liste/:id',
        lazy: async () => ({ Component: (await import('../administration/ChangerCode')).ChangerCode }),
      },
      {
        path: '/administration/delegations',
        lazy: async () => ({ Component: (await import('../administration/Delegations')).Delegations }),
      },
      {
        path: '/administration/alias',
        lazy: async () => ({ Component: (await import('../administration/Alias')).Alias }),
      },
      {
        path: '/administration/specialites',
        lazy: async () => ({ Component: (await import('../administration/Classement')).Classement }),
      },
      {
        path: '/administration/listes/:liste',
        lazy: async () => ({ Component: (await import('../administration/Liste')).Liste }),
      },
      {
        path: '/administration/listes/:liste/nouveau',
        lazy: async () => ({ Component: (await import('../administration/FicheElement')).FicheElement }),
      },
      {
        path: '/administration/listes/:liste/:id',
        lazy: async () => ({ Component: (await import('../administration/FicheElement')).FicheElement }),
      },
      {
        path: '/administration/gabarits',
        lazy: async () => ({ Component: (await import('../attestation/Gabarits')).Gabarits }),
      },
      {
        path: '/administration/sequence',
        lazy: async () => ({ Component: (await import('../administration/Sequence')).Sequence }),
      },
  ],
};

const etablissements: RouteObject[] = [
  {
    path: '/etablissements',
    lazy: async () => ({
      Component: (await import('../etablissements/Etablissements')).Etablissements,
    }),
  },
  {
    path: '/etablissements/carte',
    lazy: async () => ({ Component: (await import('../recherche/CarteRepertoire')).CarteRepertoire }),
  },
  {
    path: '/etablissements/nouveau',
    lazy: async () => ({
      Component: (await import('../etablissements/NouvelEtablissement')).NouvelEtablissement,
    }),
  },
  {
    path: '/etablissements/:id',
    lazy: async () => ({
      Component: (await import('../etablissements/FicheEtablissement')).FicheEtablissement,
    }),
  },
  {
    path: '/etablissements/:id/attestation',
    lazy: async () => ({
      Component: (await import('../attestation/AttestationsFiche')).AttestationsFiche,
    }),
  },
  {
    path: '/etablissements/:id/compte',
    lazy: async () => ({
      Component: (await import('../comptes/CompteEtablissement')).CompteEtablissement,
    }),
  },
  {
    path: '/etablissements/:id/matricule',
    lazy: async () => ({
      Component: (await import('../immatriculation/CorrectionMatricule')).CorrectionMatricule,
    }),
  },
  {
    path: '/etablissements/:id/modifier/:rubrique',
    lazy: async () => ({
      Component: (await import('../etablissements/ModifierRubrique')).ModifierRubrique,
    }),
  },
];

const demandes: RouteObject[] = [
  {
    path: '/demandes-compte',
    lazy: async () => ({ Component: (await import('../comptes/Demandes')).Demandes }),
  },
  {
    path: '/demandes-compte/:id',
    lazy: async () => ({ Component: (await import('../comptes/Demande')).Demande }),
  },
];

const extensions: RouteObject[] = [
  {
    path: '/extensions-techniques',
    lazy: async () => ({ Component: (await import('../extensions/ExtensionsTechniques')).ExtensionsTechniques }),
  },
  {
    path: '/extensions-techniques/recherche',
    lazy: async () => ({ Component: (await import('../extensions/RechercheEtablissement')).RechercheEtablissement }),
  },
  {
    path: '/extensions-techniques/nouvelle',
    lazy: async () => ({ Component: (await import('../extensions/NouvelleExtension')).NouvelleExtension }),
  },
  {
    path: '/extensions-techniques/:acte',
    lazy: async () => ({ Component: (await import('../extensions/ExtensionTechnique')).ExtensionTechnique }),
  },
];

const imports: RouteObject[] = [
  {
    path: '/proximite',
    lazy: async () => ({ Component: (await import('../proximite/Proximite')).Proximite }),
  },
  {
    path: '/distances',
    lazy: async () => ({ Component: (await import('../distances/Distances')).Distances }),
  },
  {
    path: '/distances/matrice',
    lazy: async () => ({ Component: (await import('../distances/MatriceDistances')).MatriceDistances }),
  },
  {
    path: '/exports',
    lazy: async () => ({ Component: (await import('../recherche/MesExports')).MesExports }),
  },
  {
    path: '/imports',
    lazy: async () => ({ Component: (await import('../imports/Imports')).Imports }),
  },
  {
    path: '/imports/:id',
    lazy: async () => ({ Component: (await import('../imports/Import')).Import }),
  },
];

const comptes: RouteObject[] = [
  {
    path: '/notifications',
    lazy: async () => ({
      Component: (await import('../notifications/Notifications')).Notifications,
    }),
  },
  {
    path: '/utilisateurs',
    lazy: async () => ({ Component: (await import('../utilisateurs/Utilisateurs')).Utilisateurs }),
  },
  {
    path: '/utilisateurs/nouveau',
    lazy: async () => ({
      Component: (await import('../utilisateurs/NouvelUtilisateur')).NouvelUtilisateur,
    }),
  },
  {
    path: '/utilisateurs/:id',
    lazy: async () => ({
      Component: (await import('../utilisateurs/FicheUtilisateur')).FicheUtilisateur,
    }),
  },
];

export const routes: RouteObject[] = [
  {
    element: <Coque />,
    HydrateFallback: () => null,
    children: [
      { path: '/connexion', element: <Connexion /> },
      { path: '/mot-de-passe/oublie', element: <MotDePasseOublie /> },
      { path: '/mot-de-passe/reinitialiser', element: <ReinitialiserMotDePasse /> },
      {
        path: '/verifier/:jeton',
        lazy: async () => ({ Component: (await import('../attestation/Verification')).Verification }),
      },
      {
        path: '/inscription',
        lazy: async () => ({ Component: (await import('../inscription/Inscription')).Inscription }),
      },
      {
        path: '/inscription/confirmer',
        lazy: async () => ({ Component: (await import('../inscription/Confirmer')).Confirmer }),
      },
      {
        path: '/inscription/demande',
        lazy: async () => ({ Component: (await import('../inscription/DemandeManuelle')).DemandeManuelle }),
      },
      {
        path: '/inscription/activer',
        lazy: async () => ({ Component: (await import('../inscription/Activer')).Activer }),
      },
      {
        path: '/inscription/conditions',
        lazy: async () => ({ Component: (await import('../inscription/Conditions')).Conditions }),
      },
      administration,
      ...etablissements,
      ...demandes,
      ...extensions,
      ...imports,
      ...comptes,
      ...demonstration,
      { path: '*', element: <Accueil /> },
    ],
  },
];
