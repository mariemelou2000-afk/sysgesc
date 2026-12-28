import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { alleger } from '../api/image';
import { Champ, ChampFichier } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { SCANS_ACCEPTES } from '../composants/scans';
import { ChampPiege, resoudre } from './antirobot';
import { CLE_INSCRIPTION, useAvancement, type Avancement } from './api';
import { ChampsFinaux } from './ChampsFinaux';
import { Formulaire } from './Formulaire';
import './textes';

/** Page publique : demande examinée par un agent, avec un justificatif (US-067, docs/14 §4). */
export function DemandeManuelle() {
  const { t } = useTranslation('inscription');
  const avancement = useAvancement();
  const etat = avancement.data;

  return (
    <Page titre={t('demande.titre')}>
      <MessageErreur erreur={avancement.error} />
      {!etat && !avancement.error && <p role="status">{t('chargement')}</p>}
      {etat && (etat.demande_manuelle ? <Demande etat={etat} recuLe={avancement.dataUpdatedAt} /> : <p>{t('demande.indisponible')}</p>)}
      <p>
        <Link className="lien" to="/inscription">
          {t('demande.en_ligne')}
        </Link>
      </p>
    </Page>
  );
}

function Demande({ etat, recuLe }: { etat: Avancement; recuLe: number }) {
  const { t } = useTranslation('inscription');
  const { t: commun } = useTranslation();
  const requetes = useQueryClient();
  const confirmation = useRef<HTMLDivElement>(null);
  const envoi = useMutation({
    mutationFn: async (donnees: FormData) => {
      const fichier = donnees.get('fichier');
      if (fichier instanceof File && fichier.size > 0) {
        donnees.set('fichier', await alleger(fichier));
      }
      donnees.set('preuve', await resoudre(etat.defi, recuLe));
      return ecrire('POST', '/inscription/demande', donnees);
    },
    // Le défi a servi : il en faut un autre pour réessayer.
    onError: () => requetes.invalidateQueries({ queryKey: CLE_INSCRIPTION }),
  });
  useEffect(() => {
    if (envoi.isSuccess) {
      confirmation.current?.focus();
    }
  }, [envoi.isSuccess]);

  if (envoi.isSuccess) {
    return (
      <div ref={confirmation} tabIndex={-1} role="status">
        <p>{t('demande.envoyee', { email: envoi.variables.get('email') as string })}</p>
        <p>{t('demande.suite')}</p>
      </div>
    );
  }
  const erreur = (champ: string) => erreurDuChamp(envoi.error, champ);

  return (
    <Formulaire erreur={envoi.error} enCours={envoi.isPending} bouton={t('demande.envoyer')} onEnvoyer={envoi.mutate}>
      <p>{t('demande.explication')}</p>
      <h2>{t('demande.etablissement')}</h2>
      <Champ libelle={t('champ.matricule')} aide={t('aide.matricule')} name="matricule" autoCapitalize="characters" autoComplete="off" spellCheck={false} required maxLength={60} erreur={erreur('matricule')} />
      <Champ libelle={t('champ.nom')} name="nom" autoComplete="organization" required maxLength={200} erreur={erreur('nom')} />
      <Champ libelle={t('champ.chef')} aide={t('aide.chef')} name="chef" autoComplete="off" required maxLength={200} erreur={erreur('chef')} />
      <Champ libelle={t('champ.reference_facultative')} aide={t('aide.reference')} name="reference" autoComplete="off" maxLength={150} erreur={erreur('reference')} />
      <h2>{t('demande.vous')}</h2>
      <Champ libelle={t('champ.votre_nom')} name="demandeur_nom" autoComplete="family-name" required maxLength={100} erreur={erreur('demandeur_nom')} />
      <Champ libelle={t('champ.votre_prenom')} name="demandeur_prenom" autoComplete="given-name" maxLength={100} erreur={erreur('demandeur_prenom')} />
      <Champ libelle={commun('champ.email')} aide={t('aide.email_demande')} name="email" type="email" autoComplete="email" required maxLength={180} erreur={erreur('email')} />
      <Champ libelle={t('champ.telephone')} name="telephone" type="tel" autoComplete="tel" required maxLength={30} erreur={erreur('telephone')} />
      <ChampFichier libelle={t('champ.justificatif')} aide={t('aide.justificatif')} name="fichier" accept={SCANS_ACCEPTES} required erreur={erreur('fichier')} />
      <ChampPiege />
      <ChampsFinaux erreur={envoi.error} />
    </Formulaire>
  );
}
