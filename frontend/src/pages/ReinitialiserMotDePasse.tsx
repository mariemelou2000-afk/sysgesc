import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire } from '../api/client';
import { FormulaireMotDePasse } from '../composants/FormulaireMotDePasse';
import { Page } from '../composants/Page';
import { CLE_SESSION } from '../session/useSession';

export function ReinitialiserMotDePasse() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  // Le jeton suit « # » : le navigateur ne l'envoie jamais au serveur avec l'adresse.
  const jeton = useLocation().hash.slice(1);
  const changement = useMutation({
    mutationFn: (motDePasse: string) =>
      ecrire('POST', '/mot-de-passe/reinitialisation', { jeton, mot_de_passe: motDePasse }),
    onSuccess: () => requetes.invalidateQueries({ queryKey: CLE_SESSION }),
  });

  if (changement.isSuccess) {
    return (
      <Page titre={t('reinitialiser.titre')}>
        <p role="status">{t('reinitialiser.fait')}</p>
        <p>
          <Link className="lien" to="/connexion">{t('connexion.action')}</Link>
        </p>
      </Page>
    );
  }

  return (
    <Page titre={t('reinitialiser.titre')}>
      {jeton ? (
        <FormulaireMotDePasse erreur={changement.error} desactive={changement.isPending} onValider={changement.mutate} />
      ) : (
        <p role="alert">{t('reinitialiser.lien_incomplet')}</p>
      )}
      <p>
        <Link className="lien" to="/mot-de-passe/oublie">{t('reinitialiser.nouveau_lien')}</Link>
      </p>
    </Page>
  );
}
