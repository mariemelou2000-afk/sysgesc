import type { Point } from './creerCarte';

export type EtatLocalisation = 'en_cours' | 'echec' | undefined;

/** Position de l'appareil, avec l'accord de la personne ; absente hors HTTPS ou en cas de refus. */
export function localiser(onEtat: (etat: EtatLocalisation) => void, onPosition: (position: Point & { precision: number }) => void): void {
  onEtat('en_cours');
  // Absent hors HTTPS, malgré son type.
  const appareil = navigator.geolocation as Geolocation | undefined;
  if (!appareil) {
    onEtat('echec');
    return;
  }
  appareil.getCurrentPosition(
    ({ coords }) => {
      onEtat(undefined);
      onPosition({ latitude: coords.latitude, longitude: coords.longitude, precision: coords.accuracy });
    },
    () => {
      onEtat('echec');
    },
    { enableHighAccuracy: true, timeout: 20_000 },
  );
}
