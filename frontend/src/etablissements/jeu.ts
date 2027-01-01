import type { ChoixColonnes, Colonne, Resultat } from '../recherche/api';
import type { Catalogue, ValeurListe } from '../recherche/filtres';
import type { CategoriesMedias, ClassesProposees, EquipementsProposes, Fiche, Geographie, OptionsSaisie, Question, ReglagesCarte } from './api';

/** Données fictives des tests de l'interface et des captures. */
const desg = { id: 1, code: 'DESG', libelle: 'Enseignement général' };
const destp = { id: 2, code: 'DESTP', libelle: 'Enseignement technique' };
const den = { id: 3, code: 'DEN', libelle: 'Enseignement normal' };
const type = (id: number, code: string, libelle: string, direction = desg) => ({
  id, code, libelle, direction, necessite_natures: direction === destp, necessite_branche: direction === den,
});

export const options: OptionsSaisie = {
  limites: null,
  types_enseignement: [
    type(11, 'GENERAL', 'Général'),
    type(12, 'TECHNIQUE', 'Technique', destp),
    type(13, 'POLYVALENT', 'Polyvalent', destp),
    type(14, 'NORMAL', 'Normal', den),
  ],
  ordres: [
    { id: 21, code: 'PUBLIC', libelle: 'Public', secteur: 'PUBLIC' },
    { id: 22, code: 'PRIVE_LAIC', libelle: 'Privé laïc', secteur: 'PRIVE' },
  ],
  branches: [
    { id: 61, code: 'NORMAL_GENERAL', libelle: 'Normal général', type_enseignement: 14 },
    { id: 62, code: 'NORMAL_TECHNIQUE', libelle: 'Normal technique', type_enseignement: 14 },
  ],
  natures: [
    { id: 71, code: 'COMMERCIAL', libelle: 'Commercial' },
    { id: 72, code: 'INDUSTRIEL', libelle: 'Industriel' },
  ],
  statuts: [
    { id: 31, code: 'OUVERT_FONCTIONNEL', libelle: 'Ouvert et fonctionnel', defaut_creation: true, selectionnable_creation: true, raison_requise: false },
    { id: 32, code: 'NON_FONCTIONNEL', libelle: 'Non fonctionnel', defaut_creation: false, selectionnable_creation: true, raison_requise: true },
    { id: 33, code: 'CLANDESTIN', libelle: 'Clandestin', defaut_creation: false, selectionnable_creation: false, raison_requise: false },
  ],
  raisons: [{ id: 41, code: 'AUTRE', libelle: 'Autres' }],
  sous_systemes: [{ id: 51, code: 'FRANCOPHONE', libelle: 'Francophone' }],
  cycles: [{ id: 52, code: 'PREMIER_CYCLE', libelle: 'Premier cycle' }],
  modes_fonctionnement: [{ id: 53, code: 'JOUR', libelle: 'Cours du jour' }],
  zones: [{ id: 55, code: 'URBAINE', libelle: 'Urbaine' }],
  regimes: [{ id: 54, code: 'EXTERNAT', libelle: 'Externat' }],
  types_extension: [
    { id: 121, code: 'NOUVEAU_CYCLE', libelle: "Adoption d'un nouveau cycle", effet: 'CYCLES' },
    { id: 122, code: 'AJOUT_NATURE_TECHNIQUE', libelle: "Ajout d'une nature technique", effet: 'NATURES' },
    { id: 123, code: 'AUTRE', libelle: 'Autre extension', effet: 'AUCUN' },
  ],
  types_piece: [
    { id: 101, code: 'ARRETE_CREATION', libelle: "Copie de l'arrêté de création" },
    { id: 102, code: 'ARRETE_OUVERTURE', libelle: "Copie de l'arrêté d'ouverture" },
    { id: 103, code: 'ARRETE_EXTENSION', libelle: "Copie de l'arrêté d'extension" },
  ],
};

export const geographie: Geographie = {
  regions: [{ id: 81, code: 'CENTRE', libelle: 'Centre' }, { id: 91, code: 'LITTORAL', libelle: 'Littoral' }],
  departements: [
    { id: 82, code: 'MFOUNDI', libelle: 'Mfoundi', region: 81 },
    { id: 92, code: 'WOURI', libelle: 'Wouri', region: 91 },
  ],
  arrondissements: [
    { id: 93, code: 'DOUALA_1', libelle: 'Douala 1', departement: 92 },
    { id: 83, code: 'YAOUNDE_1', libelle: 'Yaoundé 1', departement: 82 },
    { id: 84, code: 'YAOUNDE_2', libelle: 'Yaoundé 2', departement: 82 },
  ],
};

const general = { id: 201, code: 'GENERAL', libelle: 'Enseignement général' };
const technique = { id: 202, code: 'TECHNIQUE', libelle: 'Enseignement technique' };
const francophone = { id: 51, code: 'FRANCOPHONE', libelle: 'Francophone' };
const niveau = (id: number, libelle: string) => ({ id, code: `N${String(id)}`, libelle });
const espagnol = { id: 221, code: '4EME_ESP', libelle: 'Espagnol' };
const specialites = [
  ['CG', 'Comptabilité et gestion'], ['ACC', 'Action et communication commerciales'], ['FIG', "Fiscalité et informatique de gestion"],
  ['SES', 'Sciences économiques et sociales'], ['SAC', 'Secrétariat et administration'], ['BANQ', 'Banque'], ['ASSUR', 'Assurance'],
  ['TOUR', 'Tourisme'], ['HOT', 'Hôtellerie'], ['MARK', 'Mercatique'], ['TRANS', 'Transit et transport'], ['BUR', 'Bureautique'], ['ESF', 'Économie sociale et familiale'],
].map(([acronyme = '', libelle = ''], rang) => ({ id: 231 + rang, code: acronyme, acronyme, libelle }));

/** Établissement polyvalent. */
export const classesProposees: ClassesProposees = {
  sous_systeme_requis: false,
  groupes: [
    {
      famille: general, sous_systeme: francophone, par_specialite: false,
      niveaux: [{ ...niveau(211, '6ème'), options: [] }, { ...niveau(212, '4ème'), options: [espagnol, { id: 222, code: '4EME_ALL', libelle: 'Allemand' }] }],
    },
    { famille: technique, sous_systeme: francophone, par_specialite: true, niveaux: [{ ...niveau(213, '1ère année'), options: [] }] },
  ],
  specialites,
};

const question = (id: number, libelle: string, type_valeur: Question['type_valeur'], choix: Question['choix'] = [], si_commodite: number | null = null): Question => ({
  id, code: `C${String(id)}`, libelle, type_valeur, si_commodite, choix,
});
const atelier = { id: 272, code: 'ATELIER', libelle: 'Atelier' };
const salles = { id: 271, code: 'SALLE_CLASSE', libelle: 'Salles de classe ordinaires' };
const electricite = { id: 251, code: 'C251', libelle: 'Branchement électrique fonctionnel' };
const eneo = { id: 261, code: 'ENEO', libelle: 'ENEO (SONEL)' };

export const equipementsProposes: EquipementsProposes = {
  commodites: [
    question(251, electricite.libelle, 'BOOLEEN'),
    question(252, "Type d'alimentation électrique", 'MULTIPLE', [{ ...eneo, a_preciser: false }, { id: 262, code: 'AUTRE', libelle: 'Autres (à préciser)', a_preciser: true }], 251),
    question(253, 'Cantine fonctionnelle', 'BOOLEEN'),
    question(254, 'Superficie disponible pour extension (m²)', 'NOMBRE'),
    question(255, "Nature des voies d'accès", 'CHOIX', [{ id: 263, code: 'BITUMEE', libelle: 'Bitumée', a_preciser: false }, { id: 264, code: 'EN_TERRE', libelle: 'En terre', a_preciser: false }]),
  ],
  locaux: [{ ...salles, par_specialite: false }, { ...atelier, par_specialite: true }],
  specialites,
};

const logo = { id: 281, code: 'LOGO', libelle: 'Logo' };
const galerie = { id: 283, code: 'GALERIE', libelle: 'Galerie (cantine, ateliers, cour, salles de classe...)' };

export const categoriesMedias: CategoriesMedias = {
  categories: [{ ...logo, unique: true }, { id: 282, code: 'COUVERTURE', libelle: "Photo de couverture (vue d'ensemble)", unique: true }, { ...galerie, unique: false }],
  maximum: 30,
};

const sansEffet = { passage: false, direction_saisie: { id: 1, code: 'DESG', libelle: 'DESG' }, applique_le: null, cible: { cycle: null, sous_systeme: null, natures: [] }, changements: [] };

export const fiche: Fiche = {
  id: 7,
  nom: 'Lycée de Test',
  matricule: null,
  matricule_importe: false,
  matricule_conforme: null,
  statut_dossier: 'BROUILLON',
  dossier: {
    statut: 'BROUILLON', soumis_le: null, soumis_par: null, valide_le: null, valide_par: null, motif_rejet: null, commentaire: null,
    rubriques: ['identite', 'actes', 'localisation', 'profil', 'fondateur', 'pieces'],
    manques: [
      { rubrique: 'actes', champ: 'ouverture', message: "Renseignez l'arrêté d'ouverture : référence et date." },
      { rubrique: 'profil', champ: 'cycle', message: 'Choisissez les cycles.' },
      { rubrique: 'pieces', champ: 'pieces.arrete_ouverture', message: "Ajoutez la pièce : Copie de l'arrêté d'ouverture." },
    ],
    conseils: [{ rubrique: 'chefs', champ: 'chefs', message: "Le chef d'établissement n'est pas renseigné." }],
    avertissements: [],
    actions: ['mettre_en_attente', 'soumettre'],
    validation_par_un_autre: false,
    annee_ouverture: 2026,
  },
  direction: desg,
  type_enseignement: { id: 11, code: 'GENERAL', libelle: 'Général' },
  ordre: { id: 22, code: 'PRIVE_LAIC', libelle: 'Privé laïc' },
  branche: null,
  natures: [],
  statut: {
    statut: { id: 32, code: 'NON_FONCTIONNEL', libelle: 'Non fonctionnel' },
    depuis: '2024-02-28',
    raison: { id: 41, code: 'AUTRE', libelle: 'Autres' },
    raison_autre: 'Inondation',
  },
  statuts: [
    { id: 162, statut: { id: 32, code: 'NON_FONCTIONNEL', libelle: 'Non fonctionnel' }, depuis: '2024-02-28', raison: { id: 41, code: 'AUTRE', libelle: 'Autres' }, raison_autre: 'Inondation' },
    { id: 161, statut: { id: 31, code: 'OUVERT_FONCTIONNEL', libelle: 'Ouvert et fonctionnel' }, depuis: '2001-09-03', raison: null, raison_autre: null },
  ],
  position: { latitude: 3.8667, longitude: 11.5167 },
  positions: [
    { id: 173, latitude: 3.871234, longitude: 11.52, source: 'ETABLISSEMENT', statut: 'EN_ATTENTE', proposee_le: '2026-12-26T10:00:00+00:00', motif_rejet: null },
    { id: 172, latitude: 4.05, longitude: 9.7, source: 'ETABLISSEMENT', statut: 'REJETEE', proposee_le: '2026-12-20T10:00:00+00:00', motif_rejet: 'Cette position est à Douala.' },
    { id: 171, latitude: 3.8667, longitude: 11.5167, source: 'AGENT', statut: 'VALIDEE', proposee_le: '2026-12-01T10:00:00+00:00', motif_rejet: null },
  ],
  localisation: {
    region: { id: 81, code: 'CENTRE', libelle: 'Centre' },
    departement: { id: 82, code: 'MFOUNDI', libelle: 'Mfoundi' },
    arrondissement: { id: 83, code: 'YAOUNDE_1', libelle: 'Yaoundé 1' },
    zone: { id: 55, code: 'URBAINE', libelle: 'Urbaine' },
    ville: 'Yaoundé',
    chefferie: null,
  },
  actes: [
    {
      id: 131, type: { id: 141, code: 'CREATION', libelle: 'Arrêté de création' }, type_extension: null,
      reference: 'N° 12/MINESEC', date: '2001-09-03', objet: null, piece: 111, applique: false, a_appliquer: false, ...sansEffet,
    },
    {
      id: 132, type: { id: 143, code: 'EXTENSION', libelle: "Arrêté d'extension" },
      type_extension: { id: 121, code: 'NOUVEAU_CYCLE', libelle: "Adoption d'un nouveau cycle" },
      reference: 'N° 88/MINESEC', date: '2015-01-10', objet: 'Ouverture du second cycle', piece: null, applique: false, a_appliquer: true, ...sansEffet,
    },
  ],
  applications: [],
  homonymes: [],
  devise: 'Discipline, Travail, Succès',
  contacts: { adresse: 'BP 12\nYaoundé', telephone: '+237 600 00 00 00', email: 'lycee@minesec.test', site_web: 'https://lycee.cm' },
  profil: {
    sous_systeme: { id: 51, code: 'FRANCOPHONE', libelle: 'Francophone' },
    cycle: null, mode_fonctionnement: null, regime: null, titre_propriete: null, superficie_m2: null,
  },
  classes: [
    { famille: general, sous_systeme: francophone, niveau: niveau(212, '4ème'), option: null, specialite: null },
    { famille: general, sous_systeme: francophone, niveau: niveau(212, '4ème'), option: espagnol, specialite: null },
    { famille: technique, sous_systeme: francophone, niveau: niveau(213, '1ère année'), option: null, specialite: { id: 231, code: 'CG', libelle: 'Comptabilité et gestion' } },
  ],
  // Seulement une fois le matricule attribué : voir « completude ».
  completude: null,
  medias: [
    { id: 291, categorie: logo, legende: null, statut: 'VALIDE', motif_rejet: null, ajoute_le: '2026-12-20T10:00:00+00:00' },
    { id: 292, categorie: galerie, legende: 'Bibliothèque', statut: 'VALIDE', motif_rejet: null, ajoute_le: '2026-12-21T10:00:00+00:00' },
    { id: 293, categorie: galerie, legende: 'Atelier de couture', statut: 'EN_ATTENTE', motif_rejet: null, ajoute_le: '2026-12-22T10:00:00+00:00' },
    { id: 294, categorie: galerie, legende: 'Cour', statut: 'REJETE', motif_rejet: 'Photo floue.', ajoute_le: '2026-12-22T10:00:00+00:00' },
  ],
  equipements: {
    commodites: [
      { commodite: electricite, bool: true, nombre: null, choix: [] },
      { commodite: { id: 252, code: 'C252', libelle: "Type d'alimentation électrique" }, bool: null, nombre: null, choix: [{ ...eneo, precision: null }] },
      { commodite: { id: 253, code: 'C253', libelle: 'Cantine fonctionnelle' }, bool: false, nombre: null, choix: [] },
    ],
    locaux: [
      { type_local: salles, specialite: null, nombre: 12 },
      { type_local: atelier, specialite: { id: 239, code: 'HOT', libelle: 'Hôtellerie' }, nombre: 1 },
    ],
  },
  chefs: [
    { id: 151, nom: 'Marthe Test', date_prise_fonction: '2023-09-04', telephone: '+237 600 00 00 02', email: null, en_cours: true },
    { id: 152, nom: 'Paul Test', date_prise_fonction: '2018-09-03', telephone: null, email: null, en_cours: false },
  ],
  fondateur_attendu: true,
  fondateur: {
    type_personne: 'MORALE', nom: null, sexe: null, profession: null, raison_sociale: 'Groupe scolaire de Test',
    representant_legal: 'Marthe Test', telephone: '+237 600 00 00 01', email: 'groupe@minesec.test', adresse: null,
  },
  pieces: [
    {
      id: 111, type: { id: 101, code: 'ARRETE_CREATION', libelle: "Copie de l'arrêté de création" },
      nom: 'arrete-creation-lycee-de-test-2019.pdf', taille: 1_840_000, mime: 'application/pdf', ajoutee_le: '2026-12-27T10:00:00+00:00',
    },
  ],
  modifie_le: '2026-12-27T10:00:00+00:00',
  empreintes: { dossier: 'e-dossier', identite: 'e-identite', contacts: 'e-contacts' },
  droits: { modifier: true, immatriculation: true, supprimer: true, contacts: true, devise: true, chefs: true, classes: true, equipements: true, medias: true, medias_valider: true, actes: true, personnelles: true, position: true, position_valider: true, matricule_corriger: false, attestation: false, compte: false },
};

/** La photo du haut de la fiche ; sans elle, le logo est posé sur un bandeau de couleur. */
export const couverture: Fiche['medias'][number] = { id: 290, categorie: { id: 282, code: 'COUVERTURE', libelle: 'Couverture' }, legende: null, statut: 'VALIDE', motif_rejet: null, ajoute_le: '2026-12-20T10:00:00+00:00' };

/** Pour une fiche immatriculée. */
export const completude: NonNullable<Fiche['completude']> = {
  pourcentage: 55,
  elements: [
    { code: 'LOGO', fait: true }, { code: 'COUVERTURE', fait: false }, { code: 'GALERIE', fait: false }, { code: 'POSITION', fait: true },
    { code: 'CLASSES', fait: true }, { code: 'COMMODITES', fait: true }, { code: 'DEVISE', fait: false }, { code: 'CHEF', fait: true }, { code: 'DIPLOME', fait: false },
  ],
  galerie_minimum: 10,
};

export const aucunDroit = { modifier: false, immatriculation: false, supprimer: false, contacts: false, devise: false, chefs: false, classes: false, equipements: false, medias: false, medias_valider: false, actes: false, personnelles: false, position: false, position_valider: false, matricule_corriger: false, attestation: false, compte: false };

export const carte: ReglagesCarte = {
  tuiles: 'https://tuiles.test/{z}/{x}/{y}.png', source: '© OpenStreetMap', source_adresse: 'https://www.openstreetmap.org/copyright',
  emprise: { latitude: [1.6, 13.1], longitude: [8.4, 16.3] },
};

const codees = (elements: { code: string; libelle: string }[], groupe: string | null = null): ValeurListe[] =>
  elements.map(({ code, libelle }) => ({ code, libelle, groupe }));

export const catalogue: Catalogue = {
  groupes: [
    {
      code: 'identite', libelle: 'Identité', champs: [
        { code: 'NOM', libelle: "Nom de l'établissement", type: 'TEXTE', operateurs: ['contient', 'commence_par', 'egal'], liste: null },
        { code: 'ORDRE', libelle: 'Ordre', type: 'LISTE', operateurs: ['parmi', 'hors', 'vide', 'rempli'], liste: 'ordre' },
        { code: 'TYPE_ENSEIGNEMENT', libelle: "Type d'enseignement", type: 'LISTE', operateurs: ['parmi', 'hors'], liste: 'type_enseignement' },
        { code: 'SOUS_SYSTEME', libelle: 'Sous-système', type: 'LISTE', operateurs: ['parmi', 'hors', 'vide', 'rempli'], liste: 'sous_systeme' },
      ],
    },
    {
      code: 'actes', libelle: 'Actes et dates', champs: [
        { code: 'DATE_OUVERTURE', libelle: "Date d'ouverture", type: 'DATE', operateurs: ['entre', 'apres', 'avant', 'derniers_jours', 'vide'], liste: null },
        { code: 'ANNEE_OUVERTURE', libelle: "Année d'ouverture", type: 'NOMBRE', operateurs: ['minimum', 'maximum', 'entre', 'egal'], liste: null },
      ],
    },
    { code: 'statut', libelle: 'Statut', champs: [{ code: 'STATUT', libelle: 'Statut', type: 'LISTE', operateurs: ['parmi', 'hors'], liste: 'statut_etablissement' }] },
    {
      code: 'localisation', libelle: 'Localisation', champs: [
        { code: 'REGION', libelle: 'Région', type: 'LISTE', operateurs: ['parmi', 'hors', 'vide', 'rempli'], liste: 'region' },
        { code: 'ARRONDISSEMENT', libelle: 'Arrondissement', type: 'LISTE', operateurs: ['parmi', 'hors', 'vide', 'rempli'], liste: 'arrondissement' },
        { code: 'LIEU', libelle: 'Lieu sur la carte', type: 'GEO', operateurs: ['rayon', 'rectangle'], liste: null },
      ],
    },
    {
      code: 'equipements', libelle: 'Locaux et équipements', champs: [
        { code: 'LOCAL_INFIRMERIE', libelle: 'Infirmerie', type: 'NOMBRE', operateurs: ['oui', 'non', 'vide', 'minimum'], liste: null },
        { code: 'COMMODITE_AIRE_JEU', libelle: 'Aire de jeu', type: 'BOOLEEN', operateurs: ['oui', 'non', 'vide'], liste: null },
      ],
    },
  ],
  listes: {
    ordre: codees(options.ordres), type_enseignement: codees(options.types_enseignement), sous_systeme: codees(options.sous_systemes),
    statut_etablissement: codees(options.statuts), region: codees(geographie.regions),
    arrondissement: geographie.arrondissements.flatMap((a) => codees([a], geographie.departements.find(({ id }) => id === a.departement)?.libelle ?? null)),
  },
};

const colonne = (code: string, libelle: string, type: Colonne['type'] = 'LISTE'): Colonne => ({ code, libelle, type });
const parDefaut = [
  colonne('MATRICULE', 'Matricule', 'TEXTE'), colonne('NOM', "Nom de l'établissement", 'TEXTE'), colonne('TYPE_ENSEIGNEMENT', "Type d'enseignement"),
  colonne('ORDRE', 'Ordre'), colonne('REGION', 'Région'), colonne('ARRONDISSEMENT', 'Arrondissement'), colonne('STATUT', 'Statut'),
];

export const colonnes: ChoixColonnes = {
  colonnes: [...parDefaut, colonne('DATE_OUVERTURE', "Date d'ouverture", 'DATE'), colonne('COMPLETUDE', 'Complétude du profil (%)', 'NOMBRE'), colonne('CHEF_NOM', "Nom du chef d'établissement", 'TEXTE')],
  choisies: parDefaut.map(({ code }) => code), par_defaut: parDefaut.map(({ code }) => code), lignes_par_page: [25, 50, 100],
};

export const liste: Resultat = {
  colonnes: parDefaut,
  lignes: [
    {
      id: 7, nom: fiche.nom, matricule: null, statut_dossier: 'BROUILLON',
      valeurs: { MATRICULE: null, NOM: fiche.nom, TYPE_ENSEIGNEMENT: 'Général', ORDRE: 'Privé laïc', REGION: 'Centre', ARRONDISSEMENT: 'Yaoundé 1', STATUT: 'Ouvert et fonctionnel' },
    },
    {
      id: 8, nom: 'Collège Bilingue Privé de la Fraternité de Douala', matricule: '5BA2PJ1260042', statut_dossier: 'VALIDE',
      valeurs: {
        MATRICULE: '5BA2PJ1260042', NOM: 'Collège Bilingue Privé de la Fraternité de Douala', TYPE_ENSEIGNEMENT: 'Polyvalent', ORDRE: 'Privé laïc',
        REGION: null, ARRONDISSEMENT: null, STATUT: 'Ouvert et fonctionnel',
      },
    },
  ],
  total: 6200, page: 1, pages: 248, par_page: 25,
};

export const session = {
  utilisateur: {
    email: 'agent@minesec.test', role: 'AGENT', langue: 'fr',
    permissions: ['etablissement.voir', 'etablissement.creer', 'etablissement.modifier', 'etablissement.exporter'],
  },
  jeton_csrf: 'jeton',
};

/** Compte qui enregistre et partage des filtres. */
export const avecFiltres = {
  ...session,
  utilisateur: { ...session.utilisateur, permissions: [...session.utilisateur.permissions, 'filtre.enregistrer', 'filtre.partager'] },
};
export const enregistres = [
  { id: 1, nom: 'Ancien critère', recherche: '', filtre: { champ: 'DISPARU', operateur: 'oui' }, portee: 'PRIVE', sien: true, auteur: null, utilisable: false },
  { id: 2, nom: 'Lycées ouverts récemment', recherche: 'lycée', filtre: null, portee: 'DIRECTION', sien: true, auteur: null, utilisable: true },
  { id: 3, nom: 'Privés', recherche: 'lycée', filtre: { groupe: 'ET', elements: [{ champ: 'ORDRE', operateur: 'parmi', valeur: ['PRIVE_LAIC'] }] }, portee: 'PERIMETRE', sien: false, auteur: 'Awa Bello', utilisable: true },
];export const exportsDemandes = [
  { id: 6, format: 'csv', statut: 'EN_COURS', nombre_lignes: null, cree_le: '2026-12-28T10:05:00+00:00', expire_le: '2026-12-30T10:05:00+00:00' },
  { id: 5, format: 'xlsx', statut: 'PRET', nombre_lignes: 6200, cree_le: '2026-12-28T10:00:00+00:00', expire_le: '2026-12-30T10:00:00+00:00' },
];export const reponseCarte = {
  points: [
    { id: 7, nom: 'Lycée de Test', matricule: null, latitude: 3.871234, longitude: 11.52, type: 'Général', ordre: 'Privé laïc', statut: 'Ouvert et fonctionnel', categorie: 'PRIVE' },
    { id: 8, nom: 'Lycée de Garoua', matricule: '5BA2PJ1260042', latitude: 9.3, longitude: 13.4, type: 'Polyvalent', ordre: 'Public', statut: 'Ouvert et fonctionnel', categorie: 'PUBLIC' },
  ],
  groupes: [
    { nombre: 42, latitude: 4.05, longitude: 9.75, emprise: { sud: 4, nord: 4.1, ouest: 9.7, est: 9.8 } },
    { nombre: 2, latitude: 5.96, longitude: 10.15, emprise: { sud: 5.96, nord: 5.96, ouest: 10.15, est: 10.15 } },
  ],
  legende: [{ code: 'PUBLIC', libelle: 'Public' }, { code: 'PRIVE', libelle: 'Privé' }],
  localises: 45, sans_position: 3, emprise: { sud: 3.871234, nord: 9.3, ouest: 9.7, est: 13.4 },
};const lieux = [
  { id: 7, nom: 'Lycée de Test', matricule: null, type: 'Général', ordre: 'Privé laïc', statut: 'Ouvert et fonctionnel', latitude: 3.871234, longitude: 11.52 },
  { id: 8, nom: 'Lycée de Garoua', matricule: '5BA2PJ1260042', type: 'Polyvalent', ordre: 'Public', statut: 'Ouvert et fonctionnel', latitude: 3.88, longitude: 11.52 },
];
export const trajet = { points: [{ ...lieux[0], id: null, nom: null, type: null, ordre: null, statut: null }, lieux[0]], segments: [1001], total: 1001 };
export const matrice = { etablissements: lieux, distances: [[0, 850], [850, 0]] };
