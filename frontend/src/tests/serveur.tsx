import { QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { createMemoryRouter } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { vi } from 'vitest';
import { creerClientRequetes } from '../api/requetes';
import { routes } from '../app/routes';

type Reponse = [statut: number, corps?: unknown];

/** Remplace le serveur ; clé : « MÉTHODE /chemin ». Renvoie les appels reçus. */
export function simulerServeur(reponses: Record<string, Reponse | (() => Reponse)>) {
  const appels: { cle: string; entetes: Record<string, string>; donnees: unknown }[] = [];
  const defaut: Record<string, Reponse> = {
    'GET /api/health': [200, {}],
    'GET /api/session': [200, { utilisateur: null, jeton_csrf: 'jeton' }],
  };
  vi.stubGlobal('fetch', (chemin: string, options: RequestInit = {}) => {
    const cle = `${options.method ?? 'GET'} ${chemin}`;
    appels.push({
      cle,
      entetes: options.headers as Record<string, string>,
      donnees:
        options.body instanceof FormData
          ? Object.fromEntries(options.body)
          : options.body && JSON.parse(options.body as string),
    });
    const trouvee = reponses[cle] ?? defaut[cle] ?? [404, {}];
    const [statut, corps] = typeof trouvee === 'function' ? trouvee() : trouvee;
    return Promise.resolve(
      new Response(corps === undefined ? null : JSON.stringify(corps), { status: statut }),
    );
  });
  return appels;
}

export function ouvrir(adresse: string) {
  const routeur = createMemoryRouter(routes, { initialEntries: [adresse] });
  render(
    <QueryClientProvider client={creerClientRequetes()}>
      <RouterProvider router={routeur} />
    </QueryClientProvider>,
  );
  return routeur;
}
