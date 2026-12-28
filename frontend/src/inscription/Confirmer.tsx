import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import './textes';

/** Lien reçu par courriel. Un bouton : certains antivirus ouvrent les liens avant leur destinataire. */
export function Confirmer() {
  const { t } = useTranslation('inscription');
  const { t: commun } = useTranslation();
  const jeton = useLocation().hash.slice(1);
  const activation = useMutation({ mutationFn: () => ecrire('POST', '/inscription/confirmation', { jeton }) });

  if (activation.isSuccess) {
    return (
      <Page titre={t('activation.titre')}>
        <p role="status">{t('activation.faite')}</p>
        <p>
          <Link className="lien" to="/connexion">
            {commun('connexion.action')}
          </Link>
        </p>
      </Page>
    );
  }
  return (
    <Page titre={t('activation.titre')}>
      <MessageErreur erreur={activation.error} />
      {jeton ? (
        <>
          <p>{t('activation.explication')}</p>
          <button
            type="button"
            disabled={activation.isPending}
            onClick={() => {
              activation.mutate();
            }}
          >
            {t('activation.action')}
          </button>
        </>
      ) : (
        <p role="alert">{t('activation.lien_incomplet')}</p>
      )}
      <p>
        <Link className="lien" to="/inscription">
          {t('activation.recommencer')}
        </Link>
      </p>
    </Page>
  );
}
