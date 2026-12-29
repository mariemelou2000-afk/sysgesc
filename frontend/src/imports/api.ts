import { useQuery } from '@tanstack/react-query';
import { lire } from '../api/client';

export type Resultat = 'CREEE' | 'MISE_A_JOUR' | 'IGNOREE' | 'ERREUR';
export type Compteur = Resultat | 'AVERTISSEMENT' | 'A_COMPLETER' | 'NON_CONFORME' | 'SANS_CONTACT' | 'SANS_CHEF' | 'SANS_OUVERTURE';

export interface ResumeImport {
  id: number;
  nom: string;
  statut: 'DEPOSE' | 'EN_COURS' | 'TERMINE' | 'ECHEC';
  /** Dernier traitement lancé : simulation, ou exécution. */
  simulation: boolean;
  compteurs: Partial<Record<Compteur, number>>;
  nombre_lignes: number;
  /** Dernière ligne traitée. */
  position: number;
  auteur: string;
  cree_le: string;
  termine_le: string | null;
  /** Durée de conservation passée : ni lignes ni rapport. */
  efface: boolean;
}

export interface ColonneFichier {
  position: number;
  entete: string;
  /** `null` : colonne ignorée. */
  champ: string | null;
  exemple: string;
}

export interface DetailImport extends ResumeImport {
  avertissements: string[];
  colonnes: ColonneFichier[];
  champs: { code: string; libelle: string; indispensable: boolean }[];
  /** Libellés des colonnes indispensables que rien ne désigne encore. */
  manquantes: string[];
  actions: ('correspondre' | 'simuler' | 'executer' | 'reprendre')[];
}

interface MessageLigne {
  /** Libellé de la colonne ; `null` : toute la ligne. */
  champ: string | null;
  message: string;
}

export interface LigneImport {
  rang: number;
  /** Numéro affiché par Excel. */
  numero_ligne: number;
  matricule: string | null;
  nom: string | null;
  resultat: Resultat;
  erreurs: MessageLigne[];
  avertissements: MessageLigne[];
  changements: string[];
  matricule_decode: { bloc: string; valeur: string; reconnu: boolean }[] | null;
  /** Même nom dans le même arrondissement : à décider. */
  homonyme: boolean;
  creer_quand_meme: boolean;
  etablissement: number | null;
}

export interface PageLignes {
  lignes: LigneImport[];
  total: number;
  page: number;
  pages: number;
}

export const RACINE = '/imports';
const INTERVALLE = 3000;
export const CLE_IMPORTS = ['imports'];
export const cleImport = (id: string | number) => [...CLE_IMPORTS, String(id)];

export function useImports() {
  return useQuery({ queryKey: CLE_IMPORTS, queryFn: () => lire<ResumeImport[]>(RACINE) });
}

export function useImport(id: string) {
  return useQuery({
    queryKey: cleImport(id),
    queryFn: () => lire<DetailImport>(`${RACINE}/${id}`),
    // Traité en arrière-plan : l'avancement est relu tant qu'il dure.
    refetchInterval: ({ state }) => (state.data?.statut === 'EN_COURS' ? INTERVALLE : false),
  });
}

/** La clé change à chaque traitement : les lignes d'une simulation ne passent pas pour celles de l'import. */
export function useLignes(lot: DetailImport, resultat: string, page: number) {
  return useQuery({
    queryKey: [...cleImport(lot.id), 'lignes', lot.termine_le, resultat, page],
    queryFn: () => lire<PageLignes>(`${RACINE}/${String(lot.id)}/lignes?resultat=${resultat}&page=${String(page)}`),
  });
}

/** Un seul mot pour l'utilisateur : le traitement et son avancement. */
export function etat({ statut, simulation }: ResumeImport) {
  switch (statut) {
    case 'EN_COURS':
      return simulation ? 'SIMULATION' : 'EXECUTION';
    case 'TERMINE':
      return simulation ? 'SIMULE' : 'IMPORTE';
    default:
      return statut;
  }
}
