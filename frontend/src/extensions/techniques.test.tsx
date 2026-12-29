import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { fiche, options, session as agentDesg } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { extension, extensions, ficheAvecPassage, session } from './jeu';

const API = '/api/extensions-techniques';

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

const serveur = (autres: Parameters<typeof simulerServeur>[0] = {}) =>
  simulerServeur({ 'GET /api/session': [200, session], [`GET ${API}`]: [200, extensions], [`GET ${API}/501`]: [200, extension], ...autres });
const cliquer = (nom: string) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};

test('la DESTP enregistre une extension, puis voit ce qui a été reçu', async () => {
  const appels = serveur({ [`POST ${API}`]: [201, extension] });
  ouvrir('/extensions-techniques');
  fireEvent.click(await screen.findByRole('link', { name: 'Enregistrer une extension technique' }));
  fireEvent.change(await screen.findByLabelText('Matricule'), { target: { value: '2FA1GSFJP14526126' } });
  fireEvent.change(screen.getByLabelText("Référence de l'arrêté"), { target: { value: 'N° 77/MINESEC' } });
  fireEvent.change(screen.getByLabelText("Date de l'arrêté"), { target: { value: '2026-12-01' } });
  fireEvent.click(screen.getByLabelText('Industriel'));
  const fichier = new File(['%PDF-'], 'arrete.pdf', { type: 'application/pdf' });
  fireEvent.change(screen.getByLabelText(/^Copie de l'arrêté/), { target: { files: [fichier] } });
  // jsdom ne tient pas compte d'un fichier choisi ainsi dans la validation du formulaire.
  fireEvent.submit(screen.getByRole('button', { name: 'Enregistrer' }).closest('form') as HTMLFormElement);
  expect(await screen.findByText('Extension enregistrée. La DESG en est informée.')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle === `POST ${API}`)?.donnees).toMatchObject({ matricule: '2FA1GSFJP14526126', reference: 'N° 77/MINESEC', date: '2026-12-01', 'natures[]': '901' });
});

test('les refus s’affichent sous leur champ et la saisie reste', async () => {
  serveur({ [`POST ${API}`]: [422, { cle: 'erreur.donnees_invalides', message: 'Invalide', violations: [{ champ: 'matricule', cle: 'x', message: 'Matricule inconnu' }, { champ: 'natures', cle: 'x', message: 'Choisissez une nature' }] }] });
  ouvrir('/extensions-techniques/nouvelle');
  fireEvent.change(await screen.findByLabelText('Matricule'), { target: { value: 'X' } });
  fireEvent.submit(screen.getByRole('button', { name: 'Enregistrer' }).closest('form') as HTMLFormElement);
  expect(await screen.findByText('Matricule inconnu')).toBeInTheDocument();
  expect(screen.getByText('Choisissez une nature')).toBeInTheDocument();
  expect(screen.getByLabelText('Matricule')).toHaveValue('X');
});

test('un responsable applique après avoir lu les effets, puis arrive sur la fiche', async () => {
  const appels = serveur({ [`POST ${API}/501/application`]: [200, { etablissement: 7 }], 'GET /api/etablissements/7': [200, fiche] });
  const routeur = ouvrir('/extensions-techniques/501');
  expect(await screen.findByText('2FA1GSFJP14526126')).toBeInTheDocument();
  expect(screen.queryByRole('link', { name: /fiche/ })).not.toBeInTheDocument();
  cliquer("Appliquer l'extension");
  expect(screen.getByText(/devient polyvalent, avec les natures : Industriel/)).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.startsWith('POST'))).toBe(false);
  cliquer('Appliquer définitivement');
  await waitFor(() => {
    expect(routeur.state.location.pathname).toBe('/etablissements/7');
  });
});

test('sans le droit ou avec un obstacle, rien à appliquer', async () => {
  serveur({ [`GET ${API}/501`]: [200, { ...extension, obstacles: null }], [`GET ${API}/502`]: [200, { ...extension, id: 502, obstacles: ['Une autre personne doit appliquer.'] }] });
  const routeur = ouvrir('/extensions-techniques/501');
  expect(await screen.findByText(/^Un responsable de la DESTP doit maintenant/)).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Appliquer l'extension" })).not.toBeInTheDocument();
  void routeur.navigate('/extensions-techniques/502');
  expect(await screen.findByText('Une autre personne doit appliquer.')).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Appliquer l'extension" })).not.toBeInTheDocument();
});

test('corriger garde la copie actuelle ; retirer demande un motif', async () => {
  const appels = serveur({ [`POST ${API}/501`]: [200, { ...extension, reference: 'N° 78' }], [`POST ${API}/501/retrait`]: [204] });
  ouvrir('/extensions-techniques/501');
  fireEvent.click(await screen.findByRole('button', { name: 'Corriger' }));
  const reference = await screen.findByLabelText("Référence de l'arrêté");
  expect(screen.getByLabelText('Industriel')).toBeChecked();
  expect(screen.queryByLabelText('Matricule')).not.toBeInTheDocument();
  fireEvent.change(reference, { target: { value: 'N° 78' } });
  cliquer('Enregistrer');
  expect(await screen.findByText('N° 78')).toBeInTheDocument();

  cliquer('Retirer');
  const tiroir = within(screen.getByRole('dialog'));
  fireEvent.change(tiroir.getByLabelText('Motif du retrait'), { target: { value: 'Erreur' } });
  fireEvent.click(tiroir.getByRole('button', { name: 'Retirer' }));
  expect(await screen.findByText('Extension retirée. La DESG en est informée.')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/retrait'))?.donnees).toEqual({ motif: 'Erreur' });
});

test('la DESG voit l’extension en attente, sans pouvoir la modifier', async () => {
  simulerServeur({ 'GET /api/session': [200, agentDesg], 'GET /api/etablissements/options': [200, options], 'GET /api/etablissements/7': [200, ficheAvecPassage] });
  const routeur = ouvrir('/etablissements/7');
  expect(await screen.findByText(/^Saisie par DESTP, qui seule peut/)).toBeInTheDocument();
  void routeur.navigate('/etablissements/7/modifier/actes');
  await screen.findByRole('group', { name: 'Arrêté de création' });
  expect(screen.queryByRole('group', { name: "Arrêté d'extension" })).not.toBeInTheDocument();
});
