import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { expect, test, vi } from 'vitest';
import { detecterLangue } from '../i18n/langue';
import { routes } from './routes';

test.each(['/', '/connexion'])('la langue se change depuis %s et reste enregistrée', async (adresse) => {
  const fetch = vi.fn(() => Promise.resolve(new Response('{}')));
  vi.stubGlobal('fetch', fetch);
  render(
    <QueryClientProvider client={new QueryClient()}>
      <RouterProvider router={createMemoryRouter(routes, { initialEntries: [adresse] })} />
    </QueryClientProvider>,
  );
  await screen.findByText('Service disponible');
  expect(screen.getByRole('button', { name: 'Français' })).toHaveAttribute('aria-pressed', 'true');

  fireEvent.click(screen.getByRole('button', { name: 'English' }));

  expect(await screen.findByText('Service available')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'English' })).toHaveAttribute('aria-pressed', 'true');
  expect(document.documentElement.lang).toBe('en');
  expect(document.title).toContain('Secondary education');
  expect(detecterLangue(document.cookie, ['fr'])).toBe('en');
  // Les données du serveur sont redemandées dans la nouvelle langue.
  await vi.waitFor(() => {
    expect(fetch).toHaveBeenCalledTimes(2);
  });
});
