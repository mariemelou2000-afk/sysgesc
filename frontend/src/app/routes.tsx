import type { RouteObject } from 'react-router';
import { Accueil } from '../pages/Accueil';
import { Connexion } from '../pages/Connexion';
import { MotDePasseOublie } from '../pages/MotDePasseOublie';
import { ReinitialiserMotDePasse } from '../pages/ReinitialiserMotDePasse';
import { Coque } from './Coque';

export const routes: RouteObject[] = [
  {
    element: <Coque />,
    children: [
      { path: '/connexion', element: <Connexion /> },
      { path: '/mot-de-passe/oublie', element: <MotDePasseOublie /> },
      { path: '/mot-de-passe/reinitialiser', element: <ReinitialiserMotDePasse /> },
      { path: '*', element: <Accueil /> },
    ],
  },
];
