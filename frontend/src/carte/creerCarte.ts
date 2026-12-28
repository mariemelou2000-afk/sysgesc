import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import type { ReglagesCarte } from '../etablissements/api';

export interface Point {
  latitude: number;
  longitude: number;
}

export interface Emprise {
  sud: number;
  nord: number;
  ouest: number;
  est: number;
}

export const bornes = ({ sud, nord, ouest, est }: Emprise) => L.latLngBounds([sud, ouest], [nord, est]);

/** OpenStreetMap refuse les demandes sans adresse d'origine ; seul le nom du site est transmis. */
export const fond = (tuiles: string) => L.tileLayer(tuiles, { maxZoom: 19, referrerPolicy: 'strict-origin-when-cross-origin' });

/** Carte vide, cadrée sur le pays, sans fond. */
export function creerCarte(cadre: HTMLElement, { emprise }: Pick<ReglagesCarte, 'emprise'>, [plus, moins]: [string, string], molette = false): L.Map {
  const limites = bornes({ sud: emprise.latitude[0], nord: emprise.latitude[1], ouest: emprise.longitude[0], est: emprise.longitude[1] });
  const calme = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const carte = L.map(cadre, {
    zoomAnimation: !calme,
    inertia: !calme,
    attributionControl: false, // Affichée sous la carte, avec un lien assez grand.
    zoomControl: false,
    fadeAnimation: false,
    scrollWheelZoom: molette,
    maxBounds: limites.pad(0.5),
  }).fitBounds(limites);
  if (calme) {
    const deplacer = carte.panBy.bind(carte);
    carte.panBy = (ecart, options) => deplacer(ecart, { ...options, animate: false });
  }
  L.control.zoom({ zoomInTitle: plus, zoomOutTitle: moins }).addTo(carte);
  return carte;
}
