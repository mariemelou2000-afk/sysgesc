import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { ecrire, lire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { Definitions } from '../composants/Definitions';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tiroir } from '../composants/Tiroir';
import { CLE_ETABLISSEMENTS } from '../etablissements/api';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { MotDePasseDonne } from '../utilisateurs/MotDePasseDonne';
import type { Compte, EtatCompte } from './api';
import '../utilisateurs/textes';
import './textes';

interface Action {
  methode: 'POST' | 'DELETE';
  chemin: string;
  donnees?: unknown;
  fait?: 'suspendu' | 'leve' | 'reinitialise';
}

/** Le compte d'un établissement, vu par les agents de son périmètre (US-069, docs/14 §7). */
export function CompteEtablissement() {
  const { id = '' } = useParams();
  const { t } = useTranslation(['comptes', 'utilisateurs']);
  const requetes = useQueryClient();
  const adresse = `/etablissements/${id}/compte`;
  const cle = [...CLE_ETABLISSEMENTS, id, 'compte'];
  const { data, error } = useQuery({ queryKey: cle, queryFn: () => lire<EtatCompte>(adresse) });
  const action = useMutation({
    mutationFn: ({ methode, chemin, donnees }: Action) => ecrire<EtatCompte & { mot_de_passe_provisoire?: string }>(methode, adresse + chemin, donnees),
    onSuccess: (recu) => {
      // Le mot de passe ne reste pas en mémoire avec le compte.
      requetes.setQueryData(cle, { ...recu, mot_de_passe_provisoire: undefined });
    },
  });
  const fait = action.isSuccess ? action.variables.fait : undefined;

  return (
    <Page titre={data?.etablissement.nom ?? t('titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to={`/etablissements/${id}`}>
          {t('retour')}
        </Link>
      </p>
      <MessageErreur erreur={error ?? action.error} />
      <p role="status">{data ? fait && t(`fait.${fait}`) : !error && t('chargement')}</p>
      {data && !data.eligible && <p className="banniere">{t('ineligible')}</p>}
      {action.data?.mot_de_passe_provisoire && <MotDePasseDonne motDePasse={action.data.mot_de_passe_provisoire} />}
      {data && (data.compte ? <Contenu compte={data.compte} enCours={action.isPending} onAgir={action.mutate} /> : <p>{t('aucun')}</p>)}
    </Page>
  );
}

function Contenu({ compte, enCours, onAgir }: { compte: Compte; enCours: boolean; onAgir: (action: Action) => void }) {
  const { t, i18n } = useTranslation(['comptes', 'utilisateurs']);
  const date = (valeur: string) => formaterDate(new Date(valeur), i18n.language as Langue);

  return (
    <>
      <p className="etiquettes">
        <span className="etiquette">{t(`etat.${compte.etat}`)}</span>
      </p>
      {compte.motif_suspension && <p>{t('motif', { motif: compte.motif_suspension })}</p>}
      {compte.provisoire_expire_le && <p>{t('utilisateurs:fiche.provisoire', { date: date(compte.provisoire_expire_le) })}</p>}
      <Definitions
        lignes={[
          [t('champ.titulaire'), [compte.prenom, compte.nom].filter(Boolean).join(' ')],
          [
            t('champ.email'),
            <>
              {compte.email}
              <br />
              <span className="discret">{t(compte.email_verifie ? 'email_verifie' : 'email_non_verifie')}</span>
            </>,
          ],
          [t('champ.telephone'), compte.telephone],
          [t('champ.identite'), compte.identite_mode && compte.identite_le && t(`mode.${compte.identite_mode}`, { date: date(compte.identite_le) })],
          [t('champ.creation'), date(compte.cree_le)],
          [t('champ.connexion'), compte.derniere_connexion_le && date(compte.derniere_connexion_le)],
        ]}
      />
      <section className="suppression">
        <h2>{t('utilisateurs:acces.titre')}</h2>
        {compte.etat === 'ACTIF' && (
          <>
            <Tiroir
              titre={t('utilisateurs:provisoire.donner')}
              bouton={t('utilisateurs:provisoire.donner')}
              valider={t('utilisateurs:acces.confirmer')}
              desactive={enCours}
              onValider={() => {
                onAgir({ methode: 'POST', chemin: '/mot-de-passe-provisoire' });
              }}
            >
              <p>{t('utilisateurs:provisoire.aide')}</p>
            </Tiroir>
            <Tiroir
              titre={t('utilisateurs:acces.suspendre')}
              bouton={t('utilisateurs:acces.suspendre')}
              valider={t('utilisateurs:acces.suspendre')}
              desactive={enCours}
              onValider={(saisie) => {
                onAgir({ methode: 'POST', chemin: '/suspension', donnees: Object.fromEntries(saisie), fait: 'suspendu' });
              }}
            >
              <p>{t('utilisateurs:acces.suspendre_aide')}</p>
              <ZoneTexte libelle={t('utilisateurs:acces.motif')} name="motif" maxLength={500} required />
            </Tiroir>
          </>
        )}
        {compte.etat === 'SUSPENDU' && (
          <Tiroir
            titre={t('utilisateurs:acces.lever')}
            bouton={t('utilisateurs:acces.lever')}
            valider={t('utilisateurs:acces.confirmer')}
            desactive={enCours}
            onValider={() => {
              onAgir({ methode: 'DELETE', chemin: '/suspension', fait: 'leve' });
            }}
          >
            <p>{t('utilisateurs:acces.lever_aide')}</p>
          </Tiroir>
        )}
        <Tiroir
          titre={t('reinitialiser.action')}
          bouton={t('reinitialiser.action')}
          valider={t('utilisateurs:acces.confirmer')}
          desactive={enCours}
          onValider={() => {
            onAgir({ methode: 'DELETE', chemin: '', fait: 'reinitialise' });
          }}
        >
          <p>{t('reinitialiser.aide')}</p>
        </Tiroir>
      </section>
    </>
  );
}
