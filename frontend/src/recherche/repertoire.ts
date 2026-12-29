import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { ecrire } from '../api/client';
import type { Vue } from '../carte/CarteInteractive';
import type { Emprise, Point } from '../carte/creerCarte';
import { RACINE } from '../etablissements/api';
import { CLE_RECHERCHE } from './api';

export interface PointCarte extends Point {
  id: number;
  nom: string;
  matricule: string | null;
  type: string;
  ordre: string;
  statut: string;
  categorie: string;
}
export interface GroupeCarte extends Point {
  nombre: number;
  emprise: Emprise;
}
export interface ReponseCarte {
  points: PointCarte[];
  groupes: GroupeCarte[];
  legende: { code: string; libelle: string }[];
  localises: number;
  sans_position: number;
  emprise: Emprise | null;
}

/** Au-delà, les groupes ne se séparent plus en approchant. */
const ZOOM_MAXIMUM = 18;
export const separable = ({ emprise }: GroupeCarte, vue: Vue | undefined) =>
  (vue?.zoom ?? 0) < ZOOM_MAXIMUM && (emprise.sud !== emprise.nord || emprise.ouest !== emprise.est);

/** Établissements placés dans la partie affichée ; ceux qui se touchent sont réunis par le serveur. */
export const useRepertoire = (demande: object, vue: Vue | undefined, couleur?: string) =>
  useQuery({
    queryKey: [...CLE_RECHERCHE, 'carte', demande, couleur, vue],
    queryFn: () => ecrire<ReponseCarte>('POST', `${RACINE}/carte`, { ...vue, couleur, recherche: demande }),
    enabled: vue !== undefined,
    placeholderData: keepPreviousData,
    retry: false,
  });
