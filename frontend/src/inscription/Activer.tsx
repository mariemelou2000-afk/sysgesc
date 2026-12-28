import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router';
import { ecrire } from '../api/client';
import { FormulaireMotDePasse } from '../composants/FormulaireMotDePasse';
import { Page } from '../composants/Page';
import './textes';

/** Lien reçu après une demande approuvée : choisir son mot de passe active le compte (US-067). */
export function Activer() {
  const { t } = useTranslation('inscription');
  const { t: commun } = useTranslation();
  const jeton = useLocation().hash.slice(1);
  const activation = useMutation({ mutationFn: (motDePasse: string) => ecrire('POST', '/inscription/activation', { jeton, mot_de_passe: motDePasse }) });

  return (
    <Page titre={t('activation.titre')}>
      {activation.isSuccess ? (
        <>
          <p role="status">{t('activation.faite')}</p>
          <p>
            <Link className="lien" to="/connexion">
              {commun('connexion.action')}
            </Link>
          </p>
        </>
      ) : jeton ? (
        <>
          <p>{t('activation.mot_de_passe')}</p>
          <FormulaireMotDePasse erreur={activation.error} desactive={activation.isPending} onValider={activation.mutate} />
        </>
      ) : (
        <p role="alert">{t('activation.lien_incomplet')}</p>
      )}
    </Page>
  );
}
