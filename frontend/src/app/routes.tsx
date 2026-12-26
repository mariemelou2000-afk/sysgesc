import type { RouteObject } from 'react-router';
import { Accueil } from '../pages/Accueil';
import { Coque } from './Coque';

export const routes: RouteObject[] = [
  { element: <Coque />, children: [{ path: '*', element: <Accueil /> }] },
];
