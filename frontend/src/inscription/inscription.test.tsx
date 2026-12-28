import { fireEvent, screen, waitFor } from '@testing-library/react';
import { expect, test } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';
import { empreinte } from './sha256';

const debut = { etape: 'identification', contact: null, reference_requise: true, code_requis: true, demande_manuelle: true, defi: { sel: 'abc', bits: 4, secondes: 0 } };

function saisir(champs: Record<string, string>) {
  for (const [libelle, valeur] of Object.entries(champs)) {
    fireEvent.change(screen.getByLabelText(libelle), { target: { value: valeur } });
  }
}
/** Par son adresse : l'état de la connexion est vérifié à tout moment, le dernier appel peut être celui-là. */
const recu = (appels: ReturnType<typeof simulerServeur>, cle: string) => appels.findLast((appel) => appel.cle === cle)?.donnees;
const cliquer = (nom: string) => fireEvent.click(screen.getByRole('button', { name: nom }));

const IDENTITE = {
  "Matricule de l'établissement": '2FA1GSFJP00012026',
  "Nom de l'établissement": 'Lycée',
  "Nom du chef d'établissement en poste": 'Essai',
  "Référence de l'arrêté d'ouverture": 'N° 2',
};

test('parcours en quatre étapes', async () => {
  const appels = simulerServeur({
    'GET /api/inscription': [200, debut],
    'POST /api/inscription/identification': [200, { ...debut, etape: 'code', contact: 'm***@exemple.cm' }],
    'POST /api/inscription/code/envoi': [200, { ...debut, etape: 'code', contact: 'm***@exemple.cm' }],
    'POST /api/inscription/code': [200, { ...debut, etape: 'compte' }],
    'POST /api/inscription/compte': [202, { etape: 'confirmation' }],
  });
  ouvrir('/connexion');
  fireEvent.click(await screen.findByRole('link', { name: 'Créer le compte de mon établissement' }));
  expect(await screen.findByText('Étape 1 sur 4')).toBeInTheDocument();
  saisir(IDENTITE);
  cliquer('Continuer');

  expect(await screen.findByText(/envoyé à m\*\*\*@exemple.cm/)).toBeInTheDocument();
  expect(screen.getByRole('heading', { name: 'Code de vérification' })).toHaveFocus();
  cliquer('Recevoir un nouveau code');
  expect(await screen.findByText(/nouveau code a été envoyé/)).toBeInTheDocument();
  saisir({ 'Code reçu': '123 456' });
  cliquer('Continuer');

  const { preuve, ...identite } = appels.find((appel) => appel.cle === 'POST /api/inscription/identification')?.donnees as Record<string, string>;
  expect(identite).toEqual({ matricule: '2FA1GSFJP00012026', nom: 'Lycée', chef: 'Essai', reference: 'N° 2', site_web: '' });
  expect(Math.clz32(empreinte(`abc:${preuve ?? ''}`))).toBeGreaterThanOrEqual(4);

  await screen.findByRole('heading', { name: 'Votre compte' });
  saisir({ 'Votre nom': 'Essai', 'Adresse électronique': 'moi@exemple.cm', 'Votre téléphone': '699001122', 'Mot de passe': 'Okola-Lycee-2026!', 'Confirmer le mot de passe': 'autre' });
  fireEvent.click(screen.getByLabelText("J'accepte les conditions d'utilisation"));
  cliquer('Créer le compte');
  expect(await screen.findByText('Les deux mots de passe sont différents.')).toBeInTheDocument();
  saisir({ 'Confirmer le mot de passe': 'Okola-Lycee-2026!' });
  cliquer('Créer le compte');

  expect(await screen.findByText(/envoyé à moi@exemple.cm/)).toBeInTheDocument();
  expect(appels.find((appel) => appel.cle === 'POST /api/inscription/compte')?.donnees).toEqual({
    nom: 'Essai', prenom: '', email: 'moi@exemple.cm', telephone: '699001122', mot_de_passe: 'Okola-Lycee-2026!', langue: 'fr', conditions: true,
  });
  cliquer('Corriger mon adresse ou renvoyer le courriel');
  expect(await screen.findByRole('heading', { name: 'Votre compte' })).toBeInTheDocument();
  expect(screen.getByLabelText('Votre nom')).toHaveValue('Essai');
});

test('parcours expiré : retour à la première étape, avec la raison', async () => {
  let etape = 'code';
  simulerServeur({
    'GET /api/inscription': () => [200, { ...debut, etape, contact: 'm***@exemple.cm' }],
    'POST /api/inscription/code': () => {
      etape = 'identification';
      return [409, { cle: 'inscription.expiree', message: "L'inscription a pris trop de temps." }];
    },
  });
  ouvrir('/inscription');
  fireEvent.change(await screen.findByLabelText('Code reçu'), { target: { value: '123456' } });
  cliquer('Continuer');
  expect(await screen.findByText('Étape 1 sur 4')).toBeInTheDocument();
  expect(screen.getByRole('alert')).toHaveTextContent("L'inscription a pris trop de temps.");
});

test('refus : message du serveur, toujours suivi des mêmes issues', async () => {
  simulerServeur({
    'GET /api/inscription': [200, debut],
    'POST /api/inscription/identification': [422, { cle: 'inscription.refusee', message: 'Les informations ne correspondent pas.' }],
  });
  ouvrir('/inscription');
  await screen.findByLabelText("Matricule de l'établissement");
  expect(screen.queryByRole('link', { name: /Mot de passe oublié/ })).not.toBeInTheDocument();
  saisir(IDENTITE);
  cliquer('Continuer');
  expect(await screen.findByRole('alert')).toHaveTextContent('Les informations ne correspondent pas.');
  expect(screen.getByRole('link', { name: /Mot de passe oublié/ })).toBeInTheDocument();
  expect(screen.getByRole('link', { name: /Demander le compte à votre direction/ })).toHaveAttribute('href', '/inscription/demande');
  expect(screen.getByLabelText("Matricule de l'établissement")).toHaveValue('2FA1GSFJP00012026');
});

test("chaque essai refusé demande un nouveau défi", async () => {
  let sel = 0;
  const appels = simulerServeur({
    'GET /api/inscription': () => [200, { ...debut, defi: { ...debut.defi, sel: `sel${String((sel += 1))}` } }],
    'POST /api/inscription/identification': [422, { cle: 'inscription.robot', message: 'La vérification automatique a échoué.' }],
  });
  ouvrir('/inscription');
  await screen.findByLabelText("Matricule de l'établissement");
  saisir(IDENTITE);
  for (const attendu of ['sel1', 'sel2']) {
    await waitFor(() => {
      expect(screen.getByRole('button', { name: 'Continuer' })).toBeEnabled();
    });
    cliquer('Continuer');
    await waitFor(() => {
      expect(sel).toBe(Number(attendu.slice(3)) + 1);
    });
    const envoye = appels.findLast((appel) => appel.cle === 'POST /api/inscription/identification')?.donnees as { preuve: string };
    expect(Math.clz32(empreinte(`${attendu}:${envoye.preuve}`))).toBeGreaterThanOrEqual(4);
  }
});

test('empreinte SHA-256 : exemples de la norme', () => {
  expect(empreinte('abc').toString(16)).toBe('ba7816bf');
  expect(empreinte('').toString(16)).toBe('e3b0c442');
  expect(empreinte('abcdbcdecdefdefgefghfghighijhijkijkljklmklmnlmnomnopnopq').toString(16)).toBe('248d6a61');
});

test('demande manuelle avec un justificatif', async () => {
  const appels = simulerServeur({ 'GET /api/inscription': [200, debut], 'POST /api/inscription/demande': [202, { etape: 'demande' }] });
  ouvrir('/inscription/demande');
  await screen.findByLabelText("Matricule de l'établissement");
  saisir({
    "Matricule de l'établissement": '2FA1GSFJP00012026', "Nom de l'établissement": 'Lycée', "Nom du chef d'établissement en poste": 'Essai',
    'Votre nom': 'Essai', 'Adresse électronique': 'moi@exemple.cm', 'Votre téléphone': '699001122',
  });
  fireEvent.change(screen.getByLabelText('Justificatif'), { target: { files: [new File(['%PDF'], 'nomination.pdf', { type: 'application/pdf' })] } });
  expect(screen.getByText('Fichier choisi : nomination.pdf')).toBeInTheDocument();
  fireEvent.click(screen.getByLabelText("J'accepte les conditions d'utilisation"));
  // jsdom ignore le fichier choisi : le test visuel vérifie son envoi.
  fireEvent.submit(screen.getByLabelText('Justificatif'));
  expect(await screen.findByText(/vous répondra à moi@exemple.cm/)).toBeInTheDocument();
  const envoye = recu(appels, 'POST /api/inscription/demande') as Record<string, unknown>;
  expect(envoye).toMatchObject({ matricule: '2FA1GSFJP00012026', demandeur_nom: 'Essai', site_web: '', conditions: '1', langue: 'fr' });
  expect(Math.clz32(empreinte(`abc:${String(envoye.preuve)}`))).toBeGreaterThanOrEqual(4);
});

test('demande manuelle fermée', async () => {
  simulerServeur({ 'GET /api/inscription': [200, { ...debut, demande_manuelle: false }] });
  ouvrir('/inscription/demande');
  expect(await screen.findByText(/ne sont pas ouvertes/)).toBeInTheDocument();
});

test('activation après une demande approuvée : choix du mot de passe', async () => {
  const appels = simulerServeur({ 'POST /api/inscription/activation': [204] });
  ouvrir('/inscription/activer#jeton-recu');
  await screen.findByLabelText('Nouveau mot de passe');
  saisir({ 'Nouveau mot de passe': 'Okola-Lycee-2026!', 'Confirmer le mot de passe': 'Okola-Lycee-2026!' });
  fireEvent.submit(screen.getByLabelText('Nouveau mot de passe'));
  expect(await screen.findByText('Le compte de votre établissement est actif.')).toBeInTheDocument();
  expect(recu(appels, 'POST /api/inscription/activation')).toEqual({ jeton: 'jeton-recu', mot_de_passe: 'Okola-Lycee-2026!' });
});

test('activation par le lien reçu', async () => {
  const appels = simulerServeur({ 'POST /api/inscription/confirmation': [204] });
  ouvrir('/inscription/confirmer#jeton-recu');
  fireEvent.click(await screen.findByRole('button', { name: 'Activer le compte' }));
  expect(await screen.findByText("Le compte de votre établissement est actif.")).toBeInTheDocument();
  expect(recu(appels, 'POST /api/inscription/confirmation')).toEqual({ jeton: 'jeton-recu' });
});

test("un compte d'établissement n'a que sa fiche dans le menu", async () => {
  simulerServeur({
    'GET /api/session': [200, { utilisateur: { email: 'moi@exemple.cm', role: 'ETABLISSEMENT', langue: 'fr', permissions: ['etablissement.voir'], etablissement: 12 }, jeton_csrf: 'jeton' }],
  });
  ouvrir('/');
  expect(await screen.findByRole('link', { name: 'Mon établissement' })).toHaveAttribute('href', '/etablissements/12');
  expect(screen.queryByRole('link', { name: 'Établissements' })).not.toBeInTheDocument();
});
