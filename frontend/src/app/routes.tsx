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

export const routes: RouteObject[] = [
  {
    element: <Coque />,
    HydrateFallback: () => null,
    children: [
      { path: '/connexion', element: <Connexion /> },
      { path: '/mot-de-passe/oublie', element: <MotDePasseOublie /> },
      { path: '/mot-de-passe/reinitialiser', element: <ReinitialiserMotDePasse /> },
      ...demonstration,
      { path: '*', element: <Accueil /> },
    ],
  },
];
