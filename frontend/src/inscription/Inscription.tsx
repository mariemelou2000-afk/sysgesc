import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ErreurApi, ecrire } from '../api/client';
import { Champ } from '../composants/Champ';
import { Etapes } from '../composants/Etapes';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { ChampPiege, resoudre } from './antirobot';
import { CLE_INSCRIPTION, useAvancement, type Avancement } from './api';
import { ChampsFinaux } from './ChampsFinaux';
import { Formulaire } from './Formulaire';
import { Issues } from './Issues';
import './textes';

/** Page publique : un établissement crée lui-même son compte (US-066, docs/14 §3). */
export function Inscription() {
  const { t } = useTranslation('inscription');
  const requetes = useQueryClient();
  const avancement = useAvancement();
  const [envoyeA, setEnvoyeA] = useState<string>();
  const [interruption, setInterruption] = useState<Error | null>(null);
  const titre = useRef<HTMLHeadingElement>(null);
  const precedente = useRef<string>(undefined);

  const etat = avancement.data;
  const etape = envoyeA === undefined ? etat?.etape : 'confirmation';
  // La nouvelle étape est annoncée et affichée depuis le haut.
  useEffect(() => {
    if (precedente.current !== undefined && etape !== precedente.current) {
      titre.current?.focus({ preventScroll: true });
      window.scrollTo({ top: 0 });
    }
    precedente.current = etape;
  }, [etape]);

  function suivre(recu: Avancement) {
    setInterruption(null);
    requetes.setQueryData(CLE_INSCRIPTION, recu);
  }
  /** Parcours interrompu par le serveur : revenir où il en est, avec le message. */
  async function surveiller(erreur: Error) {
    if (erreur instanceof ErreurApi && (erreur.statut === 409 || erreur.cle === 'inscription.refusee')) {
      setInterruption(erreur);
      await requetes.invalidateQueries({ queryKey: CLE_INSCRIPTION });
    }
  }

  if (!etat || !etape) {
    return (
      <Page titre={t('titre')}>
        {avancement.error ? <MessageErreur erreur={avancement.error} /> : <p role="status">{t('chargement')}</p>}
      </Page>
    );
  }
  const etapes = (['identification', 'code', 'compte', 'confirmation'] as const).filter((e) => e !== 'code' || etat.code_requis);

  return (
    <Page titre={t('titre')}>
      <Etapes titres={etapes.map((e) => t(`etape.${e}`))} courante={etapes.indexOf(etape)} />
      <h2 ref={titre} tabIndex={-1}>
        {t(`etape.${etape}`)}
      </h2>
      {etape === 'identification' && <MessageErreur erreur={interruption} />}
      {etape === 'identification' && <Identification etat={etat} recuLe={avancement.dataUpdatedAt} onSuivante={suivre} />}
      {etape === 'code' && <Code contact={etat.contact ?? ''} onSuivante={suivre} onErreur={surveiller} />}
      {/* L'adresse du dossier est peut-être celle d'une personne partie. */}
      {etape === 'code' && etat.demande_manuelle && (
        <p>
          <Link className="lien" to="/inscription/demande">
            {t('demande.lien')}
          </Link>
        </p>
      )}
      {/* Masqué après l'envoi : pour corriger une adresse, la saisie est encore là. */}
      {(etape === 'compte' || etape === 'confirmation') && (
        <div hidden={etape === 'confirmation'}>
          <Compte onEnvoye={setEnvoyeA} onErreur={surveiller} />
        </div>
      )}
      {etape === 'confirmation' && (
        <>
          <p role="status">{t('confirmation.envoye', { email: envoyeA })}</p>
          <p>{t('confirmation.consigne')}</p>
          <button
            type="button"
            onClick={() => {
              setEnvoyeA(undefined);
            }}
          >
            {t('confirmation.corriger')}
          </button>
        </>
      )}
      <p>
        <Link className="lien" to="/connexion">
          {t('deja_un_compte')}
        </Link>
      </p>
    </Page>
  );
}

interface ProprietesIdentification {
  etat: Avancement;
  recuLe: number;
  onSuivante: (recu: Avancement) => void;
}

function Identification({ etat, recuLe, onSuivante }: ProprietesIdentification) {
  const { t } = useTranslation('inscription');
  const requetes = useQueryClient();
  const envoi = useMutation({
    mutationFn: async (donnees: FormData) =>
      ecrire<Avancement>('POST', '/inscription/identification', { ...Object.fromEntries(donnees), preuve: await resoudre(etat.defi, recuLe) }),
    onSuccess: onSuivante,
    // Le défi a servi : il en faut un autre pour réessayer.
    onError: () => requetes.invalidateQueries({ queryKey: CLE_INSCRIPTION }),
  });
  const erreur = (champ: string) => erreurDuChamp(envoi.error, champ);

  return (
    <Formulaire erreur={envoi.error} enCours={envoi.isPending} bouton={t('continuer')} onEnvoyer={envoi.mutate}>
      <p>{t('identification.explication')}</p>
      {envoi.isError && <Issues demandeManuelle={etat.demande_manuelle} />}
      <Champ libelle={t('champ.matricule')} aide={t('aide.matricule')} name="matricule" autoCapitalize="characters" autoComplete="off" spellCheck={false} required maxLength={60} erreur={erreur('matricule')} />
      <Champ libelle={t('champ.nom')} name="nom" autoComplete="organization" required maxLength={200} erreur={erreur('nom')} />
      <Champ libelle={t('champ.chef')} aide={t('aide.chef')} name="chef" autoComplete="off" required maxLength={200} erreur={erreur('chef')} />
      <ChampPiege />
      {etat.reference_requise && (
        <Champ libelle={t('champ.reference')} aide={t('aide.reference')} name="reference" autoComplete="off" required maxLength={150} erreur={erreur('reference')} />
      )}
    </Formulaire>
  );
}

interface Suivante {
  onErreur: (erreur: Error) => unknown;
}

function Code({ contact, onSuivante, onErreur }: Suivante & { contact: string; onSuivante: (recu: Avancement) => void }) {
  const { t } = useTranslation('inscription');
  const verification = useMutation({
    mutationFn: (donnees: FormData) => ecrire<Avancement>('POST', '/inscription/code', { code: donnees.get('code') }),
    onSuccess: onSuivante,
    onError: onErreur,
  });
  const renvoi = useMutation({
    mutationFn: () => ecrire<Avancement>('POST', '/inscription/code/envoi'),
    onSuccess: onSuivante,
    onError: onErreur,
  });
  const occupe = verification.isPending || renvoi.isPending;

  return (
    <Formulaire
      erreur={verification.error ?? renvoi.error}
      enCours={occupe}
      bouton={t('continuer')}
      onEnvoyer={(donnees) => {
        renvoi.reset();
        verification.mutate(donnees);
      }}
      autre={
        <button
          type="button"
          disabled={occupe}
          onClick={() => {
            verification.reset();
            renvoi.mutate();
          }}
        >
          {t('code.renvoyer')}
        </button>
      }
    >
      <p role="status">{t(renvoi.isSuccess ? 'code.renvoye' : 'code.envoye', { contact })}</p>
      <Champ libelle={t('champ.code')} aide={t('aide.code')} name="code" inputMode="numeric" autoComplete="one-time-code" required maxLength={12} erreur={erreurDuChamp(verification.error, 'code')} />
    </Formulaire>
  );
}

function Compte({ onEnvoye, onErreur }: Suivante & { onEnvoye: (email: string) => void }) {
  const { t } = useTranslation('inscription');
  const { t: commun } = useTranslation();
  const [differents, setDifferents] = useState(false);
  const envoi = useMutation({
    mutationFn: (saisie: Record<string, unknown>) => ecrire('POST', '/inscription/compte', saisie),
    onSuccess: (_, saisie) => {
      onEnvoye(String(saisie.email));
    },
    onError: onErreur,
  });
  const erreur = (champ: string) => erreurDuChamp(envoi.error, champ);

  function envoyer(donnees: FormData) {
    const { confirmation, ...saisie } = Object.fromEntries(donnees);
    const identiques = saisie.mot_de_passe === confirmation;
    setDifferents(!identiques);
    if (identiques) {
      envoi.mutate({ ...saisie, conditions: donnees.has('conditions') });
    }
  }

  return (
    <Formulaire erreur={envoi.error} enCours={envoi.isPending} bouton={t('compte.creer')} onEnvoyer={envoyer}>
      <Champ libelle={t('champ.votre_nom')} name="nom" autoComplete="family-name" required maxLength={100} erreur={erreur('nom')} />
      <Champ libelle={t('champ.votre_prenom')} name="prenom" autoComplete="given-name" maxLength={100} erreur={erreur('prenom')} />
      <Champ libelle={commun('champ.email')} aide={t('aide.email')} name="email" type="email" autoComplete="email" required maxLength={180} erreur={erreur('email')} />
      <Champ libelle={t('champ.telephone')} name="telephone" type="tel" autoComplete="tel" required maxLength={30} erreur={erreur('telephone')} />
      <Champ
        libelle={commun('champ.mot_de_passe')}
        aide={commun('reinitialiser.aide', { minimum: 12 })}
        name="mot_de_passe"
        type="password"
        autoComplete="new-password"
        minLength={12}
        required
        erreur={erreur('mot_de_passe')}
      />
      <Champ
        libelle={commun('champ.confirmation')}
        name="confirmation"
        type="password"
        autoComplete="new-password"
        required
        erreur={differents ? commun('reinitialiser.differents') : undefined}
      />
      <ChampsFinaux erreur={envoi.error} />
    </Formulaire>
  );
}
