import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Champ } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import type { Ligne } from '../recherche/api';
import { chercherPlaces } from './api';
import './textes';

const AFFICHES = 10;

/** Recherche un établissement par son nom ou son matricule, puis le choisit. */
export function ChoixEtablissement({ onChoisir }: { onChoisir: (choisi: Ligne) => void }) {
  const { t } = useTranslation('distances');
  const { mutate, data, error, isPending, reset } = useMutation({ mutationFn: chercherPlaces });
  return (
    <div className="choix-etablissement">
      <form
        role="search"
        onSubmit={(evenement) => {
          evenement.preventDefault();
          const mots = new FormData(evenement.currentTarget).get('mots');
          mutate(typeof mots === 'string' ? mots : '');
        }}
      >
        <Champ libelle={t('choix.mots')} name="mots" type="search" maxLength={200} required />
        <button type="submit" disabled={isPending}>
          {t('choix.chercher')}
        </button>
      </form>
      <MessageErreur erreur={error} />
      <p role="status">
        {data?.total === 0 && t('choix.aucun')}
        {data && data.total > AFFICHES && t('choix.trop')}
      </p>
      {data && (
        <ul className="choix-lignes">
          {data.lignes.slice(0, AFFICHES).map((ligne) => (
            <li key={ligne.id}>
              <button
                type="button"
                onClick={() => {
                  onChoisir(ligne);
                  reset();
                }}
              >
                {[ligne.nom, ligne.matricule, ligne.valeurs['ARRONDISSEMENT']].filter(Boolean).join(', ')}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
