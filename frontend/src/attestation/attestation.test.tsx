import { cleanup, fireEvent, screen } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { session } from '../etablissements/jeu';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { avecAttestation, gabarits, generee, immatriculee, remise, sansAttestation, verification } from './jeu';

const API = '/api/etablissements/7';
const serveur = (reponses: Parameters<typeof simulerServeur>[0]) =>
  simulerServeur({ 'GET /api/session': [200, session], ...reponses });
const saisir = (libelle: string, value: string) => fireEvent.change(screen.getByLabelText(libelle), { target: { value } });
const NUMERO = "Numéro de l'attestation";
const UNITE = "Service indiqué dans l'en-tête";

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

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
  expect(screen.getByText(/Scan signé manquant/)).toBeInTheDocument();

  cleanup();
  serveur({ [`GET ${API}/attestations`]: [200, { ...avecAttestation, attestations: [{ ...generee, statut: 'SIGNEE', scan: remise.scan, matricule_depasse: true, donnees_modifiees: ['nom', 'fondateur'] }] }] });
  ouvrir('/etablissements/7/attestation');
  expect(await screen.findByRole('button', { name: 'Préparer une nouvelle attestation' })).toBeInTheDocument();
  expect(screen.getByText(/porte l'ancien matricule/)).toBeInTheDocument();
  expect(screen.getByText(/depuis ce document : nom, fondateur\./)).toBeInTheDocument();
  expect(screen.queryByText(/Scan signé manquant/)).not.toBeInTheDocument();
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

test('suivi : scan, remise corrigée, puis annulation avec motif', async () => {
  const avec = (attestation: unknown) => ({ ...avecAttestation, attestations: [attestation] });
  const appels = serveur({
    [`GET ${API}/attestations`]: [200, avecAttestation],
    [`POST ${API}/attestations/9/scan`]: [200, avec({ ...generee, statut: 'SIGNEE', scan: remise.scan })],
    [`POST ${API}/attestations/9/remise`]: [200, avec(remise)],
    [`POST ${API}/attestations/9/annulation`]: [200, avec({ ...remise, statut: 'ANNULEE', actions: [], annulation: { motif: 'Nom mal écrit', le: '2026-12-28T10:00:00+00:00', auteur: 'Paul Test' } })],
  });
  ouvrir('/etablissements/7/attestation');
  fireEvent.change(await screen.findByLabelText(/^Ajouter le scan signé/), { target: { files: [new File(['x'], 'scan.pdf', { type: 'application/pdf' })] } });
  expect(await screen.findByRole('link', { name: /attestation-signee\.pdf/ })).toHaveAttribute('href', `${API}/attestations/9/scan`);

  fireEvent.click(screen.getByRole('button', { name: 'Indiquer la remise' }));
  saisir('Remise à', 'Marthe Test');
  fireEvent.click(screen.getByRole('button', { name: 'Enregistrer la remise' }));
  expect(await screen.findByText('28/12/2026, Marthe Test')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))?.donnees).toMatchObject({ personne: 'Marthe Test' });
  expect(screen.getByRole('button', { name: 'Corriger la remise' })).toBeInTheDocument();

  fireEvent.click(screen.getByRole('button', { name: "Annuler l'attestation" }));
  expect(screen.getByLabelText("Motif de l'annulation")).toBeRequired();
  saisir("Motif de l'annulation", 'Nom mal écrit');
  fireEvent.click(screen.getByRole('button', { name: 'Annuler définitivement' }));
  expect(await screen.findByText('Nom mal écrit')).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Annuler l'attestation" })).not.toBeInTheDocument();
});

test("suivi : l'annulation n'est proposée qu'à ceux qui en ont le droit", async () => {
  serveur({ [`GET ${API}/attestations`]: [200, { ...avecAttestation, attestations: [{ ...generee, actions: ['scan', 'remise'] }] }] });
  ouvrir('/etablissements/7/attestation');
  expect(await screen.findByRole('button', { name: 'Indiquer la remise' })).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: "Annuler l'attestation" })).not.toBeInTheDocument();
});

test('vérification publique : chaque état, puis jeton inconnu', async () => {
  const anonyme = { utilisateur: null, jeton_csrf: 'jeton' };
  const ouvrirAvec = (reponse: [number, unknown]) => {
    cleanup();
    serveur({ 'GET /api/session': [200, anonyme], 'GET /api/verifier/abc': reponse });
    ouvrir('/verifier/abc');
  };
  ouvrirAvec([200, verification]);
  expect(await screen.findByText('Ce document est conforme aux données du répertoire.')).toBeInTheDocument();
  expect(screen.getByText(verification.matricule)).toBeInTheDocument();

  ouvrirAvec([200, { ...verification, etat: 'ANNULEE' }]);
  expect(await screen.findByRole('heading', { name: 'Attestation annulée' })).toBeInTheDocument();
  expect(screen.queryByText(/conforme/)).not.toBeInTheDocument();

  for (const [etat, titre, message] of [
    ['NON_SIGNEE', 'Attestation non encore signée', /n'est pas encore enregistré/],
    ['MATRICULE_CORRIGE', 'Attestation valide', /a été corrigé depuis/],
    ['DONNEES_MODIFIEES', 'Attestation valide', /ont changé depuis/],
  ] as const) {
    ouvrirAvec([200, { ...verification, etat }]);
    expect(await screen.findByRole('heading', { name: titre })).toBeInTheDocument();
    expect(screen.getByText(message)).toBeInTheDocument();
    expect(screen.queryByText(/conforme/)).not.toBeInTheDocument();
  }

  ouvrirAvec([404, { cle: 'erreur.introuvable', message: 'x' }]);
  expect(await screen.findByText('Aucune attestation ne correspond à cette adresse.')).toBeInTheDocument();
});
