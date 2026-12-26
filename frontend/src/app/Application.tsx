import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createBrowserRouter, RouterProvider } from 'react-router';
import { Accueil } from '../pages/Accueil';

const clientRequetes = new QueryClient();
const routeur = createBrowserRouter([{ path: '*', element: <Accueil /> }]);

export function Application() {
  return (
    <QueryClientProvider client={clientRequetes}>
      <RouterProvider router={routeur} />
    </QueryClientProvider>
  );
}
