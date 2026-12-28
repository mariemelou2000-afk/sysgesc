import { fireEvent, screen, within } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import { ouvrir, simulerServeur } from '../tests/serveur';

beforeEach(() => {
  // jsdom ne sait ni ouvrir ni fermer un dialogue modal.
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

const API = '/api/admin/utilisateurs';
const desg = { id: 1, code: 'DESG', libelle: 'Enseignement général' };
const den = { id: 3, code: 'DEN', libelle: 'Enseignement normal' };
const eniet = { id: 8, code: 'NORMAL_TECHNIQUE', libelle: 'Normal technique (ENIET)' };
const options = {
  roles: ['DIRECTEUR', 'RESPONSABLE', 'AGENT', 'CONSULTATION'],
  global_lecture: true,
  peut_habiliter: true,
  limites: null,
  secteurs: [
    { code: 'PUBLIC', libelle: 'Public' },
    { code: 'PRIVE', libelle: 'Privé' },
  ],
  directions: [desg, den],
  branches: [{ ...eniet, direction: 3 }],
  unites: [{ id: 5, code: 'SFS', libelle: 'Service du fichier', direction: 1 }],
};
const compte = {
  id: 7, email: 'cadre@minesec.test', nom: 'Mbarga', prenom: 'Marthe', telephone: null, langue: 'fr',
  role: 'RESPONSABLE', peut_deleguer: true, peut_gerer_referentiels: false, unite: null,
  perimetres: [
    { direction: desg, secteur: 'PRIVE', branche: null, global_lecture: false },
    { direction: null, secteur: null, branche: null, global_lecture: true },
  ],
  etat: 'ACTIF', motif_suspension: null, cree_par: 'admin@minesec.test',
  cree_le: '2026-12-27T10:00:00+00:00', derniere_connexion_le: null, provisoire_expire_le: null,
  droits: { modifier: true, changer_adresse: true, suspendre: true, provisoire: false, retablir: true },
};

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  return simulerServeur({
    'GET /api/session': [200, { utilisateur: { email: 'admin@minesec.test', role: 'SUPER_ADMIN', langue: 'fr', permissions: ['utilisateur.deleguer', 'referentiel.gerer'] }, jeton_csrf: 'jeton' }],
    [`GET ${API}?`]: [200, { utilisateurs: [compte], total: 1, page: 1, pages: 1 }],
    [`GET ${API}/options`]: [200, options],
    [`GET ${API}/7`]: [200, compte],
    ...autres,
  });
}

const cliquer = (nom: string) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};
const saisir = (champ: HTMLElement, value: string) => {
  fireEvent.change(champ, { target: { value } });
};

test('la liste montre rôle, périmètres et état, et se filtre', async () => {
  const appels = serveur();
  ouvrir('/');
  fireEvent.click(await screen.findByRole('link', { name: 'Comptes' }));
  const ligne = await screen.findByRole('row', { name: /Marthe Mbarga/ });
  for (const texte of ['Responsable', 'DESG, Privé', 'Toutes les directions, en consultation', 'Jamais connecté']) {
    expect(within(ligne).getByText(texte)).toBeInTheDocument();
  }

  cliquer('Filtres');
  saisir(await screen.findByLabelText('Rôle'), 'AGENT');
  fireEvent.click(screen.getByRole('button', { name: 'Afficher', hidden: true }));
  await screen.findByRole('button', { name: 'Filtres (1)' });
  expect(appels.at(-1)?.cle).toBe(`GET ${API}?role=AGENT`);
});

test('créer un compte en deux étapes ; une adresse déjà prise est signalée à la seconde', async () => {
  let refuser = true;
  const appels = serveur({
    [`POST ${API}`]: () =>
      refuser
        ? [422, { message: 'Certaines informations sont invalides.', violations: [
            { champ: 'email', cle: 'x', message: 'Un compte existe déjà.' },
            { champ: 'perimetres.1.branche', cle: 'y', message: 'Branche refusée.' },
          ] }]
        : [201, { ...compte, courriel_envoye: true }],
  });
  const routeur = ouvrir('/utilisateurs/nouveau');
  saisir(await screen.findByLabelText('Nom'), ' Mbarga ');
  saisir(screen.getByLabelText('Adresse électronique'), 'cadre@minesec.test');
  cliquer('Enregistrer et continuer');

  await screen.findByRole('heading', { name: 'Rôle et périmètre' });
  expect(screen.queryByText('Autorisations particulières')).not.toBeInTheDocument();
  saisir(screen.getByLabelText('Rôle'), 'RESPONSABLE');
  fireEvent.click(screen.getByLabelText('Peut créer des comptes de rang inférieur'));
  const ligne = (rang: number) => within(screen.getByRole('group', { name: `Périmètre ${String(rang)}` }));
  saisir(ligne(1).getByLabelText('Direction'), 'global');
  cliquer('Ajouter un périmètre');
  saisir(ligne(2).getByLabelText('Direction'), '3');
  saisir(ligne(2).getByLabelText('Secteur'), 'PUBLIC');
  saisir(ligne(2).getByLabelText('Branche'), '8');
  cliquer('Créer et inviter');

  expect(await screen.findByText(/Adresse électronique : Un compte existe déjà/)).toBeInTheDocument();
  expect(ligne(2).getByLabelText('Branche')).toHaveAccessibleDescription('Branche refusée.');
  refuser = false;
  cliquer('Créer et inviter');
  await screen.findByText(/Un courriel a été envoyé/);
  expect(routeur.state.location.pathname).toBe('/utilisateurs/7');
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))?.donnees).toEqual({
    nom: 'Mbarga', prenom: null, email: 'cadre@minesec.test', telephone: null, langue: 'fr',
    role: 'RESPONSABLE', peut_deleguer: true, peut_gerer_referentiels: false, unite: null,
    perimetres: [{ global_lecture: true }, { direction: 3, secteur: 'PUBLIC', branche: 8 }],
  });
});

test('modifier : les valeurs actuelles sont reprises, une ligne se retire', async () => {
  const appels = serveur({ [`PUT ${API}/7`]: [200, compte] });
  ouvrir('/utilisateurs/7');
  await screen.findByRole('heading', { name: 'Marthe Mbarga' });
  cliquer('Retirer le périmètre 2');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toMatchObject({
    role: 'RESPONSABLE', peut_deleguer: true, perimetres: [{ direction: 1, secteur: 'PRIVE', branche: null }],
  });
});

test('suspendre avec un motif, puis lever la suspension', async () => {
  const appels = serveur({
    [`POST ${API}/7/suspension`]: [200, { ...compte, etat: 'SUSPENDU', motif_suspension: 'Congé' }],
    [`DELETE ${API}/7/suspension`]: [200, compte],
  });
  ouvrir('/utilisateurs/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Suspendre le compte' }));
  const dialogue = within(screen.getByRole('dialog'));
  saisir(dialogue.getByLabelText('Motif'), 'Congé');
  fireEvent.click(dialogue.getByRole('button', { name: 'Suspendre le compte' }));
  await screen.findByText('Motif de la suspension : Congé');
  expect(appels.at(-1)?.donnees).toEqual({ motif: 'Congé' });
  expect(screen.queryByRole('button', { name: 'Réinitialiser le mot de passe' })).not.toBeInTheDocument();

  cliquer('Lever la suspension');
  fireEvent.click(screen.getByRole('button', { name: 'Confirmer', hidden: true }));
  expect(await screen.findByRole('button', { name: 'Suspendre le compte' })).toBeInTheDocument();
});

test('un courriel qui ne part pas est signalé', async () => {
  serveur({ [`POST ${API}/7/reinitialisation`]: [200, { ...compte, courriel_envoye: false }] });
  ouvrir('/utilisateurs/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Réinitialiser le mot de passe' }));
  fireEvent.click(screen.getByRole('button', { name: 'Confirmer', hidden: true }));
  expect(await screen.findByText(/n'est pas parti/)).toBeInTheDocument();
});

test('son propre compte : aucune action sur l’accès, rôle fixe', async () => {
  serveur({
    [`GET ${API}/1`]: [200, { ...compte, id: 1, email: 'admin@minesec.test', role: 'SUPER_ADMIN', perimetres: [], droits: { modifier: true, changer_adresse: true, suspendre: false, provisoire: false, retablir: false } }],
  });
  ouvrir('/utilisateurs/1');
  const role = await screen.findByLabelText('Rôle');
  expect(within(role).getAllByRole('option')).toHaveLength(1);
  expect(screen.queryByText('Accès au compte')).not.toBeInTheDocument();
  expect(screen.queryByRole('group', { name: /Périmètre/ })).not.toBeInTheDocument();
});

test('le périmètre proposé tient dans celui de l’utilisateur connecté', async () => {
  serveur({
    [`GET ${API}/options`]: [200, {
      ...options, roles: ['AGENT', 'RESPONSABLE'], global_lecture: false, peut_habiliter: false,
      limites: [{ direction: 1, secteur: 'PRIVE', branche: null }, { direction: 3, secteur: null, branche: 8 }],
    }],
  });
  ouvrir('/utilisateurs/nouveau');
  saisir(await screen.findByLabelText('Nom'), 'Mbarga');
  saisir(screen.getByLabelText('Adresse électronique'), 'cadre@minesec.test');
  cliquer('Enregistrer et continuer');
  saisir(await screen.findByLabelText('Rôle'), 'RESPONSABLE');
  expect(screen.queryByLabelText(/Peut gérer les listes/)).not.toBeInTheDocument();

  const choix = (champ: string) =>
    within(screen.getByLabelText(champ)).getAllByRole('option').map(({ textContent }) => textContent);
  expect(choix('Direction')).not.toContain('Toutes les directions, en consultation');
  saisir(screen.getByLabelText('Direction'), '1');
  expect(choix('Secteur')).toEqual(['Privé']);
  expect(screen.getByLabelText('Secteur')).toHaveValue('PRIVE');
  saisir(screen.getByLabelText('Direction'), '3');
  expect(choix('Secteur')).toEqual(['Public et privé', 'Public', 'Privé']);
  expect(choix('Branche')).toEqual(['Normal technique (ENIET)']);
  expect(screen.getByLabelText('Branche')).toHaveValue('8');
});

test('un compte créé puis élargi par un autre : lecture seule, mais il se suspend', async () => {
  serveur({
    [`GET ${API}/7`]: [200, { ...compte, droits: { modifier: false, changer_adresse: true, suspendre: true, provisoire: false, retablir: false } }],
  });
  ouvrir('/utilisateurs/7');
  await screen.findByText('Vous ne pouvez pas modifier ce compte.');
  expect(screen.getByLabelText('Nom')).toBeDisabled();
  expect(screen.queryByRole('button', { name: 'Enregistrer' })).not.toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Suspendre le compte' })).toBeEnabled();
});

test('compte déjà utilisé : un délégué voit l’adresse sans pouvoir la changer', async () => {
  serveur({
    [`GET ${API}/7`]: [200, { ...compte, droits: { ...compte.droits, changer_adresse: false } }],
  });
  ouvrir('/utilisateurs/7');
  const adresse = await screen.findByLabelText('Adresse électronique');
  expect(adresse).toHaveAttribute('readonly');
  expect(adresse).toHaveAccessibleDescription(/seul un super-administrateur/);
  expect(screen.getByLabelText('Nom')).toBeEnabled();
});

test('mot de passe provisoire : affiché après confirmation', async () => {
  const provisoire = { ...compte, droits: { ...compte.droits, provisoire: true } };
  serveur({
    [`GET ${API}/7`]: [200, provisoire],
    [`POST ${API}/7/mot-de-passe-provisoire`]: [200, { ...provisoire, provisoire_expire_le: '2026-12-31T10:00:00+00:00', mot_de_passe_provisoire: 'abcd-efgh-2345' }],
  });
  ouvrir('/utilisateurs/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Donner un mot de passe provisoire' }));
  fireEvent.click(screen.getByRole('button', { name: 'Confirmer', hidden: true }));
  expect(await screen.findByText('abcd-efgh-2345')).toBeInTheDocument();
  expect(screen.getByText(/en attente de changement/)).toBeInTheDocument();
});
