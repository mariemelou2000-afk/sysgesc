import { useTranslation } from 'react-i18next';
import { Page } from '../composants/Page';
import './textes';

const ARTICLES = ['objet', 'titulaire', 'exactitude', 'acces', 'donnees', 'journal'] as const;

/**
 * Texte provisoire [À CONFIRMER], limité à ce que prévoit la spécification.
 * À chaque changement : nouvelle valeur d'« app.inscription.conditions_version » (config/services.yaml).
 */
export function Conditions() {
  const { t } = useTranslation('inscription');
  return (
    <Page titre={t('conditions.titre')}>
      <p className="discret">{t('conditions.provisoire')}</p>
      <ol>
        {ARTICLES.map((article) => (
          <li key={article}>{t(`conditions.${article}`)}</li>
        ))}
      </ol>
    </Page>
  );
}
