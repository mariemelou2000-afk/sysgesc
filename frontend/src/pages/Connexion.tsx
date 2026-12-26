import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { connecter } from '../api/client';
import { Champ } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_SESSION } from '../session/useSession';

export function Connexion() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  const naviguer = useNavigate();
  const connexion = useMutation({
    mutationFn: (donnees: FormData) =>
      connecter(donnees.get('email') as string, donnees.get('mot_de_passe') as string),
    onSuccess: async (session) => {
      requetes.setQueryData(CLE_SESSION, session);
      await naviguer('/');
    },
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    connexion.mutate(new FormData(evenement.currentTarget));
  }

  return (
    <Page titre={t('connexion.titre')}>
      <form onSubmit={envoyer}>
        <MessageErreur erreur={connexion.error} />
        <Champ libelle={t('champ.email')} name="email" type="email" autoComplete="username" required />
        <Champ
          libelle={t('champ.mot_de_passe')}
          name="mot_de_passe"
          type="password"
          autoComplete="current-password"
          required
        />
        <button type="submit" disabled={connexion.isPending}>
          {t('connexion.action')}
        </button>
      </form>
      <p>
        <Link className="lien" to="/mot-de-passe/oublie">{t('connexion.oublie')}</Link>
      </p>
    </Page>
  );
}
