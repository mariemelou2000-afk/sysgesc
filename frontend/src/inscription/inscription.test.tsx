import { fireEvent, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

const debut = { etape: 'identification', contact: null, reference_requise: true, code_requis: true };

function saisir(champs: Record<string, string>) {
  for (const [libelle, valeur] of Object.entries(champs)) {
    fireEvent.change(screen.getByLabelText(libelle), { target: { value: valeur } });
  }
}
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
  expect(screen.getByLabelText("Matricule de l'établissement")).toHaveValue('2FA1GSFJP00012026');
});

test('activation par le lien reçu', async () => {
  const appels = simulerServeur({ 'POST /api/inscription/confirmation': [204] });
  ouvrir('/inscription/confirmer#jeton-recu');
  fireEvent.click(await screen.findByRole('button', { name: 'Activer le compte' }));
  expect(await screen.findByText("Le compte de votre établissement est actif.")).toBeInTheDocument();
  expect(appels.at(-1)?.donnees).toEqual({ jeton: 'jeton-recu' });
});

test("un compte d'établissement n'a que sa fiche dans le menu", async () => {
  simulerServeur({
    'GET /api/session': [200, { utilisateur: { email: 'moi@exemple.cm', role: 'ETABLISSEMENT', langue: 'fr', permissions: ['etablissement.voir'], etablissement: 12 }, jeton_csrf: 'jeton' }],
  });
  ouvrir('/');
  expect(await screen.findByRole('link', { name: 'Mon établissement' })).toHaveAttribute('href', '/etablissements/12');
  expect(screen.queryByRole('link', { name: 'Établissements' })).not.toBeInTheDocument();
});
