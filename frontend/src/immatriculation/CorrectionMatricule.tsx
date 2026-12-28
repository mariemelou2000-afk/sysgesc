import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams } from 'react-router';
import { texte } from '../administration/saisie';
import { ecrire, lire } from '../api/client';
import { CaseACocher, Champ, ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_ETABLISSEMENTS, RACINE } from '../etablissements/api';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import './textes';

type Bloc = 'localisation' | 'ordre' | 'type' | 'sous_systeme' | 'mode' | 'cycles';

export interface Apercu {
  matricule: string;
  propose: string;
  annee: number;
  /** Code attribué, code que donne la fiche aujourd'hui, et partie recalculée ou non dans « propose ». */
  blocs: { bloc: Bloc; actuel: string | null; fiche: string | null; corrige: boolean }[];
  /** De la plus récente à la plus ancienne. */
  historique: { id: number; ancien: string; nouveau: string; motif: string; auteur: string; le: string }[];
}

/** Recalcule d'après la fiche corrigée les seules parties fausses du matricule (US-042). Réservé au super-administrateur. */
export function CorrectionMatricule() {
  const { id = '' } = useParams();
  const { t, i18n } = useTranslation('immatriculation');
  const adresse = `${RACINE}/${id}/matricule`;
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const [parametres, setParametres] = useState('');
  const { data, error, isFetching } = useQuery({
    queryKey: [...CLE_ETABLISSEMENTS, id, 'matricule', parametres],
    queryFn: () => lire<Apercu>(parametres ? `${adresse}?${parametres}` : adresse),
    placeholderData: keepPreviousData,
    gcTime: 0,
  });
  const correction = useMutation({
    mutationFn: (saisie: { matricule: string; annee: number; motif: string; blocs: Bloc[] }) => ecrire('POST', adresse, saisie),
    onSuccess: async () => {
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      await naviguer(`/etablissements/${id}`, { replace: true, state: { message: 'enregistre' } });
    },
    // Le calcul a pu changer depuis l'aperçu.
    onError: () => requetes.invalidateQueries({ queryKey: [...CLE_ETABLISSEMENTS, id, 'matricule'] }),
  });

  function calculer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    correction.reset();
    const saisie = new FormData(evenement.currentTarget);
    setParametres(new URLSearchParams([['annee', texte(saisie, 'annee')], ...saisie.getAll('blocs').flatMap((bloc) => (typeof bloc === 'string' ? [['blocs[]', bloc]] : []))]).toString());
  }

  function confirmer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    if (data) {
      correction.mutate({
        matricule: data.propose,
        annee: data.annee,
        motif: texte(new FormData(evenement.currentTarget), 'motif'),
        blocs: data.blocs.filter(({ corrige }) => corrige).map(({ bloc }) => bloc),
      });
    }
  }

  // Un code absent de la fiche ne peut rien remplacer.
  const differents = data?.blocs.filter(({ actuel, fiche }) => fiche !== null && fiche !== actuel) ?? [];

  return (
    <Page titre={t('correction.titre')}>
      <p>
        <Link className="lien" to={`/etablissements/${id}`}>
          {t('correction.retour')}
        </Link>
      </p>
      <p>{t('correction.aide')}</p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('correction.chargement')}</p>}
      {data && (
        <>
          <form onSubmit={calculer}>
            {differents.length > 0 ? (
              <fieldset>
                <legend>{t('correction.blocs')}</legend>
                <p>{t('correction.blocs_aide')}</p>
                {differents.map(({ bloc, actuel, fiche, corrige }) => (
                  <CaseACocher
                    key={bloc}
                    name="blocs"
                    value={bloc}
                    defaultChecked={corrige}
                    libelle={t('correction.bloc_change', { bloc: t(`correction.bloc.${bloc}`), actuel: actuel ?? t('correction.inconnu'), fiche })}
                  />
                ))}
              </fieldset>
            ) : (
              <p>{t('correction.blocs_identiques')}</p>
            )}
            <Champ
              libelle={t('correction.annee')}
              name="annee"
              type="number"
              inputMode="numeric"
              min={1900}
              step={1}
              autoComplete="off"
              defaultValue={data.annee}
              required
              erreur={erreurDuChamp(error, 'annee')}
            />
            <div className="barre-outils">
              <button type="submit" disabled={isFetching}>
                {t('correction.calculer')}
              </button>
            </div>
          </form>
          <div role="status">
            <Definitions
              lignes={[
                [t('correction.actuel'), data.matricule],
                [t('correction.propose'), <strong key="propose">{data.propose}</strong>],
              ]}
            />
            {data.propose === data.matricule && <p>{t('correction.inchange')}</p>}
          </div>
          {data.propose !== data.matricule && !error && (
            <form onSubmit={confirmer}>
              <ZoneTexte
                libelle={t('correction.motif')}
                aide={t('correction.motif_aide')}
                name="motif"
                maxLength={1000}
                required
                erreur={erreurDuChamp(correction.error, 'motif')}
              />
              <MessageErreur erreur={correction.error} />
              <div className="actions">
                <button type="submit" className="danger" disabled={correction.isPending || isFetching}>
                  {t('correction.confirmer')}
                </button>
              </div>
            </form>
          )}
          {data.historique.length > 0 && (
            <section>
              <h2>{t('correction.historique')}</h2>
              <Definitions
                lignes={data.historique.map((ligne) => [
                  formaterDate(new Date(ligne.le), i18n.language as Langue),
                  <div key={ligne.id}>
                    <p>{t('correction.ligne', ligne)}</p>
                    <p className="multiligne">{ligne.motif}</p>
                  </div>,
                ])}
              />
            </section>
          )}
        </>
      )}
    </Page>
  );
}
