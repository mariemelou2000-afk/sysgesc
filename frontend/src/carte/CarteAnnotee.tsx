import { lazy, Suspense, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { useCarte } from '../etablissements/api';
import type { ProprietesCarte } from './CarteInteractive';
import './textes';

const Chargee = lazy<typeof import('./CarteInteractive').default>(() => import('./CarteInteractive').catch(() => ({ default: CarteAbsente })));

function CarteAbsente() {
  const { t } = useTranslation('carte');
  return <p>{t('absente')}</p>;
}

interface Proprietes extends Omit<ProprietesCarte, 'reglages' | 'satellite'> {
  /** Commandes au-dessus de la carte, gardées en plein écran. */
  outils?: ReactNode;
}

/** Grande carte, avec le choix du fond, le plein écran et la mention de la source. */
export function CarteAnnotee({ outils, ...proprietes }: Proprietes) {
  const { t } = useTranslation('carte');
  const { data: reglages, isError } = useCarte();
  const [satellite, setSatellite] = useState(false);
  const [agrandie, setAgrandie] = useState(false);
  if (!reglages) {
    return <p role="status">{t(isError ? 'absente' : 'chargement')}</p>;
  }
  const source = satellite && reglages.satellite ? reglages.satellite : reglages;
  return (
    // En CSS : tous les téléphones n'offrent pas le plein écran du navigateur.
    <div
      className={agrandie ? 'cadre-carte agrandie' : 'cadre-carte'}
      onKeyDown={({ key }) => {
        if (key === 'Escape') {
          setAgrandie(false);
        }
      }}
    >
      <div className="outils-carte">
        {outils}
        {reglages.satellite && (
          <button
            type="button"
            aria-pressed={satellite}
            onClick={() => {
              setSatellite(!satellite);
            }}
          >
            {t('satellite')}
          </button>
        )}
        <button
          type="button"
          aria-pressed={agrandie}
          onClick={() => {
            setAgrandie(!agrandie);
          }}
        >
          {t(agrandie ? 'reduire' : 'plein_ecran')}
        </button>
      </div>
      <Suspense fallback={<div className="carte" />}>
        <Chargee {...proprietes} reglages={reglages} satellite={satellite} />
      </Suspense>
      <a className="lien" href={source.source_adresse} target="_blank" rel="noopener noreferrer">
        {source.source}
      </a>
    </div>
  );
}
