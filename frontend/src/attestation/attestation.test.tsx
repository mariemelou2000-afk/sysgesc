import { cleanup, fireEvent, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import { session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { avecAttestation, gabarits, generee, immatriculee, sansAttestation } from './jeu';

const API = '/api/etablissements/7';
const serveur = (reponses: Parameters<typeof simulerServeur>[0]) =>
  simulerServeur({ 'GET /api/session': [200, session], ...reponses });
const saisir = (libelle: string, value: string) => fireEvent.change(screen.getByLabelText(libelle), { target: { value } });
const NUMERO = "Numéro de l'attestation";
const UNITE = "Service indiqué dans l'en-tête";

test("première attestation : le numéro suit le service jusqu'à sa saisie, puis le document est proposé", async () => {
  const appels = serveur({ [`GET ${API}`]: [200, immatriculee], [`GET ${API}/attestations`]: [200, sansAttestation], [`POST ${API}/attestations`]: [201, avecAttestation] });
  ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('link', { name: "Attestation d'immatriculation" }));

  expect(await screen.findByLabelText(NUMERO)).toHaveValue('N°____/MINESEC/SG/DESG/SDSGEPESG/SFS');
  expect(screen.getByText(/mention « gabarit provisoire »/)).toBeInTheDocument();
  saisir(UNITE, '');
  expect(screen.getByLabelText(NUMERO)).toHaveValue('N°____/MINESEC/SG/DESG');
  expect(screen.getByText("L'en-tête n'aura pas de sous-direction.")).toBeInTheDocument();
  saisir(NUMERO, generee.numero);
  saisir(UNITE, '61');
  expect(screen.getByLabelText(NUMERO)).toHaveValue(generee.numero);
  saisir('Numéro du RN', '99');

  fireEvent.click(screen.getByRole('button', { name: "Générer l'attestation" }));
  expect(await screen.findByRole('link', { name: 'Télécharger la version 2 (.docx)' })).toHaveAttribute('href', `${API}/attestations/9/versions/2/fichier`);
  expect(appels.find(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({ numero: generee.numero, date: null, ville: 'Yaoundé', unite: 61, numero_rn: '99', date_rn: '2026-12-28' });
});

test('avant signature, une nouvelle version ; ensuite, une nouvelle attestation', async () => {
  serveur({ [`GET ${API}/attestations`]: [200, avecAttestation] });
  ouvrir('/etablissements/7/attestation');
  expect(await screen.findByRole('button', { name: 'Corriger et générer une nouvelle version' })).toBeInTheDocument();
  expect(screen.getByLabelText(NUMERO)).toHaveValue(generee.numero);
  expect(screen.queryByLabelText('Numéro du RN')).not.toBeInTheDocument();
  expect(screen.getByText('N°0122/MINESEC/SG/DESG/SDSGEPESG/SFS')).toBeInTheDocument();

  cleanup();
  serveur({ [`GET ${API}/attestations`]: [200, { ...avecAttestation, attestations: [{ ...generee, statut: 'SIGNEE', matricule_depasse: true }] }] });
  ouvrir('/etablissements/7/attestation');
  expect(await screen.findByRole('button', { name: 'Préparer une nouvelle attestation' })).toBeInTheDocument();
  expect(screen.getByText(/porte l'ancien matricule/)).toBeInTheDocument();
});

test('un refus du serveur garde la saisie', async () => {
  serveur({
    [`GET ${API}/attestations`]: [200, sansAttestation],
    [`POST ${API}/attestations`]: [422, { cle: 'x', message: 'Vérifiez la saisie.', violations: [{ champ: 'date_rn', cle: 'x', message: 'Date dans le futur.' }] }],
  });
  ouvrir('/etablissements/7/attestation');
  await screen.findByLabelText(NUMERO);
  saisir(NUMERO, 'N°7');
  fireEvent.click(screen.getByRole('button', { name: "Générer l'attestation" }));
  expect(await screen.findByText('Date dans le futur.')).toBeInTheDocument();
  expect(screen.getByLabelText(NUMERO)).toHaveValue('N°7');
});

test('sans droit ou sans dossier validé, rien à générer ni à télécharger', async () => {
  serveur({ [`GET ${API}/attestations`]: [200, { ...avecAttestation, droits: { generer: false } }] });
  ouvrir('/etablissements/7/attestation');
  await screen.findByText('Générée, à signer');
  expect(screen.queryByLabelText(NUMERO)).not.toBeInTheDocument();
  expect(screen.queryByRole('link', { name: /Télécharger/ })).not.toBeInTheDocument();

  cleanup();
  serveur({ [`GET ${API}/attestations`]: [200, { ...sansAttestation, possible: false }] });
  ouvrir('/etablissements/7/attestation');
  expect(await screen.findByText(/après la validation du dossier/)).toBeInTheDocument();
  expect(screen.queryByLabelText(NUMERO)).not.toBeInTheDocument();
});

test("modèles : envoi pour une direction et un secteur, refus d'une balise inconnue", async () => {
  const [enPublic, enPrive] = gabarits.gabarits;
  let refuser = true;
  const appels = serveur({
    'GET /api/admin/gabarits': [200, gabarits],
    'POST /api/admin/gabarits': () => refuser
      ? [422, { cle: 'x', message: 'x', violations: [{ champ: 'fichier', cle: 'x', message: 'Balise inconnue : ${NOM}.' }] }]
      : [201, { ...gabarits, gabarits: [{ ...enPublic, actif: { ...enPrive?.actif, id: 4, version: 1, nom: 'public.docx' } }, enPrive] }],
  });
  ouvrir('/administration/gabarits');
  const envoi = await screen.findByLabelText('Envoyer un modèle : DESG, Public');
  expect(screen.getByRole('link', { name: 'attestation-desg-prive.docx' })).toHaveAttribute('href', '/api/admin/gabarits/3/fichier');
  expect(screen.getByText('${FONDATEUR}')).toBeInTheDocument();
  const fichier = new File(['x'], 'public.docx');
  fireEvent.change(envoi, { target: { files: [fichier] } });
  expect(await screen.findByText('Balise inconnue : ${NOM}.')).toBeInTheDocument();

  refuser = false;
  fireEvent.change(envoi, { target: { files: [fichier] } });
  expect(await screen.findByRole('link', { name: 'public.docx' })).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))?.donnees).toMatchObject({ direction: String(enPublic?.direction.id), secteur: 'PUBLIC' });
});
