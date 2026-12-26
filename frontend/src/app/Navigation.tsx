import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { NavLink } from 'react-router';

export interface EntreeNavigation {
  adresse: string;
  libelle: string;
  icone: ReactNode;
}

/** Barre en bas de l'écran sur téléphone, sous l'en-tête à partir de 768 px. */
export function Navigation({ entrees }: { entrees: EntreeNavigation[] }) {
  const { t } = useTranslation();

  return (
    <nav className="navigation" aria-label={t('navigation.principale')}>
      {entrees.map(({ adresse, libelle, icone }) => (
        <NavLink key={adresse} to={adresse} end={adresse === '/'}>
          <svg viewBox="0 0 24 24" aria-hidden="true">
            {icone}
          </svg>
          {libelle}
        </NavLink>
      ))}
    </nav>
  );
}
