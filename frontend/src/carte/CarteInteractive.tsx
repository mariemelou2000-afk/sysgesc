import L from 'leaflet';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from 'react-i18next';
import type { ReglagesCarte } from '../etablissements/api';
import { bornes, creerCarte, fond, type Emprise, type Point } from './creerCarte';
import './textes';

export interface Vue extends Emprise {
  zoom: number;
}

export interface Marqueur extends Point {
  cle: string;
  titre: string;
  /** Classes de style ; `forme-*` change la forme autant que la couleur. */
  classe: string;
  /** Nombre d'établissements réunis, ou rang d'un point. */
  texte?: string;
}

export type FormeCarte =
  | { type: 'cercle'; centre: Point; rayon: number }
  | { type: 'rectangle'; emprise: Emprise }
  | { type: 'ligne'; points: Point[] };

export interface ProprietesCarte {
  reglages: ReglagesCarte;
  satellite?: boolean;
  libelle: string;
  marqueurs: Marqueur[];
  formes?: FormeCarte[];
  /** Change la vue quand la clé change. */
  cadrage?: { cle: string; emprise: Emprise } | null;
  /** Bulle ouverte sur la carte. */
  bulle?: (Point & { contenu: ReactNode }) | null;
  onFermer?: () => void;
  onMarqueur?: (cle: string) => void;
  onVue?: (vue: Vue) => void;
  /** Un point de la carte est touché, hors d'un repère. */
  onPointer?: (point: Point) => void;
}

const COTE = 44;
const lire = (carte: L.Map): Vue => {
  const vue = carte.getBounds();
  return { sud: vue.getSouth(), nord: vue.getNorth(), ouest: vue.getWest(), est: vue.getEast(), zoom: Math.round(carte.getZoom()) };
};

/** Carte aux repères cliquables. Chargée à la demande : passer par CarteAnnotee. */
export default function CarteInteractive({ reglages, satellite, libelle, marqueurs, formes, cadrage, bulle, onFermer, onMarqueur, onVue, onPointer }: ProprietesCarte) {
  const { t } = useTranslation('carte');
  const cadre = useRef<HTMLDivElement>(null);
  const [carte, setCarte] = useState<L.Map>();
  const reactions = useRef({ onFermer, onMarqueur, onVue, onPointer });
  useEffect(() => {
    reactions.current = { onFermer, onMarqueur, onVue, onPointer };
  });
  const [plus, moins] = [t('zoom_plus'), t('zoom_moins')];

  useEffect(() => {
    if (!cadre.current) {
      return;
    }
    const creee = creerCarte(cadre.current, reglages, [plus, moins], true);
    L.control.scale({ imperial: false }).addTo(creee);
    creee.on('moveend', () => {
      reactions.current.onVue?.(lire(creee));
    });
    creee.on('click', ({ latlng }) => {
      reactions.current.onPointer?.({ latitude: latlng.lat, longitude: latlng.lng });
    });
    const taille = new ResizeObserver(() => {
      creee.invalidateSize({ animate: false });
    });
    taille.observe(cadre.current);
    setCarte(creee);
    reactions.current.onVue?.(lire(creee));
    return () => {
      taille.disconnect();
      creee.remove();
      setCarte(undefined);
    };
  }, [reglages, plus, moins]);

  const tuiles = (satellite && reglages.satellite?.tuiles) || reglages.tuiles;
  useEffect(() => {
    const couche = carte && fond(tuiles).addTo(carte);
    return () => {
      couche?.remove();
    };
  }, [carte, tuiles]);

  useEffect(() => {
    if (!carte) {
      return;
    }
    const couche = L.layerGroup().addTo(carte);
    for (const { cle, latitude, longitude, titre, classe, texte } of marqueurs) {
      const signe = document.createElement('span');
      signe.className = 'signe';
      signe.textContent = texte ?? '';
      L.marker([latitude, longitude], {
        icon: L.divIcon({ className: `marqueur ${classe}`, html: signe, iconSize: [COTE, COTE] }),
        title: titre,
        riseOnHover: true,
      })
        .on('click', () => {
          reactions.current.onMarqueur?.(cle);
        })
        .addTo(couche);
    }
    return () => {
      couche.remove();
    };
  }, [carte, marqueurs]);

  useEffect(() => {
    if (!carte) {
      return;
    }
    const style = { className: 'trace', interactive: false };
    const couche = L.layerGroup(
      (formes ?? []).map((forme) => {
        switch (forme.type) {
          case 'cercle':
            return L.circle([forme.centre.latitude, forme.centre.longitude], { ...style, radius: forme.rayon });
          case 'rectangle':
            return L.rectangle(bornes(forme.emprise), style);
          case 'ligne':
            return L.polyline(forme.points.map(({ latitude, longitude }) => [latitude, longitude]), { ...style, fill: false });
        }
      }),
    ).addTo(carte);
    return () => {
      couche.remove();
    };
  }, [carte, formes]);

  const cadrer = useRef(cadrage);
  useEffect(() => {
    cadrer.current = cadrage;
  });
  const cle = cadrage?.cle;
  useEffect(() => {
    if (carte && cle !== undefined && cadrer.current) {
      carte.fitBounds(bornes(cadrer.current.emprise), { padding: [32, 32], maxZoom: 18, animate: false });
    }
  }, [carte, cle]);

  const [contenu] = useState(() => document.createElement('div'));
  const [latitude, longitude] = [bulle?.latitude, bulle?.longitude];
  useEffect(() => {
    if (!carte || latitude === undefined || longitude === undefined) {
      return;
    }
    const ouverte = L.popup({ closeButton: false, minWidth: 200, maxWidth: 280, maxHeight: 280, offset: [0, -8], closeOnClick: false })
      .setLatLng([latitude, longitude])
      .setContent(contenu);
    ouverte.on('remove', () => {
      reactions.current.onFermer?.();
    });
    ouverte.openOn(carte);
    // Un contenu qui arrive après coup replace la bulle ; à hauteur égale, replacer arrêterait le déplacement en cours.
    let hauteur = contenu.offsetHeight;
    const taille = new ResizeObserver(() => {
      if (contenu.offsetHeight !== hauteur) {
        ouverte.update();
        hauteur = contenu.offsetHeight;
      }
    });
    taille.observe(contenu);
    return () => {
      taille.disconnect();
      ouverte.off('remove');
      ouverte.remove();
    };
  }, [carte, contenu, latitude, longitude]);

  return (
    <>
      <div ref={cadre} className="carte" role="group" aria-label={libelle} />
      {bulle && createPortal(bulle.contenu, contenu)}
    </>
  );
}
