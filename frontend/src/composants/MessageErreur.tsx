import { useTranslation } from 'react-i18next';
import { ErreurApi } from '../api/client';

/** Message général d'un envoi refusé ; les erreurs de champ s'affichent sous leur champ. */
export function MessageErreur({ erreur }: { erreur: Error | null }) {
  const { t } = useTranslation();
  if (!erreur) {
    return null;
  }

  const message = erreur instanceof ErreurApi ? erreur.message : '';
  return (
    <p role="alert" className="erreur">
      {message || t('erreur.reseau')}
    </p>
  );
}

export function erreurDuChamp(erreur: Error | null, champ: string): string | undefined {
  return erreur instanceof ErreurApi
    ? erreur.violations.find((violation) => violation.champ === champ)?.message
    : undefined;
}
