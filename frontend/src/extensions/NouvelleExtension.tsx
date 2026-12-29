import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';
import { lire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_EXTENSIONS, EXTENSIONS, type ListeExtensions } from './api';
import { FormulaireExtension } from './FormulaireExtension';
import './textes';

export function NouvelleExtension() {
  const { t } = useTranslation('extensions');
  const naviguer = useNavigate();
  const { data, error } = useQuery({ queryKey: CLE_EXTENSIONS, queryFn: () => lire<ListeExtensions>(EXTENSIONS) });

  return (
    <Page titre={t('nouvelle')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to={EXTENSIONS}>
          {t('retour')}
        </Link>
      </p>
      <p>{t('saisie.explication')}</p>
      <MessageErreur erreur={error} />
      {data ? (
        <FormulaireExtension
          natures={data.natures}
          onEnregistree={({ id }) => {
            void naviguer(`${EXTENSIONS}/${String(id)}`, { replace: true, state: { message: 'enregistree' } });
          }}
        />
      ) : (
        !error && <p role="status">{t('chargement')}</p>
      )}
    </Page>
  );
}
