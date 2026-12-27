import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Pagination } from '../composants/Pagination';
import { formaterDateHeure } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import {
  CLE_NOTIFICATIONS,
  CLE_PREFERENCES,
  RACINE,
  useNotifications,
  usePreferences,
  type Preference,
} from './api';
import './textes';

export function Notifications() {
  const { t, i18n } = useTranslation('notifications');
  const [parametres, setParametres] = useSearchParams();
  const { data, error } = useNotifications(Math.max(1, Number(parametres.get('page')) || 1));
  const requetes = useQueryClient();
  const lecture = useMutation({
    mutationFn: (chemin: string) => ecrire('POST', RACINE + chemin),
    onSettled: () => requetes.invalidateQueries({ queryKey: CLE_NOTIFICATIONS }),
  });

  return (
    <Page titre={t('titre')}>
      <MessageErreur erreur={error ?? lecture.error} />
      {!data && !error && <p role="status">{t('chargement')}</p>}
      {data?.notifications.length === 0 && <p>{t('vide')}</p>}
      {data && data.non_lues > 0 && (
        <p>
          <button
            type="button"
            disabled={lecture.isPending}
            onClick={() => {
              lecture.mutate('/lecture');
            }}
          >
            {t('tout_marquer')}
          </button>
        </p>
      )}
      <ul className="notifications">
        {data?.notifications.map(({ id, message, lien, lue, cree_le }) => {
          const lire = () => {
            if (!lue) {
              lecture.mutate(`/${String(id)}/lecture`);
            }
          };
          return (
            <li key={id} className={lue ? undefined : 'non-lue'}>
              <p className="discret">
                {formaterDateHeure(new Date(cree_le), i18n.language as Langue)}
                {!lue && <span className="etiquette attention">{t('nouvelle')}</span>}
              </p>
              <p>{message}</p>
              {lien && (
                <Link className="lien bouton" to={lien} onClick={lire}>
                  {t('ouvrir')}
                </Link>
              )}
              {!lue && (
                <button type="button" disabled={lecture.isPending} onClick={lire}>
                  {t('marquer')}
                </button>
              )}
            </li>
          );
        })}
      </ul>
      {data && (
        <Pagination
          page={data.page}
          pages={data.pages}
          onAller={(page) => {
            setParametres({ page: String(page) });
          }}
        />
      )}
      <Preferences />
    </Page>
  );
}

/** Absente tant qu'aucun type ne concerne l'utilisateur. */
function Preferences() {
  const { t } = useTranslation('notifications');
  const { data, error } = usePreferences();
  const requetes = useQueryClient();
  const reglage = useMutation({
    mutationFn: ({ type, canal, actif }: { type: string; canal: Canal; actif: boolean }) =>
      ecrire<Preference[]>('PUT', `${RACINE}/preferences/${type}/${canal.toUpperCase()}`, { actif }),
    onSuccess: (recues) => {
      requetes.setQueryData(CLE_PREFERENCES, recues);
    },
  });
  if (!error && !data?.length) {
    return null;
  }

  return (
    <section>
      <h2>{t('preferences.titre')}</h2>
      <p>{t('preferences.aide')}</p>
      <MessageErreur erreur={error ?? reglage.error} />
      {data?.map((preference) => (
        <fieldset key={preference.type}>
          <legend>{preference.libelle}</legend>
          {CANAUX.map((canal) => (
            <CaseACocher
              key={canal}
              libelle={t(`preferences.${canal}`)}
              checked={preference[canal]}
              disabled={reglage.isPending}
              onChange={({ target }) => {
                reglage.mutate({ type: preference.type, canal, actif: target.checked });
              }}
            />
          ))}
        </fieldset>
      ))}
    </section>
  );
}

const CANAUX = ['application', 'courriel'] as const;
type Canal = (typeof CANAUX)[number];
