import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire, lire } from '../api/client';
import { CaseACocher } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import './textes';

interface Delegation {
  id: number;
  direction: string;
  famille: string;
  actif: boolean;
}

const RACINE = '/admin/delegations';
const CLE = ['delegations'];

/** Directions autorisées à gérer les niveaux, options et spécialités de leur famille (RG-111). */
export function Delegations() {
  const { t } = useTranslation('administration');
  const { data, error } = useQuery({ queryKey: CLE, queryFn: () => lire<Delegation[]>(RACINE) });
  const requetes = useQueryClient();
  const reglage = useMutation({
    mutationFn: ({ id, actif }: { id: number; actif: boolean }) =>
      ecrire<Delegation[]>('PUT', `${RACINE}/${String(id)}`, { actif }),
    onSuccess: (recues) => {
      requetes.setQueryData(CLE, recues);
    },
  });

  return (
    <Page titre={t('delegations.titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      <p>{t('delegations.aide')}</p>
      <MessageErreur erreur={error ?? reglage.error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && (
        <fieldset>
          <legend>{t('delegations.legende')}</legend>
          {data.map(({ id, direction, famille, actif }) => (
            <CaseACocher
              key={id}
              libelle={t('delegations.ligne', { direction, famille })}
              checked={actif}
              disabled={reglage.isPending}
              onChange={({ target }) => {
                reglage.mutate({ id, actif: target.checked });
              }}
            />
          ))}
        </fieldset>
      )}
      <p role="status">{reglage.isSuccess && t('delegations.enregistre')}</p>
    </Page>
  );
}
