import type { Acte, Fiche } from '../etablissements/api';
import { fiche, session as agent } from '../etablissements/jeu';
import type { ExtensionTechnique, ListeExtensions } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const session = {
  ...agent,
  utilisateur: { ...agent.utilisateur, permissions: ['etablissement.voir', 'extension_technique.initier', 'acte.appliquer'] },
};

const industriel = { id: 901, code: 'INDUSTRIEL', libelle: 'Industriel' };
const agricole = { id: 902, code: 'AGRICOLE', libelle: 'Agricole' };

const directions = { origine: "Direction de l'enseignement secondaire général", destination: "Direction de l'enseignement secondaire technique et professionnel" };

export const extension: ExtensionTechnique = {
  id: 501, directions,
  etablissement: {
    nom: 'Lycée général de Test', matricule: '2FA1GSFJP14526126', type: 'Général', ordre: 'Public', secteur: 'Public',
    sous_systeme: 'Francophone', arrondissement: 'Yaoundé 1', statut: 'Ouvert et fonctionnel',
  },
  reference: 'N° 77/MINESEC', date: '2026-12-01', objet: null, natures: [industriel], piece: { nom: 'arrete-extension.pdf', taille: 204800 }, obstacles: [],
};

export const extensions: ListeExtensions = { directions, natures: [industriel, agricole], extensions: [extension] };

const saisi = fiche.actes[1] as Acte;
/** Vu par la DESG, avant l'application. */
export const passage: Acte = {
  ...saisi, id: 501, type_extension: { id: 125, code: 'AJOUT_ENSEIGNEMENT_TECHNIQUE', libelle: "Ajout de l'enseignement technique" }, reference: 'N° 77/MINESEC', date: '2026-12-01', objet: null,
  passage: true, direction_saisie: { id: 2, code: 'DESTP', libelle: 'DESTP' }, cible: { ...saisi.cible, natures: [industriel] },
};
const [creation] = fiche.pieces ?? [];
export const ficheAvecPassage: Fiche = {
  ...fiche, actes: [fiche.actes[0] as Acte, { ...passage, piece: 112 }],
  pieces: !creation ? null : [creation, { ...creation, id: 112, type: { id: 103, code: 'ARRETE_EXTENSION', libelle: "Copie de l'arrêté d'extension" }, nom: 'arrete-extension.pdf' }],
};
