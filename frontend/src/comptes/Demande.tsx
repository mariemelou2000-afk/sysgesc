import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { ecrire, lire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tiroir } from '../composants/Tiroir';
import { formaterDate, formaterTaille } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { CLE_DEMANDES, DEMANDES, type DetailDemande } from './api';
import './textes';

type Decision = { chemin: 'approbation' } | { chemin: 'rejet'; motif: string };

/** Une demande manuelle : ce qui a été saisi, comparé au dossier, puis la décision (US-067, docs/14 §4). */
export function Demande() {
  const { id = '' } = useParams();
  const { t } = useTranslation('comptes');
  const requetes = useQueryClient();
  const adresse = `${DEMANDES}/${id}`;
  const cle = [...CLE_DEMANDES, id];
  const { data, error } = useQuery({ queryKey: cle, queryFn: () => lire<DetailDemande>(adresse) });
  const decision = useMutation({
    mutationFn: ({ chemin, ...donnees }: Decision) => ecrire<DetailDemande & { courriel_envoye?: boolean }>('POST', `${adresse}/${chemin}`, donnees),
    onSuccess: async (recue) => {
      requetes.setQueryData(cle, recue);
      await requetes.invalidateQueries({ queryKey: [...CLE_DEMANDES, 'page'], refetchType: 'none' });
    },
  });
  const fait = decision.isSuccess ? (decision.variables.chemin === 'rejet' ? 'rejet' : decision.data.courriel_envoye ? 'lien' : 'echec') : undefined;

  return (
    <Page titre={data?.etablissement.nom ?? t('demande.surtitre')} surtitre={t('demande.surtitre')}>
      <p>
        <Link className="lien" to={DEMANDES}>
          {t('demandes.retour')}
        </Link>
      </p>
      <MessageErreur erreur={error ?? decision.error} />
      <p role="status">{data ? fait && t(`demande.fait.${fait}`) : !error && t('chargement')}</p>
      {data && <Contenu demande={data} enCours={decision.isPending} onDecider={decision.mutate} />}
    </Page>
  );
}

function Contenu({ demande, enCours, onDecider }: { demande: DetailDemande; enCours: boolean; onDecider: (decision: Decision) => void }) {
  const { t, i18n } = useTranslation('comptes');
  const langue = i18n.language as Langue;
  const date = (valeur: string) => formaterDate(new Date(valeur), langue);
  const { statut, etablissement, demandeur, justificatif } = demande;
  const enAttente = statut === 'EN_ATTENTE';
  const compte = `/etablissements/${String(etablissement.id)}/compte`;

  return (
    <>
      <p className="etiquettes">
        <span className="etiquette">{t(`demande.statut.${statut}`)}</span>
      </p>
      {enAttente && <p>{t('demande.recue', { date: date(demande.cree_le), expiration: date(demande.expire_le) })}</p>}
      {demande.traite_le && (
        <p>{demande.traite_par ? t('demande.traitee', { date: date(demande.traite_le), agent: demande.traite_par }) : t('demande.close', { date: date(demande.traite_le) })}</p>
      )}
      {demande.motif && <p>{t('demande.motif', { motif: demande.motif })}</p>}
      {statut === 'APPROUVEE' && (
        <p>
          <Link className="lien" to={compte}>
            {t('demande.voir_compte')}
          </Link>
        </p>
      )}
      {enAttente && !demande.eligible && <p className="banniere">{t('ineligible')}</p>}
      {enAttente && demande.deja_un_compte && (
        <div className="banniere">
          <p>{t('demande.deja_un_compte')}</p>
          <p>
            <Link className="lien" to={compte}>
              {t('demande.voir_compte')}
            </Link>
          </p>
        </div>
      )}
      <h2>{t('demande.comparaison')}</h2>
      <Definitions
        lignes={demande.saisie.map(({ champ, valeur, concorde }) => [
          t(`demande.saisie.${champ}`),
          valeur && (
            <>
              {valeur}
              <br />
              <span className={concorde ? 'discret' : 'erreur'}>{t(concorde ? 'demande.concorde' : 'demande.differe')}</span>
            </>
          ),
        ])}
      />
      <p>
        <Link className="lien" to={`/etablissements/${String(etablissement.id)}`}>
          {t('demande.fiche')}
        </Link>
      </p>
      <h2>{t('demande.demandeur')}</h2>
      <Definitions
        lignes={[
          [t('champ.titulaire'), [demandeur.prenom, demandeur.nom].filter(Boolean).join(' ')],
          [t('champ.telephone'), demandeur.telephone && <a className="lien" href={`tel:${demandeur.telephone.replaceAll(' ', '')}`}>{demandeur.telephone}</a>],
          [t('champ.email'), demandeur.email],
          [
            t('demande.justificatif'),
            justificatif.efface ? t('demande.justificatif_efface') : <a key="justificatif" className="lien" href={`/api${DEMANDES}/${String(demande.id)}/justificatif`} download>
              {justificatif.nom} ({formaterTaille(justificatif.taille, langue)})
            </a>,
          ],
        ]}
      />
      {enAttente && (
        <>
          <h2>{t('demande.decision')}</h2>
          <p>{t('demande.consigne')}</p>
          <div className="actions">
            <Tiroir
              titre={t('demande.rejeter')}
              bouton={t('demande.rejeter')}
              valider={t('demande.rejeter')}
              desactive={enCours}
              onValider={(saisie) => {
                onDecider({ chemin: 'rejet', motif: saisie.get('motif') as string });
              }}
            >
              <p>{t('demande.rejeter_aide')}</p>
              <ZoneTexte libelle={t('demande.champ_motif')} name="motif" maxLength={500} required />
            </Tiroir>
            <Tiroir
              titre={t('demande.approuver')}
              bouton={t('demande.approuver')}
              valider={t('demande.approuver')}
              desactive={enCours || !demande.eligible || demande.deja_un_compte}
              onValider={() => {
                onDecider({ chemin: 'approbation' });
              }}
            >
              <p>{t('demande.approuver_aide', { email: demandeur.email })}</p>
            </Tiroir>
          </div>
        </>
      )}
    </>
  );
}
