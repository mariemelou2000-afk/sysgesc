import { QueryClientProvider } from '@tanstack/react-query';
import { createBrowserRouter } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { creerClientRequetes } from '../api/requetes';
import { routes } from './routes';

const clientRequetes = creerClientRequetes();
const routeur = createBrowserRouter(routes);

export function Application() {
  return (
    <QueryClientProvider client={clientRequetes}>
      <RouterProvider router={routeur} />
    </QueryClientProvider>
  );
}
