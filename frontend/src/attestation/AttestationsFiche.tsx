import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { texte } from '../administration/saisie';
import { ecrire, lire } from '../api/client';
import { Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_ETABLISSEMENTS, RACINE } from '../etablissements/api';
import { aujourdhui, formaterDate, formaterJour } from '../i18n/formats';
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
  const generation = useMutation({
    mutationFn: (saisie: unknown) => ecrire<Attestations>('POST', adresse, saisie),
    onSuccess: (recues) => {
      requetes.setQueryData(cle, recues);
    },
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
            <Fiche key={attestation.id} adresse={adresse} attestation={attestation} telechargeable={data.droits.generer} />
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

function Fiche({ adresse, attestation, telechargeable }: { adresse: string; attestation: Attestation; telechargeable: boolean }) {
  const { t, i18n } = useTranslation('attestation');
  const langue = i18n.language as Langue;
  const { id, statut, numero, date, verification, versions } = attestation;

  return (
    <article className="piece">
      <h3>{numero}</h3>
      <p>
        <span className="etiquette">{t(`statut.${statut}`)}</span>
      </p>
      <p>{date ? t('du', { date: formaterJour(date, langue) }) : t('sans_date')}</p>
      {attestation.matricule_depasse && <p className="banniere">{t('matricule_depasse')}</p>}
      <p>
        <a className="lien" href={verification}>
          {t('verification')}
        </a>
      </p>
      <ul>
        {versions.map((version) => (
          <li key={version.numero}>
            <p>{t('version', { numero: version.numero, date: formaterDate(new Date(version.genere_le), langue), auteur: version.auteur })}</p>
            {version.numero_attestation !== numero && <p>{version.numero_attestation}</p>}
            {version.provisoire && <p className="discret">{t('version_provisoire')}</p>}
            {telechargeable && (
              <a className="lien" href={`/api${adresse}/${String(id)}/versions/${String(version.numero)}/fichier`} download>
                {t('telecharger', { numero: version.numero })}
              </a>
            )}
          </li>
        ))}
      </ul>
    </article>
  );
}
