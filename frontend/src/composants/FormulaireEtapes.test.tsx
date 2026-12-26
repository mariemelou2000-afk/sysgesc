import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { ErreurApi } from '../api/client';
import { Champ } from './Champ';
import { FormulaireEtapes } from './FormulaireEtapes';
import { erreurDuChamp } from './MessageErreur';

test('une étape refusée par le serveur reste affichée avec son erreur de champ', async () => {
  vi.stubGlobal('scrollTo', vi.fn());
  const termine = vi.fn();
  const enregistrer = vi
    .fn<(donnees: FormData) => Promise<unknown>>()
    .mockRejectedValueOnce(
      new ErreurApi(422, 'x', 'Invalide', [{ champ: 'nom', cle: 'x', message: 'Nom déjà pris' }]),
    )
    .mockResolvedValue(undefined);
  render(
    <QueryClientProvider client={new QueryClient()}>
      <FormulaireEtapes
        libelleFin="Terminer"
        onTermine={termine}
        etapes={[
          {
            cle: 'a',
            titre: 'Première',
            enregistrer,
            contenu: (erreur) => (
              <Champ libelle="Nom" name="nom" erreur={erreurDuChamp(erreur, 'nom')} />
            ),
          },
          { cle: 'b', titre: 'Seconde', enregistrer, contenu: () => <Champ libelle="Ville" name="ville" /> },
        ]}
      />
    </QueryClientProvider>,
  );
  fireEvent.change(screen.getByLabelText('Nom'), { target: { value: 'A' } });
  fireEvent.click(screen.getByRole('button', { name: 'Enregistrer et continuer' }));

  expect(await screen.findByText('Nom déjà pris')).toBeInTheDocument();
  expect(screen.getByRole('heading', { name: 'Première' })).toBeInTheDocument();

  fireEvent.click(screen.getByRole('button', { name: 'Enregistrer et continuer' }));
  expect(await screen.findByRole('heading', { name: 'Seconde' })).toHaveFocus();
  expect(enregistrer.mock.lastCall?.[0].get('nom')).toBe('A');
  expect(termine).not.toHaveBeenCalled();

  fireEvent.click(screen.getByRole('button', { name: 'Terminer' }));
  await vi.waitFor(() => {
    expect(termine).toHaveBeenCalledOnce();
  });
});
