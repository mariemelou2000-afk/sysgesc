import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { useSession } from '../session/useSession';
import { useNonLues } from './api';

/** Présente sur tous les écrans d'un utilisateur connecté. */
export function Cloche() {
  return useSession().data?.utilisateur ? <Badge /> : null;
}

function Badge() {
  const { t } = useTranslation();
  const total = useNonLues();
  const nombre = total > 99 ? '99+' : String(total);
  return (
    <Link
      className="cloche"
      to="/notifications"
      aria-label={total ? t('notifications.non_lues', { nombre }) : t('notifications.titre')}
    >
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M6 17V10a6 6 0 0 1 12 0v7l2 2H4zM10 21h4" />
      </svg>
      {total > 0 && <span className="badge">{nombre}</span>}
    </Link>
  );
}
