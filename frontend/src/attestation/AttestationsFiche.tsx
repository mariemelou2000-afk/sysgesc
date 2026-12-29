import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type ReactNode, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { texte } from '../administration/saisie';
import { ecrire, lire } from '../api/client';
import { alleger } from '../api/image';
import { Champ, ChampChoix, ZoneTexte } from '../composants/Champ';
import { ChoixFichier } from '../composants/ChoixFichier';
import { Definitions } from '../composants/Definitions';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tiroir } from '../composants/Tiroir';
import { CLE_ETABLISSEMENTS, RACINE } from '../etablissements/api';
import { SCANS_ACCEPTES } from '../composants/scans';
import { aujourdhui, formaterDate, formaterJour, formaterTaille } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import type { Attestation, Attestations } from './api';
import './textes';

/** Attestations d'un établissement immatriculé (US-045). */
export function AttestationsFiche() {
  const { id = '' } = useParams();
  const { t } = useTranslation('attestation');
  const adresse = `${RACINE}/${id}/attestations`;
  const cle = [...CLE_ETABLISSEMENTS, id, 'attestations'];
  const requetes = useQueryClient();
  const { data, error } = useQuery({ queryKey: cle, queryFn: () => lire<Attestations>(adresse), gcTime: 0 });
  const recevoir = (recues: Attestations) => {
    requetes.setQueryData(cle, recues);
  };
  const generation = useMutation({
    mutationFn: (saisie: unknown) => ecrire<Attestations>('POST', adresse, saisie),
    onSuccess: recevoir,
  });

  return (
    <Page titre={t('titre')}>
      <p>
        <Link className="lien" to={`/etablissements/${id}`}>
          {t('retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('chargement')}</p>}
      {data && !data.possible && <p className="banniere">{t('impossible')}</p>}
      <div role="status">{generation.isSuccess && <p>{t('generation.faite')}</p>}</div>
      {data?.possible && (
        <section>
          <h2>{t('liste')}</h2>
          {data.attestations.length === 0 && <p>{t('aucune')}</p>}
          {data.attestations.map((attestation) => (
            <Fiche key={attestation.id} adresse={adresse} attestation={attestation} telechargeable={data.droits.generer} onRecues={recevoir} />
          ))}
        </section>
      )}
      {data?.possible && data.droits.generer && (
        <Generation
          // Après une génération, le formulaire repart de ce qui a été enregistré.
          key={data.attestations.map(({ id: a, versions }) => `${String(a)}-${String(versions.length)}`).join()}
          donnees={data}
          enCours={generation.isPending}
          erreur={generation.error}
          onGenerer={generation.mutate}
        />
      )}
    </Page>
  );
}

interface ProprietesGeneration {
  donnees: Attestations;
  enCours: boolean;
  erreur: Error | null;
  onGenerer: (saisie: unknown) => void;
}

function Generation({ donnees, enCours, erreur, onGenerer }: ProprietesGeneration) {
  const { t } = useTranslation('attestation');
  const { proposition, unites, attestations, rn_modifiable: rnModifiable } = donnees;
  const [unite, setUnite] = useState(proposition.unite);
  const [numero, setNumero] = useState(proposition.numero);
  const choisie = unites.find(({ id }) => id === unite);
  const [derniere] = attestations;
  const cas = !derniere ? 'premiere' : derniere.statut === 'GENEREE' ? 'version' : 'nouvelle';

  function choisirUnite(valeur: string) {
    const suivante = unites.find(({ id }) => String(id ?? '') === valeur);
    setUnite(suivante?.id ?? null);
    // Un numéro déjà complété par l'agent n'est jamais remplacé.
    if (suivante && numero === choisie?.numero) {
      setNumero(suivante.numero);
    }
  }

  function generer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const saisie = new FormData(evenement.currentTarget);
    onGenerer({
      numero,
      date: texte(saisie, 'date') || null,
      ville: texte(saisie, 'ville'),
      unite,
      ...(rnModifiable && { numero_rn: texte(saisie, 'numero_rn') || null, date_rn: texte(saisie, 'date_rn') || null }),
    });
  }

  return (
    <section>
      <h2>{t(`generation.${cas}`)}</h2>
      {cas !== 'premiere' && <p>{t(`generation.${cas}_aide`)}</p>}
      {donnees.gabarit_provisoire && <p className="banniere">{t('gabarit_provisoire')}</p>}
      <form onSubmit={generer}>
        <ChampChoix
          libelle={t('champ.unite')}
          name="unite"
          value={unite ?? ''}
          onChange={({ target }) => {
            choisirUnite(target.value);
          }}
          erreur={erreurDuChamp(erreur, 'unite')}
        >
          {unites.map(({ id, libelle }) => (
            <option key={id ?? ''} value={id ?? ''}>
              {libelle ?? t('champ.sans_unite')}
            </option>
          ))}
        </ChampChoix>
        {choisie?.alertes.map((alerte) => (
          <p key={alerte} className="banniere">
            {alerte}
          </p>
        ))}
        <Champ
          libelle={t('champ.numero')}
          aide={t('champ.numero_aide')}
          name="numero"
          maxLength={150}
          autoComplete="off"
          value={numero}
          onChange={({ target }) => {
            setNumero(target.value);
          }}
          required
          erreur={erreurDuChamp(erreur, 'numero')}
        />
        <Champ libelle={t('champ.date')} aide={t('champ.date_aide')} name="date" type="date" defaultValue={proposition.date ?? ''} erreur={erreurDuChamp(erreur, 'date')} />
        <Champ libelle={t('champ.ville')} name="ville" maxLength={100} defaultValue={proposition.ville} required erreur={erreurDuChamp(erreur, 'ville')} />
        {rnModifiable && (
          <>
            <Champ
              libelle={t('champ.numero_rn')}
              aide={t('champ.rn_aide')}
              name="numero_rn"
              maxLength={20}
              autoComplete="off"
              defaultValue={proposition.numero_rn ?? ''}
              erreur={erreurDuChamp(erreur, 'numero_rn')}
            />
            <Champ libelle={t('champ.date_rn')} name="date_rn" type="date" max={aujourdhui()} defaultValue={proposition.date_rn ?? ''} erreur={erreurDuChamp(erreur, 'date_rn')} />
          </>
        )}
        <MessageErreur erreur={erreur} />
        <div className="actions">
          <button type="submit" disabled={enCours}>
            {t(`generation.${cas}`)}
          </button>
        </div>
      </form>
    </section>
  );
}

/** Champs des tiroirs : leurs refus s'affichent sur la fiche, une fois le tiroir refermé. */
const CHAMPS = ['date', 'personne', 'motif'];

interface ProprietesFiche {
  adresse: string;
  attestation: Attestation;
  telechargeable: boolean;
  onRecues: (recues: Attestations) => void;
}

function Fiche({ adresse, attestation, telechargeable, onRecues }: ProprietesFiche) {
  const { t, i18n } = useTranslation('attestation');
  const langue = i18n.language as Langue;
  const { id, statut, numero, date, verification, versions, scan, remise, annulation, actions } = attestation;
  const racine = `${adresse}/${String(id)}`;
  const suivi = useMutation({
    mutationFn: ({ action, saisie }: { action: 'remise' | 'annulation'; saisie: FormData }) => ecrire<Attestations>('POST', `${racine}/${action}`, Object.fromEntries(saisie)),
    onSuccess: onRecues,
  });
  const actionScan = t(scan ? 'action.scan_remplacer' : 'action.scan');
  const actionRemise = t(remise ? 'action.remise_corriger' : 'action.remise');

  return (
    <article className="piece">
      <h3>{numero}</h3>
      <p>
        <span className={statut === 'ANNULEE' ? 'etiquette attention' : 'etiquette'}>{t(`statut.${statut}`)}</span>
      </p>
      <p>{date ? t('du', { date: formaterJour(date, langue) }) : t('sans_date')}</p>
      {attestation.matricule_depasse && <p className="banniere">{t('matricule_depasse')}</p>}
      {attestation.donnees_modifiees.length > 0 && statut !== 'ANNULEE' && (
        <p className="banniere">
          {t('donnees_modifiees', { liste: attestation.donnees_modifiees.map((donnee) => t(`donnee.${donnee}`)).join(', ') })}
        </p>
      )}
      {!scan && statut !== 'ANNULEE' && <p className="banniere">{t('scan_manquant')}</p>}
      <ul>
        {versions.map((version) => (
          <li key={version.numero}>
            <p>{t('version', { numero: version.numero, date: formaterDate(new Date(version.genere_le), langue), auteur: version.auteur })}</p>
            {version.numero_attestation !== numero && <p>{version.numero_attestation}</p>}
            {version.provisoire && <p className="discret">{t('version_provisoire')}</p>}
            {telechargeable && (
              <a className="lien" href={`/api${racine}/versions/${String(version.numero)}/fichier`} download>
                {t('telecharger', { numero: version.numero })}
              </a>
            )}
          </li>
        ))}
      </ul>
      <Definitions
        lignes={[
          ...(scan
            ? [[
                t('scan'),
                <a key="scan" className="lien" href={`/api${racine}/scan`} download>
                  {scan.nom} ({formaterTaille(scan.taille, langue)})
                </a>,
              ] as [string, ReactNode]]
            : []),
          ...(remise
            ? [[t('remise'), [remise.date && formaterJour(remise.date, langue), remise.personne].filter(Boolean).join(', ') || t('remise_sans_detail')] as [string, ReactNode]]
            : []),
          ...(annulation
            ? [[
                t('annulation'),
                <div key="annulation">
                  <p>{t('annulation_par', { date: formaterDate(new Date(annulation.le), langue), auteur: annulation.auteur })}</p>
                  <p className="multiligne">{annulation.motif}</p>
                </div>,
              ] as [string, ReactNode]]
            : []),
        ]}
      />
      <p>
        <a className="lien" href={verification}>
          {t('page_verification')}
        </a>
      </p>
      <MessageErreur erreur={suivi.error} />
      {CHAMPS.map((champ) => {
        const erreur = erreurDuChamp(suivi.error, champ);
        return erreur && <p key={champ} className="erreur">{erreur}</p>;
      })}
      {actions.includes('scan') && !scan && <p>{t('scan_definitif')}</p>}
      {actions.includes('scan') && (
        <ChoixFichier
          bouton={actionScan}
          libelle={t('action.scan_pour', { action: actionScan, numero })}
          accept={SCANS_ACCEPTES}
          envoyer={async (fichier) => {
            const donnees = new FormData();
            donnees.set('fichier', await alleger(fichier));
            return ecrire<Attestations>('POST', `${racine}/scan`, donnees);
          }}
          onRecu={onRecues}
        />
      )}
      {actions.length > 0 && (
        <div className="barre-outils">
          {actions.includes('remise') && (
            <Tiroir
              titre={actionRemise}
              bouton={actionRemise}
              desactive={suivi.isPending}
              valider={t('action.remise_valider')}
              onValider={(saisie) => {
                suivi.mutate({ action: 'remise', saisie });
              }}
            >
              <Champ libelle={t('action.date')} aide={t('action.facultatif')} name="date" type="date" max={aujourdhui()} defaultValue={remise ? (remise.date ?? '') : aujourdhui()} />
              <Champ libelle={t('action.personne')} aide={t('action.facultatif')} name="personne" maxLength={200} autoComplete="off" defaultValue={remise?.personne ?? ''} />
            </Tiroir>
          )}
          {actions.includes('annulation') && (
            <Tiroir
              titre={t('action.annulation')}
              bouton={t('action.annulation')}
              desactive={suivi.isPending}
              valider={t('action.annulation_valider')}
              onValider={(saisie) => {
                suivi.mutate({ action: 'annulation', saisie });
              }}
            >
              <p>{t('action.annulation_aide')}</p>
              <ZoneTexte libelle={t('action.motif')} aide={t('action.annulation_visible')} name="motif" maxLength={1000} required />
            </Tiroir>
          )}
        </div>
      )}
    </article>
  );
}
