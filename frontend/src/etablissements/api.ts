import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ecrire, lire } from '../api/client';
import type { Lien } from '../api/types';

export type StatutDossier = 'BROUILLON' | 'INCOMPLET' | 'A_VALIDER' | 'VALIDE' | 'REJETE';

export interface Piece {
  id: number;
  type: Lien;
  nom: string;
  /** En octets. */
  taille: number;
  mime: string;
  ajoutee_le: string;
}

export type ChampEtendu = 'type_enseignement' | 'direction' | 'sous_systeme' | 'cycle' | 'natures';

export interface Acte {
  id: number;
  type: Lien;
  /** Renseigné pour une extension. */
  type_extension: Lien | null;
  reference: string;
  date: string;
  objet: string | null;
  /** Identifiant dans `pieces`. */
  piece: number | null;
  applique: boolean;
  applique_le: string | null;
  /** Extension dont l'effet reste à déclencher. */
  a_appliquer: boolean;
  /** Passage au polyvalent : saisi et appliqué par une autre direction (RG-45). */
  passage: boolean;
  direction_saisie: Lien;
  /** Ce qu'elle apporte, selon l'effet de son type. */
  cible: { cycle: Lien | null; sous_systeme: Lien | null; natures: Lien[] };
  /** Une fois appliquée : ce qui a changé. */
  changements: { champ: ChampEtendu; avant: Pick<Lien, 'code' | 'libelle'>[]; apres: Pick<Lien, 'code' | 'libelle'>[] }[];
}

export interface Fondateur {
  type_personne: 'PHYSIQUE' | 'MORALE';
  nom: string | null;
  sexe: 'F' | 'M' | null;
  profession: string | null;
  raison_sociale: string | null;
  representant_legal: string | null;
  telephone: string | null;
  email: string | null;
  adresse: string | null;
}

export interface Chef {
  id: number;
  nom: string;
  date_prise_fonction: string;
  telephone: string | null;
  email: string | null;
  en_cours: boolean;
}

export interface Position {
  id: number;
  latitude: number;
  longitude: number;
  source: 'ETABLISSEMENT' | 'AGENT';
  statut: 'EN_ATTENTE' | 'VALIDEE' | 'REJETEE';
  proposee_le: string;
  motif_rejet: string | null;
}

/** Réglés par le serveur : config/services.yaml, « app.carte.* » et « app.gps.emprise ». */
export interface ReglagesCarte {
  tuiles: string;
  source: string;
  source_adresse: string;
  /** Second fond, s'il est réglé. */
  satellite?: Pick<ReglagesCarte, 'tuiles' | 'source' | 'source_adresse'> | null;
  emprise: Record<'latitude' | 'longitude', [minimum: number, maximum: number]>;
}

/** Élément à compléter, avec la rubrique où le saisir. */
export interface Manque {
  rubrique: string;
  champ: string;
  message: string;
}

export type ActionDossier = 'mettre_en_attente' | 'reprendre' | 'soumettre' | 'rouvrir' | 'valider' | 'renvoyer' | 'rejeter';

export interface Dossier {
  statut: StatutDossier;
  soumis_le: string | null;
  soumis_par: string | null;
  valide_le: string | null;
  valide_par: string | null;
  motif_rejet: string | null;
  commentaire: string | null;
  /** Rubriques où il peut manquer quelque chose. */
  rubriques: string[];
  manques: Manque[];
  /** Utiles, jamais bloquants. */
  conseils: Manque[];
  /** Codes absents : la validation sera refusée tant qu'un super-administrateur ne les a pas ajoutés. */
  avertissements: string[];
  actions: ActionDossier[];
  /** L'utilisateur a soumis ce dossier : il ne peut pas le valider lui-même. */
  validation_par_un_autre: boolean;
  /** Année de l'arrêté d'ouverture, proposée au validateur. */
  annee_ouverture: number | null;
}

/** Niveau ouvert, seul ou avec une option ou une spécialité. */
export interface Classe {
  famille: Lien;
  sous_systeme: Lien | null;
  niveau: Lien;
  option: Lien | null;
  specialite: Lien | null;
}

export interface GroupeNiveaux {
  famille: Lien;
  sous_systeme: Lien | null;
  /** Ces niveaux s'ouvrent avec une spécialité ; les autres, seuls ou avec une option. */
  par_specialite: boolean;
  niveaux: (Lien & { options: Lien[] })[];
}

/** Ce que l'établissement peut déclarer, selon son type, son sous-système et ses natures. */
export interface ClassesProposees {
  sous_systeme_requis: boolean;
  groupes: GroupeNiveaux[];
  specialites: (Lien & { acronyme: string })[];
}

/** Réponse à une commodité : oui ou non, un nombre, ou des éléments de sa liste, selon la question. */
export interface ReponseFiche {
  commodite: Lien;
  bool: boolean | null;
  nombre: number | null;
  /** `precision` : ce que recouvre « Autres ». */
  choix: (Lien & { precision: string | null })[];
}

export interface LocalFiche {
  type_local: Lien;
  /** Atelier seulement. */
  specialite: Lien | null;
  nombre: number;
}

export type Question = Lien & {
  type_valeur: 'BOOLEEN' | 'NOMBRE' | 'CHOIX' | 'MULTIPLE';
  /** Posée seulement si la réponse à cette autre question est « oui ». */
  si_commodite: number | null;
  choix: (Lien & { a_preciser: boolean })[];
};

export interface EquipementsProposes {
  commodites: Question[];
  locaux: (Lien & { par_specialite: boolean })[];
  specialites: (Lien & { acronyme: string })[];
}

export interface Media {
  id: number;
  categorie: Lien;
  legende: string | null;
  statut: 'EN_ATTENTE' | 'VALIDE' | 'REJETE';
  motif_rejet: string | null;
  ajoute_le: string;
}

export interface CategoriesMedias {
  /** `unique` : une seule image, comme le logo. */
  categories: (Lien & { unique: boolean })[];
  /** Photos par catégorie, hors celles qui sont uniques. */
  maximum: number;
}

export type ElementProfil = 'LOGO' | 'COUVERTURE' | 'GALERIE' | 'POSITION' | 'CLASSES' | 'COMMODITES' | 'DEVISE' | 'CHEF' | 'DIPLOME';

export interface Fiche {
  id: number;
  nom: string;
  matricule: string | null;
  matricule_importe: boolean;
  /** `null` sans matricule ; faux : hérité, avec des parties non reconnues. */
  matricule_conforme: boolean | null;
  statut_dossier: StatutDossier;
  /** `null` : l'utilisateur ne traite pas les dossiers. */
  dossier: Dossier | null;
  direction: Lien;
  type_enseignement: Lien;
  ordre: Lien;
  branche: Lien | null;
  natures: Lien[];
  statut: { statut: Lien; depuis: string; raison: Lien | null; raison_autre: string | null };
  /** Du plus récent au plus ancien ; le premier est l'actuel. */
  statuts: { id: number; statut: Lien; depuis: string; raison: Lien | null; raison_autre: string | null }[];
  localisation: {
    region: Lien | null;
    departement: Lien | null;
    arrondissement: Lien | null;
    zone: Lien | null;
    ville: string | null;
    chefferie: string | null;
  };
  /** Dernière position validée. */
  position: { latitude: number; longitude: number } | null;
  /** De la plus récente à la plus ancienne ; `null` : réservé à ceux qui proposent ou valident. */
  positions: Position[] | null;
  /** Du plus ancien au plus récent. */
  actes: Acte[];
  /** Extensions que l'utilisateur peut appliquer ; il le peut vraiment quand rien ne l'empêche plus. */
  applications: { acte: number; obstacles: string[] }[];
  /** Même nom dans le même arrondissement, parmi les fiches visibles par l'utilisateur. */
  homonymes: { id: number; nom: string }[];
  /** `null` : l'utilisateur n'a pas accès aux données personnelles. */
  /** Facultative ; visible de tous ceux qui voient la fiche. */
  devise: string | null;
  contacts: Record<'adresse' | 'telephone' | 'email' | 'site_web', string | null> | null;
  profil: {
    sous_systeme: Lien | null;
    cycle: Lien | null;
    mode_fonctionnement: Lien | null;
    regime: Lien | null;
    titre_propriete: string | null;
    superficie_m2: number | null;
  };
  classes: Classe[];
  /** Photos validées ; toutes, pour ceux qui les envoient ou les valident. */
  medias: Media[];
  /** Vide avant le matricule, et sans accès aux données personnelles. */
  completude: { pourcentage: number; elements: { code: ElementProfil; fait: boolean }[]; galerie_minimum: number } | null;
  /** Seulement ce qui est renseigné. */
  equipements: { commodites: ReponseFiche[]; locaux: LocalFiche[] };
  /** Du plus récent au plus ancien ; `null` : même accès que les contacts. */
  chefs: Chef[] | null;
  /** Faux : établissement public, sans fondateur ni demande d'immatriculation (RG-35). */
  fondateur_attendu: boolean;
  /** `null` : pas encore saisi, ou caché (`droits.personnelles`). */
  fondateur: Fondateur | null;
  /** `null` : l'utilisateur n'a pas accès aux données personnelles. */
  pieces: Piece[] | null;
  modifie_le: string;
  /** Par rubrique : à renvoyer avec la modification, pour ne pas écraser celle d'un autre. */
  empreintes: Partial<Record<string, string>>;
  /** Ce que l'utilisateur connecté peut faire sur cette fiche. */
  droits: { modifier: boolean; immatriculation: boolean; supprimer: boolean; contacts: boolean; devise: boolean; chefs: boolean; classes: boolean; equipements: boolean; medias: boolean; medias_valider: boolean; actes: boolean; personnelles: boolean; position: boolean; position_valider: boolean; matricule_corriger: boolean; attestation: boolean; compte: boolean };
}

export type TypeEnseignement = Lien & {
  direction: Lien;
  necessite_natures: boolean;
  necessite_branche: boolean;
};

export type Statut = Lien & {
  defaut_creation: boolean;
  selectionnable_creation: boolean;
  raison_requise: boolean;
};

export interface OptionsSaisie {
  /** Ordre et branche doivent tenir dans une ligne de la direction du type ; `null` : aucune limite. */
  limites: { direction: number; secteur: string | null; branche: number | null }[] | null;
  types_enseignement: TypeEnseignement[];
  ordres: (Lien & { secteur: string })[];
  branches: (Lien & { type_enseignement: number })[];
  natures: Lien[];
  statuts: Statut[];
  raisons: Lien[];
  sous_systemes: Lien[];
  cycles: Lien[];
  modes_fonctionnement: Lien[];
  regimes: Lien[];
  zones: Lien[];
  types_extension: (Lien & { effet: 'CYCLES' | 'NATURES' | 'SOUS_SYSTEME' | 'AUCUN' })[];
  types_piece: Lien[];
}

export interface Geographie {
  regions: Lien[];
  departements: (Lien & { region: number })[];
  arrondissements: (Lien & { departement: number })[];
}

/** Simple avertissement : un arrêté ancien peut être mal daté. Dates AAAA-MM-JJ, vides si inconnues. */
export const precedeCreation = (extension: string, creation: string) =>
  extension !== '' && creation !== '' && extension < creation;

export const RACINE = '/etablissements';
export const CLE_ETABLISSEMENTS = ['etablissements'];

/** `lue` : la fiche telle que le formulaire l'a affichée ; refusé si la rubrique a changé depuis. */
export function enregistrerRubrique(lue: Fiche, cle: string, saisie: unknown) {
  const empreinte = lue.empreintes[cle];
  return ecrire<Fiche>('PUT', `${RACINE}/${String(lue.id)}/${cle}`, saisie, empreinte ? { 'X-Empreinte': empreinte } : undefined);
}

/** Transition du dossier ; refusée si un autre l'a déjà fait changer d'état. */
export function agirSurDossier(lue: Fiche, adresse: string, saisie?: unknown) {
  return ecrire<Fiche>('POST', `${RACINE}/${String(lue.id)}/dossier/${adresse}`, saisie, { 'X-Empreinte': lue.empreintes['dossier'] ?? '' });
}

export function useFiche(id: string) {
  return useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, id],
    queryFn: () => lire<Fiche>(`${RACINE}/${id}`),
    // Toujours relue à l'ouverture : un formulaire ne doit pas partir de valeurs dépassées.
    gcTime: 0,
  });
}

export function useOptionsSaisie(utiles = true) {
  return useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, 'options'],
    queryFn: () => lire<OptionsSaisie>(`${RACINE}/options`),
    enabled: utiles,
  });
}

export function useCarte() {
  return useQuery({ queryKey: ['carte'], queryFn: () => lire<ReglagesCarte>('/carte'), staleTime: Infinity });
}

export function useGeographie() {
  const { i18n } = useTranslation();
  return useQuery({
    queryKey: ['geographie', i18n.language],
    queryFn: () => lire<Geographie>('/geographie'),
    staleTime: 60 * 60 * 1000,
  });
}
