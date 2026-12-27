import { lazy, Suspense, type ComponentProps } from 'react';
import { useTranslation } from 'react-i18next';
import { useCarte } from './api';
import type Carte from './Carte';
import './textes';

// Sans réseau, le reste de l'écran doit rester utilisable : les coordonnées se saisissent sans carte.
const CarteChargee = lazy<typeof Carte>(() => import('./Carte').catch(() => ({ default: CarteAbsente })));

function CarteAbsente() {
  const { t } = useTranslation('etablissements');
  return <p>{t('position.carte_absente')}</p>;
}

/** Carte et mention de sa source. */
export function CarteDifferee(proprietes: Omit<ComponentProps<typeof Carte>, 'reglages'>) {
  const { t } = useTranslation('etablissements');
  const { data: reglages, isError } = useCarte();
  if (!reglages) {
    return <p role="status">{isError ? t('position.carte_absente') : t('chargement')}</p>;
  }
  return (
    <>
      <Suspense fallback={<div className="carte" />}>
        <CarteChargee {...proprietes} reglages={reglages} />
      </Suspense>
      <a className="lien" href={reglages.source_adresse} target="_blank" rel="noopener noreferrer">
        {reglages.source}
      </a>
    </>
  );
}
