import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import './textes';

/** Toujours les mêmes issues, quelle que soit la cause : le message ne dit pas ce qui est faux (RG-124). */
export function Issues({ demandeManuelle }: { demandeManuelle: boolean }) {
  const { t } = useTranslation('inscription');
  return (
    <ul className="issues">
      <li>
        <Link className="lien" to="/mot-de-passe/oublie">
          {t('mot_de_passe_oublie')}
        </Link>
      </li>
      {demandeManuelle && (
        <li>
          <Link className="lien" to="/inscription/demande">
            {t('demande.lien')}
          </Link>
        </li>
      )}
    </ul>
  );
}
