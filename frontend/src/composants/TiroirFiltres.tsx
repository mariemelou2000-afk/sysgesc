import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Tiroir } from './Tiroir';

interface Proprietes {
  nombreActifs: number;
  onAppliquer: (filtres: FormData) => void;
  onEffacer: () => void;
  /** Champs de filtre, avec leur valeur actuelle en « defaultValue ». */
  children: ReactNode;
}

export function TiroirFiltres({ nombreActifs, onAppliquer, onEffacer, children }: Proprietes) {
  const { t } = useTranslation();

  return (
    <Tiroir
      titre={t('filtres.titre')}
      bouton={nombreActifs > 0 ? t('filtres.actifs', { nombre: nombreActifs }) : t('filtres.titre')}
      onValider={onAppliquer}
      valider={t('filtres.appliquer')}
      autre={{ libelle: t('filtres.effacer'), onClick: onEffacer }}
    >
      {children}
    </Tiroir>
  );
}
