import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { FormulaireConnexion } from '../composants/FormulaireConnexion';
import { Page } from '../composants/Page';
import { CLE_SESSION } from '../session/useSession';

export function Connexion() {
  const { t } = useTranslation();
  const requetes = useQueryClient();
  const naviguer = useNavigate();

  return (
    <Page titre={t('connexion.titre')}>
      <FormulaireConnexion
        onConnecte={(session) => {
          requetes.setQueryData(CLE_SESSION, session);
          return naviguer('/');
        }}
      />
      <p>
        <Link className="lien" to="/mot-de-passe/oublie">
          {t('connexion.oublie')}
        </Link>
      </p>
      <p>
        <Link className="lien" to="/inscription">
          {t('connexion.inscription')}
        </Link>
      </p>
    </Page>
  );
}
