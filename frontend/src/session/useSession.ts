import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { lireSession } from '../api/client';
import { enregistrerLangue } from '../i18n/langue';

export const CLE_SESSION = ['session'];

export function useSession() {
  return useQuery({ queryKey: CLE_SESSION, queryFn: lireSession, retry: false });
}

/** Pour l'affichage seulement : le serveur vérifie chaque droit. */
export function usePermission(permission: string): boolean {
  return useSession().data?.utilisateur?.permissions.includes(permission) ?? false;
}

/** La préférence du compte prime sur la langue du navigateur (RG-93). */
export function useLangueDuCompte(): void {
  const langue = useSession().data?.utilisateur?.langue;
  const { i18n } = useTranslation();
  const requetes = useQueryClient();

  useEffect(() => {
    if (langue && langue !== i18n.language) {
      enregistrerLangue(langue);
      void i18n.changeLanguage(langue);
      // Ce que le serveur a déjà envoyé est dans l'autre langue.
      void requetes.invalidateQueries({ predicate: ({ queryKey }) => queryKey[0] !== CLE_SESSION[0] });
    }
    // Seulement quand la préférence change : le sélecteur modifie la langue avant le compte.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [langue]);
}
