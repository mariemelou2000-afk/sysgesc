import L from 'leaflet';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { creerCarte, fond, type Point } from '../carte/creerCarte';
import type { ReglagesCarte } from './api';
import './textes';

interface Proprietes {
  reglages: ReglagesCarte;
  point: Point | null;
  /** Position proposée, pas encore validée : repère d'une autre forme et d'une autre couleur. */
  attente?: Point | null | undefined;
  /** Absent : carte en lecture seule. */
  onPointer?: (point: Point) => void;
}

const ZOOM_POINT = 15;

/**
 * Carte de la position, et de celle qui attend. Chargée à la demande : importer ce fichier avec lazy() seulement.
 * Pointer demande une souris ou un doigt ; les champs de coordonnées restent la voie accessible.
 */
export default function Carte({ reglages, point, attente, onPointer }: Proprietes) {
  const { t } = useTranslation('etablissements');
  const cadre = useRef<HTMLDivElement>(null);
  const carte = useRef<L.Map>(undefined);
  const repere = useRef<L.Marker>(undefined);
  const pointer = useRef(onPointer);
  useEffect(() => {
    pointer.current = onPointer;
  }, [onPointer]);
  const { tuiles, emprise } = reglages;
  const [plus, moins] = [t('position.zoom_plus'), t('position.zoom_moins')];

  useEffect(() => {
    if (!cadre.current) {
      return;
    }
    // La molette fait défiler la page, pas la carte.
    const creee = creerCarte(cadre.current, { emprise }, [plus, moins]);
    fond(tuiles).addTo(creee);
    creee.on('click', ({ latlng }) => {
      pointer.current?.({ latitude: latlng.lat, longitude: latlng.lng });
    });
    carte.current = creee;
    return () => {
      creee.remove();
      repere.current = undefined;
    };
  }, [tuiles, emprise, plus, moins]);

  const latitude = point?.latitude;
  const longitude = point?.longitude;
  useEffect(() => {
    if (!carte.current) {
      return;
    }
    if (latitude === undefined || longitude === undefined) {
      repere.current?.remove();
      repere.current = undefined;
      return;
    }
    if (repere.current) {
      repere.current.setLatLng([latitude, longitude]);
    } else {
      repere.current = L.marker([latitude, longitude], {
        icon: L.divIcon({ className: 'repere', iconSize: [24, 24], iconAnchor: [12, 24] }),
        interactive: false,
        keyboard: false,
      }).addTo(carte.current);
      carte.current.setView([latitude, longitude], Math.max(carte.current.getZoom(), ZOOM_POINT), { animate: false });
    }
    if (!carte.current.getBounds().contains([latitude, longitude])) {
      carte.current.panTo([latitude, longitude], { animate: false });
    }
  }, [latitude, longitude, tuiles, emprise, plus, moins]);

  const latitudeAttente = attente?.latitude;
  const longitudeAttente = attente?.longitude;
  useEffect(() => {
    if (!carte.current || latitudeAttente === undefined || longitudeAttente === undefined) {
      return;
    }
    const proposee = L.marker([latitudeAttente, longitudeAttente], {
      icon: L.divIcon({ className: 'repere attente', iconSize: [24, 24], iconAnchor: [12, 12] }),
      interactive: false,
      keyboard: false,
    }).addTo(carte.current);
    // Les deux repères se voient ensemble, même éloignés.
    const visibles = L.latLngBounds([[latitudeAttente, longitudeAttente]]);
    if (latitude !== undefined && longitude !== undefined) {
      visibles.extend([latitude, longitude]);
    }
    carte.current.fitBounds(visibles, { padding: [48, 48], maxZoom: ZOOM_POINT, animate: false });
    return () => {
      proposee.remove();
    };
  }, [latitudeAttente, longitudeAttente, latitude, longitude, tuiles, emprise, plus, moins]);

  return <div ref={cadre} className="carte" role="group" aria-label={t('position.carte')} />;
}
