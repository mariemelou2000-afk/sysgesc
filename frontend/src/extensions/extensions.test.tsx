import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { fiche, options, session } from '../etablissements/jeu';
import type { Acte, Fiche } from '../etablissements/api';
import { ouvrir, simulerServeur } from '../tests/serveur';

const API = '/api/etablissements';
const agricole = { id: 902, code: 'AGRICOLE', libelle: 'Agricole' };
const extension = fiche.actes[1] as Acte;
const prete: Acte = { ...extension, piece: 111, cible: { ...extension.cible, natures: [agricole] } };
const avec = (acte: Acte, applications: Fiche['applications']): Fiche => ({ ...fiche, actes: [fiche.actes[0] as Acte, acte], applications });

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

const serveur = (affichee: Fiche, autres: Parameters<typeof simulerServeur>[0] = {}) =>
  simulerServeur({ 'GET /api/session': [200, session], [`GET ${API}/options`]: [200, options], [`GET ${API}/7`]: [200, affichee], ...autres });

test('une extension s’applique après avoir montré ce qui va changer', async () => {
  const appliquee: Acte = {
    ...prete, applique: true, a_appliquer: false, applique_le: '2026-12-29T10:00:00+00:00',
    changements: [{ champ: 'natures', avant: [], apres: [agricole] }],
  };
  const appels = serveur(avec(prete, [{ acte: 132, obstacles: [] }]), { [`POST ${API}/7/actes/132/application`]: [200, avec(appliquee, [])] });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('button', { name: "Appliquer l'extension" }));
  const tiroir = within(screen.getByRole('dialog'));
  expect(tiroir.getByText(/^Natures techniques : .* devient « .*Agricole »$/)).toBeInTheDocument();
  expect(tiroir.getByText(/^Le matricule ne change pas/)).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.startsWith('POST'))).toBe(false);

  fireEvent.click(tiroir.getByRole('button', { name: 'Appliquer définitivement' }));
  expect(await screen.findByText('Appliquée le 29/12/2026')).toBeInTheDocument();
  expect(screen.getByText('Natures techniques : « non renseigné » devient « Agricole »')).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Appliquer l'extension" })).not.toBeInTheDocument();
});

test('ce qui empêche d’appliquer est expliqué, sans bouton', async () => {
  serveur(avec(prete, [{ acte: 132, obstacles: ["Ajoutez la copie de l'arrêté."] }]));
  ouvrir('/etablissements/7');
  expect(await screen.findByText("Ajoutez la copie de l'arrêté.")).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Appliquer l'extension" })).not.toBeInTheDocument();
});

test('sans le droit d’appliquer, l’extension est seulement signalée', async () => {
  serveur(avec(prete, []));
  ouvrir('/etablissements/7');
  expect(await screen.findByText('Apporte : Agricole')).toBeInTheDocument();
  expect(screen.queryByText('Avant de l\'appliquer :')).not.toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Appliquer l'extension" })).not.toBeInTheDocument();
});

test('la saisie demande ce que le type d’extension apporte', async () => {
  const appels = serveur(fiche, { [`PUT ${API}/7/actes`]: [200, fiche] });
  ouvrir('/etablissements/7/modifier/actes');
  const groupe = within(await screen.findByRole('group', { name: "Arrêté d'extension" }));
  fireEvent.change(groupe.getByLabelText(/^Type d'extension/), { target: { value: '122' } });
  expect(groupe.queryByLabelText("Cycles après l'extension")).not.toBeInTheDocument();
  expect(groupe.getByRole('group', { name: 'Natures techniques ajoutées' })).toBeInTheDocument();
  fireEvent.change(groupe.getByLabelText(/^Type d'extension/), { target: { value: '121' } });
  fireEvent.change(groupe.getByLabelText("Cycles après l'extension"), { target: { value: String(options.cycles[0]?.id) } });
  fireEvent.click(screen.getByRole('button', { name: 'Enregistrer' }));
  await waitFor(() => {
    expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toMatchObject({ extensions: [{ id: 132, cycle: options.cycles[0]?.id, natures: [] }] });
  });
});
