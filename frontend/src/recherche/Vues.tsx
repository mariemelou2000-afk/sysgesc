import { useTranslation } from 'react-i18next';
import { NavLink } from 'react-router';
import './textes';

/** Liste ou carte, avec la même recherche. */
export function Vues({ adresse }: { adresse: string }) {
  const { t } = useTranslation('recherche');
  return (
    <nav className="vues" aria-label={t('vues.titre')}>
      <NavLink end className="lien bouton" to={`/etablissements${adresse}`}>
        {t('vues.liste')}
      </NavLink>
      <NavLink className="lien bouton" to={`/etablissements/carte${adresse}`}>
        {t('vues.carte')}
      </NavLink>
    </nav>
  );
}
