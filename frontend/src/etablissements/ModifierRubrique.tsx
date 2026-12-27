import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams } from 'react-router';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import {
  CLE_ETABLISSEMENTS,
  enregistrerRubrique,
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
  const avecOptions = !(cle && rubrique(cle).sansListes);
  const options = useOptionsSaisie(avecOptions);
  const choix = avecOptions ? options.data : SANS_OPTIONS;
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const retour = `/etablissements/${id}`;

  const erreur = fiche.error ?? options.error;
  const permise = cle && fiche.data?.droits[rubrique(cle).droit];
  // La fiche peut être relue pendant la saisie : garder celle que le formulaire a montrée.
  const [affichee, setAffichee] = useState<Fiche>();
  if (!affichee && permise && choix) {
    setAffichee(fiche.data);
  }

  const enregistrement = useMutation({
    mutationFn: ({ lue, saisie }: { lue: Fiche; saisie: unknown }) => enregistrerRubrique(lue, demandee, saisie),
    onSuccess: async (recue, { lue }) => {
      const message = recue.modifie_le === lue.modifie_le ? 'inchange' : 'enregistre';
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      await naviguer(retour, { replace: true, state: { message } });
    },
  });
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
      {saisie && lire && affichee && (
        <form
          onSubmit={(evenement) => {
            evenement.preventDefault();
            enregistrement.mutate({ lue: affichee, saisie: lire(new FormData(evenement.currentTarget)) });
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
