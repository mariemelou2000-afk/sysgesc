import { useSyncExternalStore } from 'react';
import { ErreurApi } from '../api/client';
import { useSession } from '../session/useSession';

function suivre(signaler: () => void) {
  window.addEventListener('online', signaler);
  window.addEventListener('offline', signaler);
  return () => {
    window.removeEventListener('online', signaler);
    window.removeEventListener('offline', signaler);
  };
}

/** Faux si l'appareil se sait déconnecté ; vrai ne garantit pas que le serveur réponde. */
export function useAppareilConnecte(): boolean {
  return useSyncExternalStore(suivre, () => navigator.onLine);
}

/**
 * Vrai si l'application s'est ouverte sans joindre le serveur. Une coupure en cours d'utilisation
 * n'est pas concernée : remplacer l'écran ferait perdre la saisie.
 */
export function useOuvertHorsLigne() {
  const { data, error, isPending, errorUpdateCount, isFetching, refetch } = useSession();
  const reseauAbsent = error instanceof ErreurApi && error.statut === undefined;

  return {
    // Pendant un nouvel essai, l'erreur est effacée : ne pas quitter la page avant la réponse.
    horsLigne: !data && (reseauAbsent || (isPending && errorUpdateCount > 0)),
    essaiEnCours: isFetching,
    reessayer: () => void refetch(),
  };
}
