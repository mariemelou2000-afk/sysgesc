import { useMutation } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';
import { telechargerFichier } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterDistance } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { FORMATS } from '../recherche/exports';
import { usePermission } from '../session/useSession';
import { MATRICE_MAXIMUM, RACINE_DISTANCES, useMatrice } from './api';
import './textes';

/** Tableau croisé des distances, de 2 à 20 établissements. */
export function MatriceDistances() {
  const { t, i18n } = useTranslation('distances');
  const langue = i18n.language as Langue;
  const [parametres] = useSearchParams();
  const ids = (parametres.get('etablissements') ?? '').split(',').map(Number).filter((id) => Number.isInteger(id) && id > 0);
  const possible = ids.length > 1 && ids.length <= MATRICE_MAXIMUM;
  const { data, error } = useMatrice(possible ? ids : []);
  const peutExporter = usePermission('etablissement.exporter');
  const export_ = useMutation({ mutationFn: (format: string) => telechargerFichier(`${RACINE_DISTANCES}/matrice.${format}`, { etablissements: ids }) });

  return (
    <Page titre={t('matrice.titre')} large>
      <p>
        <Link className="lien" to="/etablissements">
          {t('retour')}
        </Link>
      </p>
      <p>{t('matrice.explication', { maximum: MATRICE_MAXIMUM })}</p>
      {!possible && <p role="status">{t('matrice.taille', { maximum: MATRICE_MAXIMUM })}</p>}
      <MessageErreur erreur={error ?? export_.error} />
      {possible && !data && !error && <p role="status">{t('chargement')}</p>}
      {data && (
        <>
          {peutExporter && (
            <div className="actions-carte">
              {FORMATS.map((format) => (
                <button
                  key={format}
                  type="button"
                  disabled={export_.isPending}
                  onClick={() => {
                    export_.mutate(format);
                  }}
                >
                  {t(`matrice.${format}`)}
                </button>
              ))}
            </div>
          )}
          <Tableau
            titre={t('matrice.titre')}
            vide=""
            lignes={data.etablissements}
            cleLigne={({ id }) => id}
            colonnes={[
              { cle: 'nom', titre: t('matrice.etablissement'), contenu: ({ nom }) => nom },
              ...data.etablissements.map(({ id, nom }, colonne) => ({
                cle: String(id),
                titre: nom,
                contenu: (ligne: (typeof data.etablissements)[number]) =>
                  ligne.id === id ? '–' : formaterDistance(data.distances[data.etablissements.indexOf(ligne)]?.[colonne] ?? 0, langue),
              })),
            ]}
          />
        </>
      )}
    </Page>
  );
}
