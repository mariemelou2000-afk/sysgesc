import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useLocation } from 'react-router';
import { lire } from '../api/client';

export interface Notification {
  id: number;
  type: string;
  /** Déjà rédigé par le serveur, dans la langue du compte. */
  message: string;
  lien: string | null;
  lue: boolean;
  cree_le: string;
}

export interface Preference {
  type: string;
  libelle: string;
  application: boolean;
  courriel: boolean;
}

export const RACINE = '/notifications';
export const CLE_NOTIFICATIONS = ['notifications'];
export const CLE_PREFERENCES = ['preferences-notifications'];

export function useNotifications(page: number) {
  return useQuery({
    queryKey: [...CLE_NOTIFICATIONS, 'page', page],
    queryFn: () =>
      lire<{ notifications: Notification[]; non_lues: number; page: number; pages: number }>(
        `${RACINE}?page=${String(page)}`,
      ),
  });
}

/**
 * Relu à chaque changement d'écran et au retour sur la fenêtre. Pas de minuterie : elle maintiendrait
 * la session ouverte, alors qu'elle doit se fermer après deux heures d'inactivité.
 */
export function useNonLues(): number {
  const { pathname } = useLocation();
  const { data } = useQuery({
    queryKey: [...CLE_NOTIFICATIONS, 'nombre', pathname],
    queryFn: () => lire<{ non_lues: number }>(`${RACINE}/nombre`),
    placeholderData: keepPreviousData,
    retry: false,
  });
  return data?.non_lues ?? 0;
}

export function usePreferences() {
  return useQuery({
    queryKey: CLE_PREFERENCES,
    queryFn: () => lire<Preference[]>(`${RACINE}/preferences`),
  });
}
