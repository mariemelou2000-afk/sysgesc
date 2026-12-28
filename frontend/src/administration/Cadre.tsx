import { useTranslation } from 'react-i18next';
import { Link, Outlet, useLocation } from 'react-router';
import { usePermission } from '../session/useSession';
import { useSequenceInitialisee } from './api';
import './textes';

const SEQUENCE = '/administration/sequence';

/** Rappelle, sur tous les écrans d'administration, que la séquence reste à initialiser (US-017). */
export function Cadre() {
  const { t } = useTranslation('administration');
  const { data } = useSequenceInitialisee(usePermission('codification.gerer'));
  const { pathname } = useLocation();

  return (
    <>
      {data?.initialisee === false && pathname !== SEQUENCE && (
        <aside className="banniere" aria-label={t('sequence.titre')}>
          <p>{t('sequence.banniere')}</p>
          <Link className="lien" to={SEQUENCE}>
            {t('sequence.initialiser')}
          </Link>
        </aside>
      )}
      <Outlet />
    </>
  );
}
