import { useMutation } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { Champ } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';

export function MotDePasseOublie() {
  const { t } = useTranslation();
  const demande = useMutation({
    mutationFn: (email: string) => ecrire<unknown>('POST', '/mot-de-passe/demande', { email }),
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    demande.mutate(new FormData(evenement.currentTarget).get('email') as string);
  }

  return (
    <Page titre={t('oublie.titre')}>
      {demande.isSuccess ? (
        <p role="status">{t('oublie.envoye')}</p>
      ) : (
        <form onSubmit={envoyer}>
          <MessageErreur erreur={demande.error} />
          <p>{t('oublie.explication')}</p>
          <Champ
            libelle={t('champ.email')}
            name="email"
            type="email"
            autoComplete="username"
            required
            erreur={erreurDuChamp(demande.error, 'email')}
          />
          <button type="submit" disabled={demande.isPending}>
            {t('oublie.action')}
          </button>
        </form>
      )}
      <p>
        <Link className="lien" to="/connexion">{t('connexion.retour')}</Link>
      </p>
    </Page>
  );
}
