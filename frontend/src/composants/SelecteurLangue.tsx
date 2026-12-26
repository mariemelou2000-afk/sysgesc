import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { enregistrerLangue, LANGUES, type Langue } from '../i18n/langue';

export function SelecteurLangue() {
  const { t, i18n } = useTranslation();
  const requetes = useQueryClient();

  async function choisir(langue: Langue) {
    enregistrerLangue(langue);
    await i18n.changeLanguage(langue);
    // Les libellés et messages venant du serveur dépendent de la langue.
    await requetes.invalidateQueries();
  }

  return (
    <div className="selecteur-langue" role="group" aria-label={t('langue.choisir')}>
      {LANGUES.map((langue) => (
        <button
          key={langue}
          type="button"
          lang={langue}
          aria-pressed={i18n.language === langue}
          onClick={() => void choisir(langue)}
        >
          {t(`langue.${langue}`)}
        </button>
      ))}
    </div>
  );
}
