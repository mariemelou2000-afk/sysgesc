import { fireEvent, render, screen } from '@testing-library/react';
import { act } from 'react';
import { expect, test } from 'vitest';
import i18next from '../i18n';
import { Champ, ChampChoix } from './Champ';

test('les contrôles du navigateur parlent la langue de l’application', async () => {
  render(
    <form>
      <Champ libelle="Adresse" type="email" required />
      <ChampChoix libelle="Groupe" required>
        <option value="" />
      </ChampChoix>
      <button>ok</button>
    </form>,
  );
  const adresse = screen.getByLabelText('Adresse');
  fireEvent.click(screen.getByRole('button'));

  expect(screen.getAllByText('Renseignez ce champ.')).toHaveLength(2);
  expect(adresse).toHaveFocus();
  expect(adresse).toHaveAccessibleDescription('Renseignez ce champ.');

  fireEvent.input(adresse, { target: { value: 'sans-arobase' } });
  expect(adresse).not.toHaveAccessibleDescription();
  fireEvent.click(screen.getByRole('button'));
  expect(adresse).toHaveAccessibleDescription(/adresse électronique/);

  await act(() => i18next.changeLanguage('en'));
  expect(adresse).toHaveAccessibleDescription(/email address/);
});
