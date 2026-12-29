import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { fiche, geographie, options, session as agentDesg } from '../etablissements/jeu';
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
  ouvrir('/extensions-techniques/nouvelle');
  fireEvent.change(await screen.findByLabelText('Matricule'), { target: { value: '2FA1GSFJP14526126' } });
  fireEvent.change(screen.getByLabelText("Référence de l'arrêté"), { target: { value: 'N° 77/MINESEC' } });
  fireEvent.change(screen.getByLabelText("Date de l'arrêté"), { target: { value: '2026-12-01' } });
  fireEvent.click(screen.getByLabelText('Industriel'));
  const fichier = new File(['%PDF-'], 'arrete.pdf', { type: 'application/pdf' });
  fireEvent.change(screen.getByLabelText(/^Copie de l'arrêté/), { target: { files: [fichier] } });
  // jsdom ne tient pas compte d'un fichier choisi ainsi dans la validation du formulaire.
  fireEvent.submit(screen.getByRole('button', { name: 'Enregistrer' }).closest('form') as HTMLFormElement);
  expect(await screen.findByText("Extension enregistrée. La direction actuelle de l'établissement en est informée.")).toBeInTheDocument();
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
  expect(screen.getByText(/nouvelle direction pourra modifier sa fiche \(Direction de l'enseignement secondaire technique et professionnel\)/)).toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.startsWith('POST'))).toBe(false);
  cliquer('Appliquer définitivement');
  await waitFor(() => {
    expect(routeur.state.location.pathname).toBe('/etablissements/7');
  });
});

test('sans le droit ou avec un obstacle, rien à appliquer', async () => {
  serveur({ [`GET ${API}/501`]: [200, { ...extension, obstacles: null }], [`GET ${API}/502`]: [200, { ...extension, id: 502, obstacles: ['Une autre personne doit appliquer.'] }] });
  const routeur = ouvrir('/extensions-techniques/501');
  expect(await screen.findByText(/^Un responsable de votre direction doit maintenant/)).toBeInTheDocument();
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
  expect(await screen.findByText("Extension retirée. La direction actuelle de l'établissement en est informée.")).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/retrait'))?.donnees).toEqual({ motif: 'Erreur' });
});

test('la DESG voit l’extension en attente, sans pouvoir la modifier', async () => {
  simulerServeur({ 'GET /api/session': [200, agentDesg], 'GET /api/etablissements/options': [200, options], 'GET /api/etablissements/7': [200, ficheAvecPassage] });
  const routeur = ouvrir('/etablissements/7');
  expect(await screen.findByText(/^Saisie par DESTP, qui seule peut/)).toBeInTheDocument();
  void routeur.navigate('/etablissements/7/modifier/actes');
  await screen.findByRole('group', { name: 'Arrêté de création' });
  expect(screen.queryByRole('group', { name: "Arrêté d'extension" })).not.toBeInTheDocument();
  // Le serveur refuserait de remplacer l'arrêté : le bouton n'est pas proposé, celui des autres pièces reste.
  void routeur.navigate('/etablissements/7/modifier/pieces');
  expect(await screen.findByText(/^Cette pièce ne se remplace pas ici/)).toBeInTheDocument();
  expect(screen.queryByLabelText(/^Remplacer : arrete-extension/)).not.toBeInTheDocument();
  expect(screen.getByLabelText(/^Remplacer : arrete-creation/)).toBeInTheDocument();
});

test('recherche par matricule : résultat minimal, puis saisie pour cet établissement', async () => {
  const { etablissement } = extension;
  const appels = serveur({
    [`POST ${API}/recherche`]: [200, { resultats: [etablissement], restantes: 99 }], [`POST ${API}`]: [201, extension], 'GET /api/geographie': [200, geographie],
  });
  ouvrir('/extensions-techniques');
  fireEvent.click(await screen.findByRole('link', { name: 'Rechercher un établissement' }));
  fireEvent.change(await screen.findByLabelText('Matricule'), { target: { value: '2FA1GSFJP14526126' } });
  cliquer('Rechercher ce matricule');
  const resultat = within(await screen.findByRole('region', { name: etablissement.nom }));
  expect(resultat.getByText('Yaoundé 1')).toBeInTheDocument();
  expect(screen.getByText(/Recherches restantes aujourd'hui : 99/)).toBeInTheDocument();
  expect(appels.at(-1)?.donnees).toEqual({ matricule: '2FA1GSFJP14526126' });

  fireEvent.click(resultat.getByRole('link', { name: 'Enregistrer une extension technique' }));
  expect(await screen.findByRole('heading', { level: 1, name: etablissement.nom })).toBeInTheDocument();
  await screen.findByLabelText("Référence de l'arrêté");
  expect(screen.queryByLabelText('Matricule')).not.toBeInTheDocument();
  fireEvent.submit(screen.getByRole('button', { name: 'Enregistrer' }).closest('form') as HTMLFormElement);
  await screen.findByText(/^Extension enregistrée/);
  expect(appels.findLast(({ cle }) => cle === `POST ${API}`)?.donnees).toMatchObject({ matricule: '2FA1GSFJP14526126' });
});

test('recherche par nom : l’arrondissement est exigé, et rien trouvé se dit', async () => {
  let reponse: [number, unknown] = [422, { cle: 'x', message: 'Invalide', violations: [{ champ: 'arrondissement', cle: 'x', message: 'Choisissez un arrondissement' }] }];
  const appels = serveur({ [`POST ${API}/recherche`]: () => reponse, 'GET /api/geographie': [200, geographie] });
  ouvrir('/extensions-techniques/recherche');
  fireEvent.change(await screen.findByLabelText("Nom de l'établissement"), { target: { value: 'Lycée A' } });
  const arrondissement = await screen.findByLabelText('Arrondissement');
  cliquer('Rechercher ce nom');
  expect(await screen.findByText('Choisissez un arrondissement')).toBeInTheDocument();
  reponse = [200, { resultats: [], restantes: 98 }];
  const lieu = geographie.arrondissements[0]?.id ?? 0;
  fireEvent.change(arrondissement, { target: { value: String(lieu) } });
  cliquer('Rechercher ce nom');
  expect(await screen.findByText(/^Aucun établissement ne correspond\./)).toBeInTheDocument();
  expect(appels.at(-1)?.donnees).toEqual({ nom: 'Lycée A', arrondissement: lieu });
});
