import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams } from 'react-router';
import { ecrire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import {
  CLE_ETABLISSEMENTS,
  RACINE,
  useFiche,
  useOptionsSaisie,
  type Fiche,
  type OptionsSaisie,
} from './api';
import { estRubrique, rubrique } from './rubriques';
import './textes';

const SANS_OPTIONS = {} as OptionsSaisie;

export function ModifierRubrique() {
  const { id = '', rubrique: demandee = '' } = useParams();
  const { t } = useTranslation('etablissements');
  const cle = estRubrique(demandee) ? demandee : undefined;
  const fiche = useFiche(id);
  // Un compte d'établissement modifie ses contacts, qui n'ont pas de listes.
  const avecOptions = cle !== 'contacts';
  const options = useOptionsSaisie(avecOptions);
  const choix = avecOptions ? options.data : SANS_OPTIONS;
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const retour = `/etablissements/${id}`;

  const enregistrement = useMutation({
    mutationFn: (saisie: unknown) => ecrire<Fiche>('PUT', `${RACINE}/${id}/${demandee}`, saisie),
    onSuccess: async () => {
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      await naviguer(retour, { replace: true, state: { message: 'enregistre' } });
    },
  });
  const erreur = fiche.error ?? options.error;
  const permise = cle && fiche.data?.droits[rubrique(cle).droit];
  const lire = cle && rubrique(cle).lire;
  const saisie =
    cle && permise && choix && fiche.data
      ? rubrique(cle).saisie({
          fiche: fiche.data,
          options: choix,
          erreur: enregistrement.error,
          onFiche: (changee) => {
            requetes.setQueryData([...CLE_ETABLISSEMENTS, id], changee);
          },
        })
      : undefined;

  return (
    <Page titre={cle ? t(`rubrique.${cle}`) : t('titre')} surtitre={fiche.data?.nom ?? t('titre')}>
      <MessageErreur erreur={erreur} />
      {!erreur && !(fiche.data && choix) && <p role="status">{t('chargement')}</p>}
      {fiche.data && !permise && <p>{t('fiche.lecture_seule')}</p>}
      {saisie && lire && (
        <form
          onSubmit={(evenement) => {
            evenement.preventDefault();
            enregistrement.mutate(lire(new FormData(evenement.currentTarget)));
          }}
        >
          {saisie}
          <MessageErreur erreur={enregistrement.error} />
          <div className="actions">
            <Link className="lien bouton" to={retour} replace>
              {t('annuler')}
            </Link>
            <button type="submit" disabled={enregistrement.isPending}>
              {t('enregistrer')}
            </button>
          </div>
        </form>
      )}
      {!lire && saisie}
      {fiche.data && !(permise && lire) && (
        <Link className="lien" to={retour}>
          {t('fiche.retour_fiche')}
        </Link>
      )}
    </Page>
  );
}
