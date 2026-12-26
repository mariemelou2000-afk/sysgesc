import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { Accueil } from './Accueil';

function afficher(statut: number) {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status: statut })));
  render(
    <QueryClientProvider client={new QueryClient()}>
      <Accueil />
    </QueryClientProvider>,
  );
}

test('affiche le titre et un service disponible', async () => {
  afficher(200);

  expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('enseignement secondaire');
  expect(await screen.findByText('Service disponible')).toBeInTheDocument();
});

test('signale un service indisponible', async () => {
  afficher(503);

  expect(await screen.findByText('Service momentanément indisponible')).toBeInTheDocument();
});
