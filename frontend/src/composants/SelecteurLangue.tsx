import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ecrire, type Session } from '../api/client';
import { enregistrerLangue, LANGUES, type Langue } from '../i18n/langue';
import { CLE_SESSION } from '../session/useSession';

export function SelecteurLangue() {
  const { t, i18n } = useTranslation();
  const requetes = useQueryClient();

  async function choisir(langue: Langue) {
    enregistrerLangue(langue);
    await i18n.changeLanguage(langue);
    if (requetes.getQueryData<Session>(CLE_SESSION)?.utilisateur) {
      try {
        requetes.setQueryData(CLE_SESSION, await ecrire<Session>('PUT', '/session/langue', { langue }));
      } catch {
        // L'affichage a changé ; la préférence du compte sera enregistrée au prochain choix.
        return;
      }
    }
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
