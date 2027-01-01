import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { beforeEach, expect, test, vi } from 'vitest';
import i18next from '../i18n';
import { ouvrir, simulerServeur } from '../tests/serveur';
import type Carte from './Carte';
import { aucunDroit, carte, catalogue, categoriesMedias, classesProposees, colonnes, completude, couverture, equipementsProposes, fiche, geographie, liste, options, session } from './jeu';

// Leaflet demande une vraie mise en page : la carte elle-même est contrôlée par Playwright.
vi.mock('./Carte', () => ({
  default: ({ point, attente, onPointer }: ComponentProps<typeof Carte>) => (
    <button
      type="button"
      data-point={point && `${String(point.latitude)};${String(point.longitude)}`}
      data-attente={attente && `${String(attente.latitude)};${String(attente.longitude)}`}
      onClick={() => onPointer?.({ latitude: 3.12345678, longitude: 11.1 })}
    >
      carte simulée
    </button>
  ),
}));

const API = '/api/etablissements';
const enregistree = { ...fiche, modifie_le: '2026-12-27T10:05:00+00:00' };

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function () {
    this.open = false;
    this.dispatchEvent(new Event('close'));
  };
});

function serveur(autres: Parameters<typeof simulerServeur>[0] = {}) {
  return simulerServeur({
    'GET /api/session': [200, session],
    [`GET ${API}/options`]: [200, options],
    [`GET ${API}/7`]: [200, fiche],
    'GET /api/filtres/catalogue': [200, catalogue],
    [`GET ${API}/colonnes`]: [200, colonnes],
    [`POST ${API}/recherche`]: [200, liste],
    'GET /api/geographie': [200, geographie],
    'GET /api/carte': [200, carte],
    ...autres,
  });
}
const cliquer = (nom: string) => {
  fireEvent.click(screen.getByRole('button', { name: nom }));
};
const saisir = (libelle: string, value: string) => {
  fireEvent.change(screen.getByLabelText(libelle), { target: { value } });
};
const choix = (libelle: string) =>
  within(screen.getByLabelText(libelle)).getAllByRole('option').map(({ textContent }) => textContent);

test('un seul type possible : il est déduit, et seuls les ordres permis sont proposés', async () => {
  const appels = serveur({
    [`GET ${API}/options`]: [200, {
      ...options,
      types_enseignement: [options.types_enseignement[0]],
      limites: [{ direction: 1, secteur: 'PRIVE', branche: null }],
    }],
    [`POST ${API}`]: [201, fiche],
    [`PUT ${API}/7/identite`]: [200, enregistree],
  });
  ouvrir('/etablissements/nouveau');
  await screen.findByLabelText("Nom de l'établissement");
  saisir("Nom de l'établissement", ' Collège A ');
  expect(screen.getByText("Type d'enseignement : Général")).toBeInTheDocument();
  expect(choix('Ordre')).toEqual(['Choisir…', 'Privé laïc']);
  expect(choix('Statut')).toEqual(['Choisir…', 'Ouvert et fonctionnel', 'Non fonctionnel']);
  saisir('Ordre', '22');
  saisir('Statut', '32');
  saisir('Raison', '41');
  saisir('Précisez la raison', 'Inondation');
  saisir('Depuis le', '2024-02-28');
  cliquer('Enregistrer et continuer');
  await screen.findByRole('heading', { name: 'Actes' });
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))).toMatchObject({
    cle: `POST ${API}`,
    donnees: {
      nom: 'Collège A', type_enseignement: 11, ordre: 22, branche: null, natures: [],
      statut: { statut: 32, depuis: '2024-02-28', raison: 41, raison_autre: 'Inondation' },
    },
  });

  // Revenir corriger la première étape modifie la fiche, statut compris, sans en créer une seconde.
  cliquer('Précédent');
  saisir('Statut', '31');
  cliquer('Enregistrer et continuer');
  await screen.findByRole('heading', { name: 'Actes' });
  expect(appels.findLast(({ cle }) => !cle.startsWith('GET'))).toMatchObject({
    cle: `PUT ${API}/7/identite`,
    donnees: { statut: { statut: 31, depuis: '2024-02-28', raison: null, raison_autre: null } },
  });
});

test('plusieurs directions : la direction commande le type, puis la branche ou les natures', async () => {
  serveur();
  ouvrir('/etablissements/nouveau');
  await screen.findByLabelText('Direction');
  expect(screen.queryByLabelText("Type d'enseignement")).not.toBeInTheDocument();
  saisir('Direction', '2');
  expect(choix("Type d'enseignement")).toEqual(['Choisir…', 'Technique', 'Polyvalent']);
  saisir("Type d'enseignement", '13');
  expect(within(screen.getByRole('group', { name: 'Natures techniques' })).getAllByRole('checkbox')).toHaveLength(2);
  saisir('Direction', '3');
  expect(screen.queryByRole('group', { name: 'Natures techniques' })).not.toBeInTheDocument();
  expect(choix('Branche')).toEqual(['Choisir…', 'Normal général', 'Normal technique']);
});

test('la fiche montre les rubriques et mène à leur modification', async () => {
  const appels = serveur({ [`PUT ${API}/7/profil`]: [200, enregistree] });
  const routeur = ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  expect(screen.getByText('Brouillon')).toBeInTheDocument();
  expect(screen.getByText('Depuis le 28/02/2024')).toBeInTheDocument();
  expect(screen.getAllByText('Non renseigné').length).toBeGreaterThan(0);

  fireEvent.click(screen.getByRole('link', { name: "Modifier : Profil d'immatriculation" }));
  expect(await screen.findByLabelText('Sous-système')).toHaveValue('51');
  saisir('Superficie (m²)', '12 500');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(routeur.state.location.pathname).toBe('/etablissements/7');
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({
    sous_systeme: 51, cycle: null, mode_fonctionnement: null, regime: null, titre_propriete: null, superficie_m2: 12500,
  });
});

test('en tête de la fiche : la couverture et le logo validés, puis le téléchargement ouvert à tous', async () => {
  const photo = 'Photo de couverture de Lycée de Test';
  const ouvrirFiche = async (medias: typeof fiche.medias) => {
    serveur({ [`GET ${API}/7`]: [200, { ...fiche, medias, droits: aucunDroit }] });
    ouvrir('/etablissements/7');
    expect(await screen.findByRole('link', { name: 'Télécharger la fiche (PDF)' })).toHaveAttribute('href', `${API}/7/pdf`);
  };
  await ouvrirFiche([couverture, ...fiche.medias]);
  expect(screen.getByRole('img', { name: photo })).toHaveAttribute('src', `${API}/7/medias/290/fichier`);
  expect(screen.getByRole('img', { name: 'Logo de Lycée de Test' })).toHaveAttribute('src', `${API}/7/medias/291/miniature`);

  cleanup();
  await ouvrirFiche([{ ...couverture, statut: 'EN_ATTENTE' }]);
  expect(screen.queryByRole('img', { name: photo })).not.toBeInTheDocument();
  expect(screen.queryByRole('img', { name: 'Logo de Lycée de Test' })).not.toBeInTheDocument();
});

test('un refus du serveur s’affiche sous le champ, la saisie reste', async () => {
  serveur({
    [`PUT ${API}/7/contacts`]: [422, { message: 'Invalide.', violations: [{ champ: 'telephone', cle: 'x', message: 'Numéro refusé.' }] }],
  });
  ouvrir('/etablissements/7/modifier/contacts');
  await screen.findByLabelText('Téléphone');
  saisir('Téléphone', '12');
  cliquer('Enregistrer');
  expect(await screen.findByText('Numéro refusé.')).toBeInTheDocument();
  expect(screen.getByLabelText('Téléphone')).toHaveValue('12');
});

test('sans droit : ni bouton, ni formulaire, ni contacts', async () => {
  const appels = serveur({
    [`GET ${API}/7`]: [200, { ...fiche, contacts: null, chefs: null, droits: aucunDroit }],
  });
  ouvrir('/etablissements/7');
  // Contacts, fondateur et chefs.
  expect(await screen.findAllByText("Votre compte n'a pas accès à ces informations.")).toHaveLength(3);
  expect(screen.queryByRole('link', { name: /Modifier/ })).not.toBeInTheDocument();
  ouvrir('/etablissements/7/modifier/contacts');
  await screen.findByText(/sans modifier cette rubrique/);
  expect(screen.queryByLabelText('Téléphone')).not.toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.endsWith('/options'))).toBe(false);
});

test('un arrondissement trouvé par son nom remplit région et département', async () => {
  const appels = serveur({
    [`GET ${API}/7`]: [200, { ...fiche, homonymes: [{ id: 9, nom: 'LYCEE DE TEST' }] }],
    [`PUT ${API}/7/localisation`]: [200, enregistree],
  });
  ouvrir('/etablissements/7');
  expect(await screen.findByRole('link', { name: 'LYCEE DE TEST' })).toHaveAttribute('href', '/etablissements/9');
  fireEvent.click(screen.getByRole('link', { name: 'Modifier : Localisation' }));
  expect(await screen.findByLabelText('Arrondissement')).toHaveValue('83');
  expect(choix('Arrondissement')).toEqual(['À compléter plus tard', 'Yaoundé 1', 'Yaoundé 2']);

  saisir('Trouver un arrondissement', 'YAOUNDE');
  expect(screen.getByText('Arrondissements trouvés : 2')).toBeInTheDocument();
  saisir('Trouver un arrondissement', 'douala');
  cliquer('Douala 1 Wouri, Littoral');
  expect(screen.getByLabelText('Région')).toHaveValue('91');
  expect(screen.getByLabelText('Département')).toHaveValue('92');
  expect(screen.getByLabelText('Arrondissement')).toHaveValue('93');

  // Changer de région vide ce qui en dépend et filtre les listes.
  saisir('Région', '81');
  expect(screen.getByLabelText('Arrondissement')).toHaveValue('');
  expect(choix('Département')).toEqual(['Tous les départements', 'Mfoundi']);
  saisir('Arrondissement', '84');
  expect(screen.getByLabelText('Département')).toHaveValue('82');
  saisir('Chefferie', 'Quartier A');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ arrondissement: 84, zone: 55, ville: 'Yaoundé', chefferie: 'Quartier A' });
});

test('liste : sans droit, pas de création', async () => {
  serveur();
  ouvrir('/etablissements');
  expect(await screen.findByRole('link', { name: 'Nouvel établissement' })).toBeInTheDocument();

  cleanup();
  serveur({
    'GET /api/session': [200, { ...session, utilisateur: { ...session.utilisateur, permissions: ['etablissement.voir'] } }],
  });
  ouvrir('/etablissements');
  await screen.findByRole('link', { name: 'Lycée de Test' });
  expect(screen.queryByRole('link', { name: 'Nouvel établissement' })).not.toBeInTheDocument();
});

test('pièces : le fichier part dès qu’il est choisi, un refus s’affiche sous le champ', async () => {
  const recue = { ...fiche.pieces?.[0], id: 112, type: options.types_piece[1], nom: 'ouverture.pdf' };
  const appels = serveur({
    [`POST ${API}/7/pieces`]: [201, recue],
    [`POST ${API}/7/pieces/111/remplacement`]: [422, {
      cle: 'erreur.donnees_invalides', message: 'Invalide',
      violations: [{ champ: 'fichier', cle: 'fichier.type', message: 'Choisissez un fichier PDF, JPEG ou PNG.' }],
    }],
  });
  ouvrir('/etablissements/7/modifier/pieces');
  const choisir = (libelle: string) => {
    fireEvent.change(screen.getByLabelText(libelle), {
      target: { files: [new File(['%PDF-'], 'ouverture.pdf', { type: 'application/pdf' })] },
    });
  };
  await screen.findByRole('heading', { name: 'Copie de l’arrêté d’ouverture'.replaceAll('’', "'") });
  choisir("Ajouter un fichier : Copie de l'arrêté d'ouverture");
  expect(await screen.findByRole('link', { name: /^ouverture.pdf/ })).toHaveAttribute('href', `${API}/7/pieces/112/fichier`);
  expect(appels.at(-1)).toMatchObject({ donnees: { type_piece: '102', fichier: expect.any(File) as File } });
  expect(appels.at(-1)?.entetes).not.toHaveProperty('Content-Type');

  choisir('Remplacer : arrete-creation-lycee-de-test-2019.pdf');
  expect(await screen.findByText('Choisissez un fichier PDF, JPEG ou PNG.')).toBeInTheDocument();
});

test('actes : tout part ensemble, avec la pièce envoyée et les nouvelles extensions', async () => {
  const appels = serveur({
    [`POST ${API}/7/pieces`]: [201, { ...fiche.pieces?.[0], id: 112, type: options.types_piece[1], nom: 'ouverture.pdf' }],
    [`PUT ${API}/7/actes`]: [422, {
      cle: 'erreur.donnees_invalides', message: 'Invalide',
      violations: [{ champ: 'extensions[1].reference', cle: 'referentiel.requis', message: 'Référence requise' }],
    }],
  });
  ouvrir('/etablissements/7/modifier/actes');
  const groupe = async (nom: string, rang = 0) => within((await screen.findAllByRole('group', { name: nom }))[rang] as HTMLElement);
  const ouverture = await groupe("Arrêté d'ouverture");
  fireEvent.change(ouverture.getByLabelText('Référence'), { target: { value: 'N° 45' } });
  fireEvent.change(ouverture.getByLabelText("Date de l'arrêté"), { target: { value: '2001-09-03' } });
  fireEvent.change(ouverture.getByLabelText(/^Ajouter un fichier/), { target: { files: [new File(['%PDF-'], 'ouverture.pdf')] } });
  await ouverture.findByRole('link', { name: /^ouverture.pdf/ });
  cliquer('Ajouter une extension');
  cliquer('Ajouter une extension');
  fireEvent.click((await groupe("Arrêté d'extension", 2)).getByRole('button', { name: 'Retirer cette extension' }));
  cliquer('Enregistrer');

  expect(await (await groupe("Arrêté d'extension", 1)).findByText('Référence requise')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({
    creation: { reference: 'N° 12/MINESEC', date: '2001-09-03', objet: null, piece: 111 },
    ouverture: { reference: 'N° 45', date: '2001-09-03', objet: null, piece: 112 },
    extensions: [
      { id: 132, type_extension: 121, reference: 'N° 88/MINESEC', date: '2015-01-10', objet: 'Ouverture du second cycle', piece: null, cycle: null, sous_systeme: null, natures: [] },
      { id: null, type_extension: null, reference: null, date: null, objet: null, piece: null, cycle: null, sous_systeme: null, natures: [] },
    ],
  });
});

test('actes : un arrêté envoyé sans sa référence est repris plus tard', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, actes: [] }] });
  ouvrir('/etablissements/7/modifier/actes');
  const creation = within(await screen.findByRole('group', { name: 'Arrêté de création' }));
  expect(creation.getByRole('link', { name: /^arrete-creation/ })).toBeInTheDocument();
  expect(creation.getByText(/^Le fichier est conservé/)).toBeInTheDocument();
  expect(within(screen.getByRole('group', { name: "Arrêté d'ouverture" })).queryByText(/^Le fichier est conservé/)).not.toBeInTheDocument();
});

test('actes : une extension datée d’avant la création est signalée, sans bloquer', async () => {
  serveur({ [`GET ${API}/7`]: [200, fiche] });
  ouvrir('/etablissements/7/modifier/actes');
  const avertissement = /précède celle de l'arrêté de création/;
  const extension = within(await screen.findByRole('group', { name: "Arrêté d'extension" }));
  const creation = within(screen.getByRole('group', { name: 'Arrêté de création' }));
  const dater = (groupe: typeof extension, value: string) => {
    fireEvent.change(groupe.getByLabelText("Date de l'arrêté"), { target: { value } });
  };
  expect(extension.queryByText(avertissement)).not.toBeInTheDocument();
  dater(extension, '1999-01-10');
  expect(extension.getByText(avertissement)).toBeInTheDocument();
  dater(creation, '1998-09-01');
  expect(extension.queryByText(avertissement)).not.toBeInTheDocument();
});

test('dossier validé : un agent n’ajoute que des extensions et ne touche plus aux deux arrêtés', async () => {
  const validee = { ...fiche, statut_dossier: 'VALIDE', droits: { ...fiche.droits, immatriculation: false } };
  const appels = serveur({ [`GET ${API}/7`]: [200, validee], [`PUT ${API}/7/actes`]: [200, validee] });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  for (const rubrique of ['Identité', 'Localisation', "Profil d'immatriculation", 'Fondateur']) {
    expect(screen.queryByRole('link', { name: `Modifier : ${rubrique}` })).not.toBeInTheDocument();
  }
  fireEvent.click(screen.getByRole('link', { name: 'Modifier : Actes' }));
  expect(await screen.findByText(/seul un validateur/)).toBeInTheDocument();
  expect(screen.queryByRole('group', { name: 'Arrêté de création' })).not.toBeInTheDocument();
  cliquer('Enregistrer');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  const vide = { reference: null, date: null, objet: null, piece: null };
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toMatchObject({ creation: vide, ouverture: vide, extensions: [{ id: 132 }] });

  cleanup();
  serveur({ [`GET ${API}/7`]: [200, validee] });
  ouvrir('/etablissements/7/modifier/pieces');
  expect(await screen.findByRole('link', { name: /^arrete-creation/ })).toBeInTheDocument();
  expect(screen.queryByLabelText(/^(Remplacer|Ajouter un fichier).*(création|creation|ouverture)/)).not.toBeInTheDocument();
});

test('fiche : l’extension mal datée y est signalée aussi', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, actes: fiche.actes.map((acte) => (acte.type_extension ? { ...acte, date: '1999-01-10' } : acte)) }] });
  ouvrir('/etablissements/7');
  expect(await screen.findByText(/précède celle de l'arrêté de création/)).toBeInTheDocument();
});

test('suppression : confirmée, puis retour à la liste ; absente sans le droit', async () => {
  const appels = serveur({ [`DELETE ${API}/7`]: [204] });
  const routeur = ouvrir('/etablissements/7');
  fireEvent.click(await screen.findByRole('button', { name: 'Supprimer la fiche' }));
  expect(screen.getByText(/« Lycée de Test » n'apparaîtra plus/)).toBeInTheDocument();
  cliquer('Annuler');
  cliquer('Supprimer la fiche');
  expect(appels.some(({ cle }) => cle.startsWith('DELETE'))).toBe(false);
  cliquer('Supprimer cette fiche');
  expect(await screen.findByText('Fiche supprimée.')).toBeInTheDocument();
  expect(routeur.state.location.pathname).toBe('/etablissements');

  cleanup();
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, droits: aucunDroit }] });
  ouvrir('/etablissements/7');
  await screen.findByRole('heading', { name: 'Lycée de Test' });
  expect(screen.queryByRole('button', { name: 'Supprimer la fiche' })).not.toBeInTheDocument();
});

test('modification : l’empreinte affichée est renvoyée, une saisie sans effet est dite', async () => {
  const appels = serveur({ [`PUT ${API}/7/contacts`]: [200, fiche] });
  ouvrir('/etablissements/7/modifier/contacts');
  await screen.findByLabelText('Téléphone');
  cliquer('Enregistrer');
  expect(await screen.findByText('Aucun changement à enregistrer.')).toBeInTheDocument();
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.entetes).toMatchObject({ 'X-Empreinte': 'e-contacts' });
});

test('profil : un matricule attribué est annoncé comme inchangé', async () => {
  const annonce = /Le matricule est définitif/;
  serveur();
  ouvrir('/etablissements/7/modifier/profil');
  await screen.findByLabelText('Sous-système');
  expect(screen.queryByText(annonce)).not.toBeInTheDocument();
  cleanup();
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, matricule: '2FA1GSFJP14526126' }] });
  ouvrir('/etablissements/7/modifier/profil');
  expect(await screen.findByText(annonce)).toBeInTheDocument();
});

test('classes : cochées par niveau, seules, par option ou par spécialité', async () => {
  const appels = serveur({ [`GET ${API}/7/classes`]: [200, classesProposees], [`PUT ${API}/7/classes`]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/classes');
  expect(await screen.findByText('Classes déclarées : 3')).toBeInTheDocument();
  fireEvent.click(screen.getByLabelText('6ème'));

  const deplier = (nom: string) => {
    const niveau = screen.getByText(nom).closest('details') as HTMLDetailsElement;
    niveau.open = true;
    fireEvent(niveau, new Event('toggle'));
    return within(niveau);
  };
  const quatrieme = deplier('4ème');
  expect(quatrieme.getByLabelText('Sans option')).toBeChecked();
  fireEvent.click(quatrieme.getByLabelText('Espagnol'));
  const technique = deplier('1ère année');
  fireEvent.change(technique.getByLabelText('Trouver dans la liste'), { target: { value: 'hotel' } });
  expect(technique.getAllByRole('checkbox')).toHaveLength(1);
  fireEvent.click(technique.getByLabelText('HOT — Hôtellerie'));
  expect(screen.getByText('Classes déclarées : 4')).toBeInTheDocument();
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({
    classes: [
      { niveau: 212, option: null, specialite: null },
      { niveau: 213, option: null, specialite: 231 },
      { niveau: 211, option: null, specialite: null },
      { niveau: 213, option: null, specialite: 239 },
    ],
  });
});

test('classes : ce qui empêche de les proposer est expliqué', async () => {
  serveur({ [`GET ${API}/7/classes`]: [200, { sous_systeme_requis: true, groupes: [], specialites: [] }] });
  ouvrir('/etablissements/7/modifier/classes');
  expect(await screen.findByText(/Le sous-système n'est pas renseigné/)).toBeInTheDocument();
});

test('équipements : questions conditionnelles, vide distinct de non, un atelier par spécialité', async () => {
  const appels = serveur({ [`GET ${API}/7/equipements`]: [200, equipementsProposes], [`PUT ${API}/7/equipements`]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/equipements');
  expect(await screen.findByLabelText('ENEO (SONEL)')).toBeChecked();
  saisir('Branchement électrique fonctionnel', 'false');
  expect(screen.queryByRole('group', { name: "Type d'alimentation électrique" })).not.toBeInTheDocument();
  saisir('Branchement électrique fonctionnel', 'true');
  fireEvent.click(screen.getByLabelText('Autres (à préciser)'));
  saisir("Nature des voies d'accès", '264');
  saisir("Précisez : Type d'alimentation électrique", 'Éolienne');
  saisir('Cantine fonctionnelle', '');
  saisir('Superficie disponible pour extension (m²)', '1 500');
  saisir('Salles de classe ordinaires', '0');
  cliquer('Ajouter : Atelier');
  fireEvent.change(screen.getAllByLabelText('Nombre : Atelier')[1] as HTMLElement, { target: { value: '3' } });
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  const vide = { bool: null, nombre: null, choix: [], precision: null };
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({
    commodites: [
      { ...vide, commodite: 251, bool: true },
      { ...vide, commodite: 252, choix: [261, 262], precision: 'Éolienne' },
      { ...vide, commodite: 253 },
      { ...vide, commodite: 254, nombre: 1500 },
      { ...vide, commodite: 255, choix: [264] },
    ],
    locaux: [
      { type_local: 271, specialite: null, nombre: 0 },
      { type_local: 272, specialite: 239, nombre: 1 },
      { type_local: 272, specialite: null, nombre: 3 },
    ],
  });
});

test('fiche : toutes les sources, avec la précision à la place de « Autres »', async () => {
  const [electricite, source] = fiche.equipements.commodites;
  if (!electricite || !source) {
    throw new Error('Jeu incomplet.');
  }
  const choisis = [...source.choix, { id: 262, code: 'AUTRE', libelle: 'Autres (à préciser)', precision: 'Éolienne' }];
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, equipements: { commodites: [electricite, { ...source, choix: choisis }], locaux: [] } }] });
  ouvrir('/etablissements/7');
  expect(await screen.findByText('ENEO (SONEL), Éolienne')).toBeInTheDocument();
});

/** Le même contenu dans l'autre langue : chaque libellé du serveur est suivi de « (en) ». */
const enAnglais = <T,>(corps: T): T =>
  JSON.parse(JSON.stringify(corps), (cle, valeur: unknown) => (cle === 'libelle' && typeof valeur === 'string' ? `${valeur} (en)` : valeur)) as T;

function serveurBilingue(langueDuCompte: 'fr' | 'en', autres: Record<string, unknown> = {}) {
  let langue = langueDuCompte;
  const dansLaLangue = (corps: unknown) => (): [number, unknown] => [200, document.cookie.includes('langue=en') ? enAnglais(corps) : corps];
  const compte = () => ({ ...session, utilisateur: { ...session.utilisateur, langue } });
  return serveur({
    'GET /api/session': () => [200, compte()],
    'PUT /api/session/langue': () => {
      langue = document.cookie.includes('langue=en') ? 'en' : 'fr';
      return [200, compte()];
    },
    [`GET ${API}/options`]: dansLaLangue(options),
    [`GET ${API}/7`]: dansLaLangue(fiche),
    [`GET ${API}/7/equipements`]: dansLaLangue(equipementsProposes),
    ...Object.fromEntries(Object.entries(autres).map(([cle, corps]) => [cle, dansLaLangue(corps)])),
  });
}

test('changer de langue traduit tout le formulaire ouvert et garde la saisie', async () => {
  serveurBilingue('en');
  ouvrir('/etablissements/7/modifier/equipements');
  expect(await screen.findByLabelText('Salles de classe ordinaires (en)')).toHaveValue('12');
  saisir('Salles de classe ordinaires (en)', '15');
  fireEvent.click(screen.getByLabelText('Autres (à préciser) (en)'));

  cliquer('Français');
  expect(await screen.findByLabelText('Salles de classe ordinaires')).toHaveValue('15');
  expect(screen.getByLabelText('Autres (à préciser)')).toBeChecked();
  expect(screen.getByLabelText('Nombre : Atelier')).toBeInTheDocument();
  await vi.waitFor(() => {
    expect(document.body.textContent).not.toContain('(en)');
  });
});

test('la langue du compte vaut aussi pour les listes déjà reçues, et sans enregistrement du choix', async () => {
  // Navigateur en anglais, compte en français : les premières réponses arrivent en anglais.
  document.cookie = 'langue=en; Path=/';
  await i18next.changeLanguage('en');
  serveurBilingue('fr', { [`GET ${API}/7/equipements`]: equipementsProposes });
  ouvrir('/etablissements/7/modifier/equipements');
  expect(await screen.findByLabelText('Salles de classe ordinaires')).toBeInTheDocument();
  cleanup();

  serveurBilingue('fr');
  simulerEchecLangue();
  ouvrir('/etablissements/7/modifier/equipements');
  await screen.findByLabelText('Salles de classe ordinaires');
  cliquer('English');
  expect(await screen.findByLabelText('Salles de classe ordinaires (en)')).toBeInTheDocument();
});

/** Le serveur affiche, mais n'enregistre pas la préférence. */
function simulerEchecLangue() {
  const normal = globalThis.fetch;
  vi.stubGlobal('fetch', (chemin: string, demande?: RequestInit) =>
    chemin === '/api/session/langue' ? Promise.resolve(new Response('{}', { status: 503 })) : normal(chemin, demande),
  );
}

test('nouvel établissement : la fiche déjà créée suit la langue', async () => {
  // Un seul type possible : le formulaire est plus court.
  serveurBilingue('en', { [`GET ${API}/options`]: { ...options, types_enseignement: options.types_enseignement.slice(0, 1) } });
  const normal = globalThis.fetch;
  vi.stubGlobal('fetch', (chemin: string, demande?: RequestInit) =>
    chemin === API && demande?.method === 'POST' ? Promise.resolve(new Response(JSON.stringify(enAnglais(fiche)), { status: 201 })) : normal(chemin, demande),
  );
  ouvrir('/etablissements/nouveau');
  await screen.findByRole('option', { name: 'Ouvert et fonctionnel (en)' });
  saisir('Name of the school', 'Lycée A');
  saisir('Ownership', '22');
  saisir('Status', '31');
  saisir('Since', '2024-02-28');
  cliquer('Save and continue');
  await screen.findByRole('heading', { name: 'Orders' });
  expect(screen.getAllByText(/\(en\)/).length).toBeGreaterThan(0);
  cliquer('Français');
  await vi.waitFor(() => {
    expect(document.body.textContent).not.toContain('(en)');
  });
});

test('actes : un type de pièce désactivé est expliqué', async () => {
  serveur({ [`GET ${API}/options`]: [200, { ...options, types_piece: options.types_piece.filter(({ code }) => code !== 'ARRETE_OUVERTURE') }] });
  ouvrir('/etablissements/7/modifier/actes');
  const ouverture = within(await screen.findByRole('group', { name: "Arrêté d'ouverture" }));
  expect(ouverture.getByText(/ce type de pièce est désactivé/)).toBeInTheDocument();
});

test('établissement public : ni fondateur, ni diplôme, ni demande', async () => {
  const types_piece = [
    ...options.types_piece,
    { id: 108, code: 'DEMANDE_IMMATRICULATION', libelle: "Demande d'immatriculation" },
    { id: 109, code: 'DIPLOME_FONDATEUR', libelle: 'Diplôme le plus élevé du fondateur' },
  ];
  const publique = { ...fiche, fondateur_attendu: false, fondateur: null };
  for (const [lue, presente] of [[fiche, true], [publique, false]] as const) {
    serveur({ [`GET ${API}/7`]: [200, lue], [`GET ${API}/options`]: [200, { ...options, types_piece, types_enseignement: options.types_enseignement.slice(0, 1) }], [`POST ${API}`]: [201, lue] });
    ouvrir('/etablissements/7');
    await screen.findByRole('heading', { name: 'Actes' });
    expect(screen.queryAllByRole('heading', { name: 'Fondateur' })).toHaveLength(presente ? 1 : 0);
    cleanup();

    ouvrir('/etablissements/7/modifier/pieces');
    await screen.findByRole('heading', { name: "Copie de l'arrêté de création" });
    for (const name of ["Demande d'immatriculation", 'Diplôme le plus élevé du fondateur']) {
      expect(screen.queryAllByRole('heading', { name })).toHaveLength(presente ? 1 : 0);
    }
    cleanup();

    ouvrir('/etablissements/nouveau');
    await screen.findByLabelText("Nom de l'établissement");
    saisir("Nom de l'établissement", 'Lycée A');
    saisir('Ordre', '22');
    saisir('Statut', '31');
    saisir('Depuis le', '2024-02-28');
    cliquer('Enregistrer et continuer');
    await screen.findByRole('heading', { name: 'Actes' });
    expect(screen.queryAllByText('Fondateur')).toHaveLength(presente ? 1 : 0);
    cleanup();
  }
});

test('devise : visible sur la fiche, remplie par l’établissement', async () => {
  const appels = serveur({
    [`GET ${API}/7`]: [200, { ...fiche, droits: { ...aucunDroit, contacts: true, devise: true } }],
    [`PUT ${API}/7/devise`]: [200, enregistree],
  });
  ouvrir('/etablissements/7');
  expect(await screen.findByText('Discipline, Travail, Succès')).toBeInTheDocument();
  fireEvent.click(screen.getByRole('link', { name: 'Modifier : Devise' }));
  expect(await screen.findByLabelText('Devise')).toHaveValue('Discipline, Travail, Succès');
  saisir('Devise', ' Savoir et servir ');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.find(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ devise: 'Savoir et servir' });
  expect(appels.some(({ cle }) => cle.endsWith('/options'))).toBe(false);
});

test('fondateur : le type de personne commande les champs', async () => {
  const appels = serveur({ [`PUT ${API}/7/fondateur`]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/fondateur');
  expect(await screen.findByLabelText('Raison sociale')).toHaveValue('Groupe scolaire de Test');
  expect(screen.queryByLabelText('Profession')).not.toBeInTheDocument();
  saisir('Le fondateur est', 'PHYSIQUE');
  expect(screen.queryByLabelText('Raison sociale')).not.toBeInTheDocument();
  saisir('Nom et prénom', 'Ngo Marthe');
  saisir('Sexe', 'F');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({
    type_personne: 'PHYSIQUE', nom: 'Ngo Marthe', sexe: 'F', profession: null, raison_sociale: null,
    representant_legal: null, telephone: '+237 600 00 00 01', email: 'groupe@minesec.test', adresse: null,
  });
});

test('chefs : un nouveau s’ajoute aux précédents, qu’un compte d’établissement ne corrige pas', async () => {
  const envoi = `PUT ${API}/7/chefs`;
  let appels = serveur({ [envoi]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/chefs');
  expect(await screen.findAllByLabelText('Nom et prénom')).toHaveLength(2);
  cliquer("Ajouter un chef d'établissement");
  const nouveau = within(screen.getByRole('group', { name: "Nouveau chef d'établissement" }));
  fireEvent.change(nouveau.getByLabelText('Nom et prénom'), { target: { value: 'Jean Test' } });
  fireEvent.change(nouveau.getByLabelText('Date de prise de fonction'), { target: { value: '2027-01-04' } });
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.findLast(({ cle }) => cle === envoi)?.donnees).toEqual({
    chefs: [
      { id: null, nom: 'Jean Test', date_prise_fonction: '2027-01-04', telephone: null, email: null },
      { id: 151, nom: 'Marthe Test', date_prise_fonction: '2023-09-04', telephone: '+237 600 00 00 02', email: null },
      { id: 152, nom: 'Paul Test', date_prise_fonction: '2018-09-03', telephone: null, email: null },
    ],
  });

  cleanup();
  appels = serveur({ [`GET ${API}/7`]: [200, { ...fiche, droits: { ...aucunDroit, contacts: true, chefs: true } }] });
  ouvrir('/etablissements/7/modifier/chefs');
  expect(await screen.findAllByLabelText('Nom et prénom')).toHaveLength(1);
  expect(screen.queryByDisplayValue('Marthe Test')).not.toBeInTheDocument();
  expect(appels.some(({ cle }) => cle.endsWith('/options'))).toBe(false);
});

test('statut : le formulaire part du statut actuel, la fiche montre l’historique', async () => {
  const appels = serveur({ [`PUT ${API}/7/statut`]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/statut');
  expect(await screen.findByLabelText('Précisez la raison')).toHaveValue('Inondation');
  // Interdit à la création seulement.
  expect(choix('Statut')).toContain('Clandestin');
  expect(screen.getByLabelText('Depuis le')).toHaveAttribute('min', '2024-02-28');
  saisir('Statut', '31');
  expect(screen.queryByLabelText('Raison')).not.toBeInTheDocument();
  saisir('Depuis le', '2024-06-01');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ statut: 31, depuis: '2024-06-01', raison: null, raison_autre: null });
  expect(screen.getByText('Depuis le 28/02/2024')).toBeInTheDocument();
  expect(screen.getByText('Depuis le 03/09/2001')).toBeInTheDocument();
});

test('position : la carte, l’appareil ou les coordonnées, avec une virgule', async () => {
  const appels = serveur({ [`PUT ${API}/7/position`]: [200, enregistree] });
  ouvrir('/etablissements/7/modifier/position');
  // La proposition d'un établissement se traite sur la fiche : la saisie part de la position validée.
  expect(await screen.findByLabelText('Latitude')).toHaveValue('3,8667');
  fireEvent.click(await screen.findByText('carte simulée'));
  expect(screen.getByLabelText('Latitude')).toHaveValue('3,123457');

  cliquer('Utiliser ma position');
  expect(screen.getByText(/Votre position n'est pas disponible/)).toBeInTheDocument();
  const getCurrentPosition = vi.fn((reussite: PositionCallback) => {
    reussite({ coords: { latitude: 4, longitude: 9.75 } } as GeolocationPosition);
  });
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition } });
  cliquer('Utiliser ma position');
  Reflect.deleteProperty(navigator, 'geolocation');
  expect(screen.getByLabelText('Longitude')).toHaveValue('9,75');

  saisir('Latitude', 'abc');
  expect(screen.getByLabelText('Latitude')).toBeInvalid();
  expect(screen.getByText('carte simulée')).not.toHaveAttribute('data-point');
  saisir('Latitude', ' 4,05 ');
  expect(screen.getByText('carte simulée')).toHaveAttribute('data-point', '4.05;9.75');
  cliquer('Enregistrer');
  await screen.findByText('Modifications enregistrées.');
  expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ latitude: 4.05, longitude: 9.75, valider: true });
});

test('position : un établissement propose sans pouvoir valider', async () => {
  const appels = serveur({
    [`GET ${API}/7`]: [200, { ...fiche, droits: { ...aucunDroit, position: true } }],
    [`PUT ${API}/7/position`]: [200, enregistree],
  });
  ouvrir('/etablissements/7/modifier/position');
  expect(await screen.findByLabelText('Latitude')).toHaveValue('3,871234');
  expect(screen.queryByLabelText('Valider cette position maintenant')).not.toBeInTheDocument();
  cliquer('Enregistrer');
  await screen.findByText('Position GPS');
  await vi.waitFor(() => {
    expect(appels.findLast(({ cle }) => cle.startsWith('PUT'))?.donnees).toEqual({ latitude: 3.871234, longitude: 11.52, valider: false });
  });
  expect(screen.queryByRole('button', { name: 'Valider la position' })).not.toBeInTheDocument();
});

test('position : rejet avec motif, puis validation, depuis la fiche', async () => {
  const [proposee, ...autres] = fiche.positions ?? [];
  const rejetee = { ...fiche, positions: [{ ...proposee, statut: 'REJETEE', motif_rejet: 'Au milieu du fleuve' }, ...autres] };
  const appels = serveur({
    [`POST ${API}/7/positions/173/rejet`]: [200, rejetee],
    [`POST ${API}/7/positions/173/validation`]: [409, { cle: 'erreur.conflit', message: 'Conflit.' }],
  });
  ouvrir('/etablissements/7');
  const affichee = await screen.findByText('carte simulée');
  expect(affichee).toHaveAttribute('data-point', '3.8667;11.5167');
  expect(affichee).toHaveAttribute('data-attente', '3.871234;11.52');
  expect(screen.getAllByText('Latitude 3,8667, longitude 11,5167')).toHaveLength(2);
  cliquer('Valider la position');
  expect(await screen.findByText('Conflit.')).toBeInTheDocument();

  cliquer('Rejeter la position');
  const tiroir = within(screen.getByRole('dialog'));
  fireEvent.change(tiroir.getByLabelText('Motif du rejet'), { target: { value: 'Au milieu du fleuve' } });
  fireEvent.click(tiroir.getByRole('button', { name: 'Rejeter la position' }));
  expect(await screen.findByText('Motif : Au milieu du fleuve')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.endsWith('/rejet'))?.donnees).toEqual({ motif: 'Au milieu du fleuve' });
  expect(screen.queryByRole('button', { name: 'Valider la position' })).not.toBeInTheDocument();
});

test('carte de la fiche : la position validée pour tous, rien de ce qui attend sans y prendre part', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, positions: null, droits: aucunDroit }] });
  ouvrir('/etablissements/7');
  const affichee = await screen.findByText('carte simulée');
  expect(affichee).toHaveAttribute('data-point', '3.8667;11.5167');
  expect(affichee).not.toHaveAttribute('data-attente');
  expect(screen.queryByText('Position en attente de validation')).not.toBeInTheDocument();
});

test('carte de la fiche : absente sans position, et une première proposition se voit seule', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, position: null, positions: [] }] });
  ouvrir('/etablissements/7');
  await screen.findByText('Position GPS');
  expect(screen.queryByText('carte simulée')).not.toBeInTheDocument();
  cleanup();

  serveur({ [`GET ${API}/7`]: [200, { ...fiche, position: null, positions: fiche.positions?.slice(0, 1) }] });
  ouvrir('/etablissements/7');
  const affichee = await screen.findByText('carte simulée');
  expect(affichee).not.toHaveAttribute('data-point');
  expect(affichee).toHaveAttribute('data-attente', '3.871234;11.52');
});

test('dossier incomplet : ce qui manque mène à la rubrique, et la soumission attend', async () => {
  const appels = serveur({ [`POST ${API}/7/dossier/attente`]: [200, { ...fiche, statut_dossier: 'INCOMPLET', dossier: { ...fiche.dossier, statut: 'INCOMPLET', commentaire: 'Diplôme attendu', actions: ['reprendre', 'soumettre'] } }] });
  ouvrir('/etablissements/7');
  expect(await screen.findByText('Rubriques complètes : 3 sur 6')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Choisissez les cycles.' })).toHaveAttribute('href', '/etablissements/7/modifier/profil');
  expect(screen.getByRole('button', { name: 'Soumettre à validation' })).toBeDisabled();

  cliquer("Mettre en attente d'un complément");
  saisir('Ce qui est attendu', 'Diplôme attendu');
  cliquer('Mettre en attente');
  expect(await screen.findByRole('button', { name: 'Reprendre la saisie' })).toBeInTheDocument();
  expect(screen.getByText('Diplôme attendu')).toBeInTheDocument();
  expect(appels.findLast(({ cle }) => cle.startsWith('POST'))).toMatchObject({ donnees: { commentaire: 'Diplôme attendu' } });
});

test('dossier complet : soumis, il se verrouille', async () => {
  const complet = { ...fiche, dossier: { ...fiche.dossier, manques: [], conseils: [] } };
  const soumis = {
    ...fiche, statut_dossier: 'A_VALIDER', droits: aucunDroit,
    dossier: { ...complet.dossier, statut: 'A_VALIDER', avertissements: ["L'arrondissement Yaoundé 1 n'a pas de code."], soumis_le: '2026-12-27T10:00:00+00:00', soumis_par: 'Marthe Test', actions: [] },
  };
  serveur({ [`GET ${API}/7`]: [200, complet], [`POST ${API}/7/dossier/soumission`]: [200, soumis] });
  ouvrir('/etablissements/7');
  await screen.findByText('Rien ne manque : le dossier peut être soumis.');
  cliquer('Soumettre à validation');
  expect(await screen.findByText(/Le dossier attend un validateur/)).toBeInTheDocument();
  expect(screen.getByText(/par Marthe Test/)).toBeInTheDocument();
  expect(screen.getByText("L'arrondissement Yaoundé 1 n'a pas de code.")).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Soumettre à validation' })).not.toBeInTheDocument();
});

test('photos : plusieurs à la fois dans la galerie, légende et suppression confirmée', async () => {
  const appels = serveur({
    [`GET ${API}/7/medias`]: [200, categoriesMedias],
    [`POST ${API}/7/medias`]: [201, fiche],
    [`PUT ${API}/7/medias/293`]: [200, fiche],
    [`DELETE ${API}/7/medias/294`]: [200, { ...fiche, medias: fiche.medias.slice(0, 3) }],
  });
  ouvrir('/etablissements/7/modifier/medias');
  // La photo rejetée ne prend pas de place.
  expect(await screen.findByText('Photos : 2 sur 30')).toBeInTheDocument();
  const galerie = screen.getByLabelText(/^Ajouter : Galerie/);
  expect(galerie).toHaveAttribute('multiple');
  expect(screen.getByLabelText('Changer : Logo')).not.toHaveAttribute('multiple');
  const photo = (nom: string) => new File(['x'], nom, { type: 'image/jpeg' });
  fireEvent.change(galerie, { target: { files: [photo('a.jpg'), photo('b.jpg')] } });
  await vi.waitFor(() => {
    expect(appels.filter(({ cle }) => cle.startsWith('POST '))).toHaveLength(2);
  });

  fireEvent.change(screen.getByDisplayValue('Atelier de couture'), { target: { value: 'Atelier' } });
  cliquer('Enregistrer la légende');
  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle.startsWith('PUT '))?.donnees).toEqual({ legende: 'Atelier' });
  });

  cliquer('Supprimer : Cour');
  expect(appels.some(({ cle }) => cle.startsWith('DELETE '))).toBe(false);
  cliquer('Supprimer la photo');
  await vi.waitFor(() => {
    expect(screen.queryByText('Photo floue.', { exact: false })).not.toBeInTheDocument();
  });
});

test('photos : un établissement ne change plus une légende validée, et une galerie pleine se ferme', async () => {
  const sienne = { ...fiche, droits: { ...aucunDroit, medias: true } };
  serveur({ [`GET ${API}/7`]: [200, sienne], [`GET ${API}/7/medias`]: [200, { ...categoriesMedias, maximum: 2 }] });
  ouvrir('/etablissements/7/modifier/medias');
  expect(await screen.findByText('Photos : 2 sur 2')).toBeInTheDocument();
  expect(screen.queryByLabelText(/^Ajouter : Galerie/)).not.toBeInTheDocument();
  expect(screen.getAllByLabelText('Légende')).toHaveLength(1);
  expect(screen.getByText(/Un agent examine chaque photo/)).toBeInTheDocument();
});

test('photos : le validateur accepte ou rejette avec un motif', async () => {
  const appels = serveur({
    [`POST ${API}/7/medias/293/rejet`]: [200, fiche],
    [`POST ${API}/7/medias/293/validation`]: [200, { ...fiche, medias: fiche.medias.slice(0, 2) }],
  });
  ouvrir('/etablissements/7');
  const attente = (await screen.findByText('Atelier de couture')).closest('li') ?? document.body;
  expect(within(attente).getByRole('img')).toHaveAttribute('src', `${API}/7/medias/293/miniature`);
  fireEvent.click(within(attente).getByRole('button', { name: 'Rejeter' }));
  const tiroir = screen.getByRole('dialog');
  fireEvent.change(within(tiroir).getByRole('textbox'), { target: { value: 'Trop sombre' } });
  fireEvent.click(within(tiroir).getByRole('button', { name: 'Rejeter' }));
  await vi.waitFor(() => {
    expect(appels.find(({ cle }) => cle.endsWith('/rejet'))?.donnees).toEqual({ motif: 'Trop sombre' });
  });
  await vi.waitFor(() => {
    expect(within(attente).getByRole('button', { name: 'Valider' })).toBeEnabled();
  });
  fireEvent.click(within(attente).getByRole('button', { name: 'Valider' }));
  await vi.waitFor(() => {
    expect(screen.queryByText('Atelier de couture')).not.toBeInTheDocument();
  });
});

test('complétude : ce qui manque mène à la rubrique, sauf ce qu’on ne peut pas modifier', async () => {
  serveur({ [`GET ${API}/7`]: [200, { ...fiche, completude, droits: { ...aucunDroit, medias: true, devise: true } }] });
  ouvrir('/etablissements/7');
  expect(await screen.findByRole('progressbar', { name: 'Profil complet à 55 %' })).toHaveAttribute('value', '55');
  expect(screen.getByRole('link', { name: 'Devise' })).toHaveAttribute('href', '/etablissements/7/modifier/devise');
  expect(screen.getByRole('link', { name: 'Photo de couverture' })).toHaveAttribute('href', '/etablissements/7/modifier/medias');
  expect(screen.getByRole('link', { name: 'Au moins 10 photos dans la galerie' })).toBeInTheDocument();
  expect(screen.getByText('Diplôme du fondateur')).toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Diplôme du fondateur' })).not.toBeInTheDocument();
  cleanup();

  serveur();
  ouvrir('/etablissements/7');
  await screen.findByText('Position GPS');
  expect(screen.queryByText(/^Profil complet/)).not.toBeInTheDocument();
});

test('photos : galerie pleine en cours d’envoi, ce qui n’est pas parti est nommé', async () => {
  // La première photo prend la dernière place.
  let place = true;
  const appels = serveur({
    [`GET ${API}/7/medias`]: [200, { ...categoriesMedias, maximum: 3 }],
    [`POST ${API}/7/medias`]: () => {
      if (!place) {
        return [409, { cle: 'media.galerie_pleine', message: 'La galerie est limitée.' }];
      }
      place = false;
      return [201, { ...fiche, medias: [...fiche.medias, { ...fiche.medias[1], id: 295 }] }];
    },
  });
  ouvrir('/etablissements/7/modifier/medias');
  const photos = ['a.jpg', 'b.jpg', 'c.jpg'].map((nom) => new File(['x'], nom, { type: 'image/jpeg' }));
  fireEvent.change(await screen.findByLabelText(/^Ajouter : Galerie/), { target: { files: photos } });
  expect(await screen.findByText('Non envoyé : b.jpg, c.jpg')).toBeInTheDocument();
  expect(screen.getByText('La galerie est limitée.')).toBeInTheDocument();
  expect(screen.queryByLabelText(/^Ajouter : Galerie/)).not.toBeInTheDocument();
  expect(appels.filter(({ cle }) => cle.startsWith('POST '))).toHaveLength(2);
});
