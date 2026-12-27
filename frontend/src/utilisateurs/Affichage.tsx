import { useTranslation } from 'react-i18next';
import type { Compte } from './api';
import './textes';

export function Etat({ compte }: { compte: Compte }) {
  const { t } = useTranslation('utilisateurs');
  return (
    <span className="etiquettes">
      <span className={compte.etat === 'ACTIF' ? 'etiquette' : 'etiquette attention'}>
        {t(`etat.${compte.etat}`)}
      </span>
      {compte.derniere_connexion_le === null && (
        <span className="etiquette attention">{t('etat.jamais_connecte')}</span>
      )}
    </span>
  );
}

export function Perimetres({ compte }: { compte: Compte }) {
  const { t } = useTranslation('utilisateurs');
  if (compte.role === 'SUPER_ADMIN') {
    return t('perimetre.tout');
  }
  return (
    <span className="etiquettes">
      {compte.perimetres.map(({ direction, secteur, branche, global_lecture }) => {
        const parties = global_lecture
          ? [t('perimetre.global')]
          : [
              direction?.code,
              (secteur === 'PUBLIC' || secteur === 'PRIVE') && t(`secteur.${secteur}`),
              branche?.libelle,
            ];
        const texte = parties.filter(Boolean).join(', ');
        return (
          <span key={texte} className="etiquette">
            {texte}
          </span>
        );
      })}
    </span>
  );
}
