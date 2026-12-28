import { useTranslation } from 'react-i18next';
import { Champ } from '../composants/Champ';
import { TiroirFiltres } from '../composants/TiroirFiltres';
import type { Langue } from '../i18n/langue';
import { useCatalogue } from './api';
import { EditeurFiltres } from './EditeurFiltres';
import type { Etat } from './etat';
import { FiltresEnregistres } from './FiltresEnregistres';
import { conditions, resumer, reunir, type Noeud } from './filtres';
import './textes';

interface Proprietes {
  etat: Etat;
  onChange: (changement: Partial<Etat>) => void;
}

/** Recherche par mots, tiroir de filtres et filtres actifs : communs à la liste et à la carte. */
export function BarreFiltres({ etat, onChange }: Proprietes) {
  const { t, i18n } = useTranslation('recherche');
  const { data: catalogue } = useCatalogue();
  const actives = conditions(etat.filtre);

  return (
    <>
      <div className="recherche">
        <form
          role="search"
          onSubmit={(evenement) => {
            evenement.preventDefault();
            const mots = new FormData(evenement.currentTarget).get('mots');
            onChange({ mots: typeof mots === 'string' ? mots.trim() : '' });
          }}
        >
          {/* La clé reprend les mots de l'adresse quand ils changent autrement (retour, « tout effacer »). */}
          <Champ key={etat.mots} libelle={t('mots')} name="mots" type="search" maxLength={200} defaultValue={etat.mots} />
          <button type="submit">{t('lancer')}</button>
        </form>
        {catalogue && (
          <TiroirFiltres
            nombreActifs={actives.length}
            onAppliquer={(saisie) => {
              const arbre = saisie.get('arbre');
              onChange({ filtre: typeof arbre === 'string' && arbre !== '' ? (JSON.parse(arbre) as Noeud) : null });
            }}
            onEffacer={() => {
              onChange({ filtre: null });
            }}
          >
            <EditeurFiltres catalogue={catalogue} filtre={etat.filtre} nom="arbre" />
          </TiroirFiltres>
        )}
        <FiltresEnregistres etat={etat} />
      </div>
      {etat.illisible && <p className="erreur" role="alert">{t('illisible')}</p>}
      {(actives.length > 0 || etat.mots !== '') && (
        <ul className="puces" aria-label={t('actifs')}>
          {etat.mots !== '' && (
            <Puce
              texte={etat.mots}
              onRetirer={() => {
                onChange({ mots: '' });
              }}
            />
          )}
          {actives.map((condition, rang) => (
            <Puce
              key={JSON.stringify(condition)}
              texte={resumer(condition, catalogue, t, i18n.language as Langue)}
              onRetirer={() => {
                onChange({ filtre: reunir(actives.filter((_, autre) => autre !== rang)) });
              }}
            />
          ))}
          <li>
            <button
              type="button"
              onClick={() => {
                onChange({ filtre: null, mots: '' });
              }}
            >
              {t('tout_effacer')}
            </button>
          </li>
        </ul>
      )}
    </>
  );
}

function Puce({ texte, onRetirer }: { texte: string; onRetirer: () => void }) {
  const { t } = useTranslation('recherche');
  return (
    <li>
      <button type="button" className="puce" aria-label={t('retirer', { filtre: texte })} onClick={onRetirer}>
        <span>{texte}</span>
      </button>
    </li>
  );
}
