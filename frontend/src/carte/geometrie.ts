import type { Emprise, Point } from './creerCarte';

const RAYON_TERRE_M = 6_371_008.8;
const radians = (degres: number) => (degres * Math.PI) / 180;

/** Aperçu pendant un tracé ; la distance de référence est calculée par le serveur (RG-104). */
export function apercuDistance(a: Point, b: Point): number {
  const h =
    Math.sin(radians(b.latitude - a.latitude) / 2) ** 2 +
    Math.cos(radians(a.latitude)) * Math.cos(radians(b.latitude)) * Math.sin(radians(b.longitude - a.longitude) / 2) ** 2;
  return 2 * RAYON_TERRE_M * Math.asin(Math.min(1, Math.sqrt(h)));
}

export function empriseDe(points: Point[]): Emprise {
  const latitudes = points.map(({ latitude }) => latitude);
  const longitudes = points.map(({ longitude }) => longitude);
  return { sud: Math.min(...latitudes), nord: Math.max(...latitudes), ouest: Math.min(...longitudes), est: Math.max(...longitudes) };
}

export function empriseCercle({ latitude, longitude }: Point, rayon: number): Emprise {
  const hauteur = (rayon / RAYON_TERRE_M) * (180 / Math.PI);
  const largeur = hauteur / Math.cos(radians(latitude));
  return { sud: latitude - hauteur, nord: latitude + hauteur, ouest: longitude - largeur, est: longitude + largeur };
}

/** Six décimales, environ 10 cm : la précision gardée par le serveur. */
export const arrondir = (degres: number) => Math.round(degres * 1e6) / 1e6;
export const arrondirPoint = ({ latitude, longitude }: Point): Point => ({ latitude: arrondir(latitude), longitude: arrondir(longitude) });
