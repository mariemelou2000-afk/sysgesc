import { useTranslation } from 'react-i18next';
import { Page } from '../composants/Page';

interface Proprietes {
  essaiEnCours: boolean;
  onReessayer: () => void;
}

export function HorsLigne({ essaiEnCours, onReessayer }: Proprietes) {
  const { t } = useTranslation();

  return (
    <Page titre={t('hors_ligne.titre')}>
      <p>{t('hors_ligne.explication')}</p>
      <button type="button" disabled={essaiEnCours} onClick={onReessayer}>
        {t('hors_ligne.reessayer')}
      </button>
    </Page>
  );
}
