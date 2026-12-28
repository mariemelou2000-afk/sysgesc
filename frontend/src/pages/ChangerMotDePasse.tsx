import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ecrire, type Session } from '../api/client';
import { FormulaireMotDePasse } from '../composants/FormulaireMotDePasse';
import { Page } from '../composants/Page';
import { CLE_SESSION } from '../session/useSession';

/** Mot de passe provisoire (US-026) : remplace tout autre écran, que le serveur refuserait. */
export function ChangerMotDePasse() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  const changement = useMutation({
    mutationFn: (motDePasse: string) => ecrire<Session>('PUT', '/session/mot-de-passe', { mot_de_passe: motDePasse }),
    onSuccess: async (session) => {
      requetes.setQueryData(CLE_SESSION, session);
      await requetes.invalidateQueries();
    },
  });

  return (
    <Page titre={t('reinitialiser.titre')}>
      <p>{t('provisoire.explication')}</p>
      <FormulaireMotDePasse erreur={changement.error} desactive={changement.isPending} onValider={changement.mutate} />
    </Page>
  );
}
