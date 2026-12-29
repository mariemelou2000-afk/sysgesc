import type { DetailImport, LigneImport, PageLignes, ResumeImport } from './api';

/** Données fictives des tests de l'interface et des captures. */
export const session = {
  utilisateur: { email: 'directeur@minesec.test', role: 'DIRECTEUR', langue: 'fr', permissions: ['etablissement.voir', 'import.lancer'] },
  jeton_csrf: 'jeton',
};

export const depose: DetailImport = {
  id: 4, nom: 'Etablissements-DESG.xlsx', statut: 'DEPOSE', simulation: true, compteurs: {}, nombre_lignes: 0, position: 0,
  auteur: 'directeur@minesec.test', cree_le: '2026-12-28T09:00:00Z', termine_le: null, efface: false,
  avertissements: ['Ce fichier ne vient pas du modèle de la plateforme : vérifiez bien la correspondance des colonnes.'],
  colonnes: [
    { position: 0, entete: 'N° immatriculation', champ: null, exemple: '7IH2GSFD104526126' },
    { position: 1, entete: 'Nom', champ: 'nom', exemple: 'Lycée de Bonabéri' },
    { position: 2, entete: 'Ordre', champ: 'ordre', exemple: 'Public' },
    { position: 3, entete: "Type d'enseignement", champ: 'type_enseignement', exemple: 'Enseignement général' },
    { position: 4, entete: 'Observations', champ: null, exemple: '' },
  ],
  champs: [
    { code: 'matricule', libelle: 'Matricule', indispensable: true },
    { code: 'nom', libelle: "Nom de l'établissement", indispensable: true },
    { code: 'ordre', libelle: 'Ordre', indispensable: true },
    { code: 'type_enseignement', libelle: "Type d'enseignement", indispensable: true },
    { code: 'ville', libelle: 'Ville', indispensable: false },
  ],
  manquantes: ['Matricule'],
  actions: ['correspondre'],
};

export const resumeDepose: ResumeImport = depose;

export const pret: DetailImport = {
  ...depose, avertissements: [], manquantes: [], actions: ['correspondre', 'simuler'],
  colonnes: depose.colonnes.map((c) => (c.position === 0 ? { ...c, champ: 'matricule' } : c)),
};

export const enCours: DetailImport = { ...pret, statut: 'EN_COURS', actions: [], nombre_lignes: 1250, position: 400, compteurs: { CREEE: 390, ERREUR: 10 } };

export const simule: DetailImport = {
  ...pret, statut: 'TERMINE', actions: ['correspondre', 'simuler', 'executer'], nombre_lignes: 1250, position: 1250, termine_le: '2026-12-28T09:02:00Z',
  compteurs: { CREEE: 1180, MISE_A_JOUR: 40, IGNOREE: 12, ERREUR: 18, AVERTISSEMENT: 210, A_COMPLETER: 64, NON_CONFORME: 9, SANS_CONTACT: 31, SANS_CHEF: 120, SANS_OUVERTURE: 7 },
  avertissements: ['Débuts de matricule absents de la codification, avec leur nombre : 1CB (6). Si un code de la plateforme est faux, un super-administrateur doit le corriger avant l’import.'],
};

const ligne: LigneImport = {
  rang: 1, numero_ligne: 3, matricule: '7IH2GSFD104526126', nom: 'Institut Bilingue de Bonabéri', resultat: 'CREEE', erreurs: [], avertissements: [], changements: [],
  matricule_decode: [
    { bloc: 'Localisation', valeur: '7IH', reconnu: true }, { bloc: 'Ordre', valeur: '2', reconnu: true }, { bloc: "Type d'enseignement", valeur: 'GS', reconnu: true },
    { bloc: 'Sous-système', valeur: 'F', reconnu: true }, { bloc: 'Mode de fonctionnement', valeur: 'D', reconnu: true }, { bloc: 'Cycles', valeur: '10', reconnu: true },
    { bloc: "Numéro d'ordre", valeur: '4526', reconnu: true }, { bloc: "Année d'ouverture", valeur: '2026', reconnu: true },
  ],
  homonyme: false, creer_quand_meme: false, etablissement: null,
};

export const lignes: PageLignes = {
  total: 3, page: 1, pages: 1,
  lignes: [
    ligne,
    { ...ligne, rang: 2, numero_ligne: 4, matricule: '7IH1GSFD100210099', nom: 'Lycée de Bonabéri', resultat: 'IGNOREE', homonyme: true, avertissements: [{ champ: "Nom de l'établissement", message: '« Lycée de Bonabéri » existe déjà dans cet arrondissement, avec le matricule 7IH1GSFD100200098.' }] },
    { ...ligne, rang: 3, numero_ligne: 5, matricule: null, nom: 'Collège Saint-Michel', resultat: 'ERREUR', matricule_decode: null, erreurs: [{ champ: 'Matricule', message: 'Cette information est obligatoire.' }, { champ: 'Ordre', message: '« Confessionnel » n’est pas reconnu. Valeurs acceptées : Public ; Privé laïc.' }] },
  ],
};
