import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation, useParams } from 'react-router';
import { ecrire } from '../api/client';
import { ZoneTexte } from '../composants/Champ';
import { MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tiroir } from '../composants/Tiroir';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { Etat } from './Affichage';
import { MotDePasseDonne } from './MotDePasseDonne';
import {
  CLE_UTILISATEURS,
  nomComplet,
  RACINE,
  useCompte,
  useOptions,
  type Compte,
  type Options,
  type Suite,
} from './api';
import { Droits, Identite, lireDroits, lireIdentite } from './Champs';
import './textes';

type Message = 'invite' | 'invitation_echouee' | 'enregistre';

export function FicheUtilisateur() {
  const { id = '' } = useParams();
  const { t } = useTranslation('utilisateurs');
  const { state } = useLocation() as { state: { filtres?: string; message?: Message } | null };
  const compte = useCompte(id);
  const options = useOptions();
  const erreur = compte.error ?? options.error;

  return (
    <Page titre={compte.data ? nomComplet(compte.data) : t('titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to={`/utilisateurs?${state?.filtres ?? ''}`}>
          {t('fiche.retour')}
        </Link>
      </p>
      <MessageErreur erreur={erreur} />
      {!erreur && !(compte.data && options.data) && <p role="status">{t('chargement')}</p>}
      {compte.data && options.data && (
        <Contenu key={id} compte={compte.data} options={options.data} arrivee={state?.message} />
      )}
    </Page>
  );
}

interface Proprietes {
  compte: Compte;
  options: Options;
  arrivee: Message | undefined;
}

function Contenu({ compte, options, arrivee }: Proprietes) {
  const { t, i18n } = useTranslation('utilisateurs');
  const date = (valeur: string) => formaterDate(new Date(valeur), i18n.language as Langue);
  const requetes = useQueryClient();
  const adresse = `${RACINE}/${String(compte.id)}`;
  const { modifier, suspendre, retablir, provisoire } = compte.droits;

  async function actualiser(recu: Suite) {
    // Le mot de passe ne reste pas en mémoire avec le compte.
    requetes.setQueryData([...CLE_UTILISATEURS, String(compte.id)], { ...recu, mot_de_passe_provisoire: undefined });
    await requetes.invalidateQueries({ queryKey: [...CLE_UTILISATEURS, 'page'], refetchType: 'none' });
  }
  const enregistrement = useMutation({
    mutationFn: (saisie: unknown) => ecrire<Compte>('PUT', adresse, saisie),
    onSuccess: actualiser,
  });
  const action = useMutation({
    mutationFn: ({ methode, chemin, donnees }: Action) =>
      ecrire<Suite>(methode, adresse + chemin, donnees),
    onSuccess: actualiser,
  });

  function enregistrer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    enregistrement.mutate({ ...lireIdentite(donnees), ...lireDroits(donnees) });
  }

  const envoi = action.data?.courriel_envoye;
  const message: Message | undefined = enregistrement.isSuccess
    ? 'enregistre'
    : envoi === undefined
      ? arrivee
      : envoi
        ? 'invite'
        : 'invitation_echouee';
  const agir = (methode: Action['methode'], chemin: string) => (saisie: FormData) => {
    enregistrement.reset();
    action.mutate({ methode, chemin, donnees: Object.fromEntries(saisie) });
  };

  return (
    <>
      <p role="status">{message && t(`message.${message}`)}</p>
      <p>
        <Etat compte={compte} />
      </p>
      {compte.motif_suspension && <p>{t('fiche.motif', { motif: compte.motif_suspension })}</p>}
      <p className="discret">
        {t('fiche.creation', {
          date: date(compte.cree_le),
          auteur: compte.cree_par ?? t('fiche.console'),
        })}
        {compte.derniere_connexion_le &&
          ` ${t('fiche.connexion', { date: date(compte.derniere_connexion_le) })}`}
      </p>
      {action.data?.mot_de_passe_provisoire && (
        <MotDePasseDonne motDePasse={action.data.mot_de_passe_provisoire} />
      )}
      {compte.provisoire_expire_le && (
        <p>{t('fiche.provisoire', { date: date(compte.provisoire_expire_le) })}</p>
      )}
      {!modifier && <p>{t('fiche.lecture_seule')}</p>}
      <form onSubmit={enregistrer}>
        <fieldset className="neutre" disabled={!modifier}>
          <h2>{t('etape.identite')}</h2>
          <Identite compte={compte} erreur={enregistrement.error} />
          <h2>{t('etape.droits')}</h2>
          <Droits compte={compte} erreur={enregistrement.error} options={options} />
          <MessageErreur erreur={enregistrement.error} />
        </fieldset>
        {modifier && (
          <div className="actions">
            <button type="submit" disabled={enregistrement.isPending}>
              {t('fiche.enregistrer')}
            </button>
          </div>
        )}
      </form>
      {(compte.etat === 'DESACTIVE' ? retablir : suspendre) && (
        <section className="suppression">
          <h2>{t('acces.titre')}</h2>
          <MessageErreur erreur={action.error} />
          {suspendre && compte.etat === 'ACTIF' && (
            <>
              <Tiroir
                titre={t('acces.reinitialiser')}
                bouton={t('acces.reinitialiser')}
                valider={t('acces.confirmer')}
                desactive={action.isPending}
                onValider={agir('POST', '/reinitialisation')}
              >
                <p>{t('acces.reinitialiser_aide', { email: compte.email })}</p>
              </Tiroir>
              {provisoire && (
                <Tiroir
                  titre={t('provisoire.donner')}
                  bouton={t('provisoire.donner')}
                  valider={t('acces.confirmer')}
                  desactive={action.isPending}
                  onValider={agir('POST', '/mot-de-passe-provisoire')}
                >
                  <p>{t('provisoire.aide')}</p>
                </Tiroir>
              )}
              <Tiroir
                titre={t('acces.suspendre')}
                bouton={t('acces.suspendre')}
                valider={t('acces.suspendre')}
                desactive={action.isPending}
                onValider={agir('POST', '/suspension')}
              >
                <p>{t('acces.suspendre_aide')}</p>
                <ZoneTexte libelle={t('acces.motif')} name="motif" maxLength={500} required />
              </Tiroir>
            </>
          )}
          {retablir && compte.etat === 'SUSPENDU' && (
            <Tiroir
              titre={t('acces.lever')}
              bouton={t('acces.lever')}
              valider={t('acces.confirmer')}
              desactive={action.isPending}
              onValider={agir('DELETE', '/suspension')}
            >
              <p>{t('acces.lever_aide')}</p>
            </Tiroir>
          )}
          {retablir && compte.etat === 'DESACTIVE' && (
            <Tiroir
              titre={t('acces.reactiver')}
              bouton={t('acces.reactiver')}
              valider={t('acces.confirmer')}
              desactive={action.isPending}
              onValider={agir('POST', '/reactivation')}
            >
              <p>{t('acces.reactiver_aide')}</p>
            </Tiroir>
          )}
          {suspendre && compte.etat !== 'DESACTIVE' && (
            <Tiroir
              titre={t('acces.desactiver')}
              bouton={t('acces.desactiver')}
              valider={t('acces.desactiver')}
              desactive={action.isPending}
              onValider={agir('DELETE', '')}
            >
              <p>{t('acces.desactiver_aide')}</p>
            </Tiroir>
          )}
        </section>
      )}
    </>
  );
}

interface Action {
  methode: 'POST' | 'DELETE';
  chemin: string;
  donnees: unknown;
}
