import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, Champ, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { Tableau } from '../composants/Tableau';
import { formaterDate } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { ADRESSE_SEQUENCE, CLE_SEQUENCE, useSequence, type EtatSequence } from './api';
import { texte } from './saisie';
import './textes';

/** Séquence nationale du numéro d'ordre : état, initialisation manuelle (US-017) ou par import (US-054). */
export function Sequence() {
  const { t } = useTranslation('administration');
  const { data, error } = useSequence();

  return (
    <Page titre={t('sequence.titre')} surtitre={t('titre')}>
      <p>
        <Link className="lien" to="/administration">
          {t('liste.retour')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && (
        <>
          <Etat sequence={data} />
          {data.import_en_cours && <p className="banniere">{t('sequence.import_en_cours')}</p>}
          {data.import_interrompu && <p className="banniere">{t('sequence.import_interrompu')}</p>}
          <NonConformes sequence={data} />
          {data.proposition && !data.import_en_cours && <Proposition key={data.proposition.valeur} proposition={data.proposition} maximum={data.maximum} />}
          <Initialisation sequence={data} />
          <MiseEnService />
        </>
      )}
    </Page>
  );
}

/** Tel qu'il figurera dans le matricule. */
const surQuatreChiffres = (numero: number) => String(numero).padStart(4, '0');

function Etat({ sequence }: { sequence: EtatSequence }) {
  const { t, i18n } = useTranslation('administration');
  const { initialisee, derniere_valeur, maximum, seuil_alerte, initialisee_le, auteur, motif } = sequence;

  if (!initialisee) {
    return <p className="banniere">{t('sequence.non_initialisee')}</p>;
  }
  return (
    <>
      <p>{t('sequence.dernier', { numero: surQuatreChiffres(derniere_valeur) })}</p>
      <p>
        <strong>
          {derniere_valeur < maximum
            ? t('sequence.prochain', { numero: surQuatreChiffres(derniere_valeur + 1) })
            : t('sequence.epuisee')}
        </strong>
      </p>
      {derniere_valeur >= seuil_alerte && derniere_valeur < maximum && (
        <p className="banniere">{t('sequence.bientot_epuisee', { reste: maximum - derniere_valeur })}</p>
      )}
      {initialisee_le && (
        <p>
          {t('sequence.fixee', {
            date: formaterDate(new Date(initialisee_le), i18n.language as Langue),
            auteur: auteur ?? t('codes.systeme'),
            motif,
          })}
        </p>
      )}
    </>
  );
}

/** Laissés hors du calcul (RG-13), même quand ils sont les seuls importés. */
function NonConformes({ sequence }: { sequence: EtatSequence }) {
  const { t } = useTranslation('administration');
  const { nombre, plus_grand } = sequence.non_conformes;
  const retenue = Math.max(sequence.derniere_valeur, sequence.proposition?.valeur ?? 0);

  return (
    <>
      {nombre > 0 && <p>{t('sequence.import.non_conformes', { nombre })}</p>}
      {plus_grand !== null && plus_grand > retenue && (
        <p className="banniere">{t('sequence.import.non_conforme_plus_grand', { numero: surQuatreChiffres(plus_grand) })}</p>
      )}
    </>
  );
}

/** Plus grand numéro importé, à confirmer une fois tous les fichiers importés (US-054). */
function Proposition({ proposition, maximum }: { proposition: NonNullable<EtatSequence['proposition']>; maximum: number }) {
  const { t } = useTranslation('administration');
  const requetes = useQueryClient();
  const [complet, setComplet] = useState(false);
  const [verifies, setVerifies] = useState(false);
  const { valeur, importes, fichiers, plus_grands, isoles } = proposition;
  const confirmation = useMutation({
    mutationFn: () => ecrire<EtatSequence>('PUT', `${ADRESSE_SEQUENCE}/import`, { valeur, confirmation: true, numeros_verifies: verifies }),
    onSuccess: (etat) => {
      requetes.setQueryData(CLE_SEQUENCE, etat);
    },
  });

  return (
    <section>
      <h2>{t('sequence.import.titre')}</h2>
      <p>{t('sequence.import.calcul', { nombre: importes, numero: surQuatreChiffres(valeur) })}</p>
      <p>
        <strong>{valeur < maximum ? t('sequence.prochain', { numero: surQuatreChiffres(valeur + 1) }) : t('sequence.epuisee')}</strong>
      </p>
      {fichiers.length > 0 && <p>{t('sequence.import.fichiers', { noms: fichiers.join(', ') })}</p>}
      {isoles.length > 0 && <p className="banniere">{t('sequence.import.isoles', { numeros: isoles.map(surQuatreChiffres).join(', ') })}</p>}
      <Tableau
        titre={t('sequence.import.plus_grands')}
        vide=""
        lignes={plus_grands}
        cleLigne={({ etablissement }) => etablissement}
        colonnes={[
          { cle: 'numero', titre: t('sequence.import.numero'), contenu: ({ numero }) => surQuatreChiffres(numero) },
          { cle: 'matricule', titre: t('sequence.import.matricule'), contenu: ({ matricule }) => matricule },
          {
            cle: 'nom',
            titre: t('sequence.import.etablissement'),
            contenu: ({ etablissement, nom }) => (
              <Link className="lien" to={`/etablissements/${String(etablissement)}`}>
                {nom}
              </Link>
            ),
          },
        ]}
      />
      <p className="banniere">{t('sequence.import.attention')}</p>
      <CaseACocher
        libelle={t('sequence.import.complet')}
        checked={complet}
        onChange={({ target }) => {
          setComplet(target.checked);
        }}
      />
      {isoles.length > 0 && (
        <CaseACocher
          libelle={t('sequence.import.verifies')}
          checked={verifies}
          erreur={erreurDuChamp(confirmation.error, 'numeros_verifies')}
          onChange={({ target }) => {
            setVerifies(target.checked);
          }}
        />
      )}
      <MessageErreur erreur={confirmation.error} />
      <div className="actions">
        <button
          type="button"
          className="principal"
          disabled={!complet || (isoles.length > 0 && !verifies) || confirmation.isPending}
          onClick={() => {
            confirmation.mutate();
          }}
        >
          {t('sequence.import.confirmer', { numero: surQuatreChiffres(valeur) })}
        </button>
      </div>
    </section>
  );
}

/** Ordre obligatoire en production (docs/08 §6 bis). */
function MiseEnService() {
  const { t } = useTranslation('administration');

  return (
    <section>
      <h2>{t('sequence.mise_en_service.titre')}</h2>
      <ol>
        <li>{t('sequence.mise_en_service.deployer')}</li>
        <li>
          {t('sequence.mise_en_service.importer')}{' '}
          <Link className="lien" to="/imports">
            {t('sequence.mise_en_service.lien')}
          </Link>
        </li>
        <li>{t('sequence.mise_en_service.confirmer')}</li>
        <li>{t('sequence.mise_en_service.controler')}</li>
        <li>{t('sequence.mise_en_service.ouvrir')}</li>
      </ol>
    </section>
  );
}

function Initialisation({ sequence }: { sequence: EtatSequence }) {
  const { t } = useTranslation('administration');
  const requetes = useQueryClient();
  const { initialisee, derniere_valeur: courante, maximum } = sequence;
  const [saisie, setSaisie] = useState<{ valeur: number; motif: string }>();
  const [aConfirmer, setAConfirmer] = useState(false);

  const enregistrement = useMutation({
    mutationFn: (donnees: { valeur: number; motif: string }) =>
      ecrire<EtatSequence>('PUT', ADRESSE_SEQUENCE, { ...donnees, confirmation: true }),
    onSuccess: (etat) => {
      requetes.setQueryData(CLE_SEQUENCE, etat);
      setSaisie(undefined);
    },
    // Refus ou réussite : retour au formulaire, avec la saisie en cas de refus.
    onSettled: () => {
      setAConfirmer(false);
    },
  });

  function continuer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const donnees = new FormData(evenement.currentTarget);
    setSaisie({ valeur: Number(texte(donnees, 'valeur')), motif: texte(donnees, 'motif') });
    setAConfirmer(true);
  }

  const titre = t(initialisee ? 'sequence.relever' : 'sequence.initialiser');
  if (aConfirmer && saisie) {
    return (
      <section>
        <h2>{t('sequence.confirmer_titre')}</h2>
        <div role="status">
          <p>{t('sequence.dernier', { numero: surQuatreChiffres(saisie.valeur) })}</p>
          <p>
            <strong>
              {saisie.valeur < maximum
                ? t('sequence.prochain', { numero: surQuatreChiffres(saisie.valeur + 1) })
                : t('sequence.epuisee')}
            </strong>
          </p>
          <p>{t('sequence.irreversible')}</p>
        </div>
        <div className="actions">
          <button
            type="button"
            disabled={enregistrement.isPending}
            onClick={() => {
              setAConfirmer(false);
            }}
          >
            {t('sequence.corriger')}
          </button>
          <button
            type="button"
            className="principal"
            disabled={enregistrement.isPending}
            onClick={() => {
              enregistrement.mutate(saisie);
            }}
          >
            {t('sequence.confirmer')}
          </button>
        </div>
      </section>
    );
  }

  return (
    <section>
      <div role="status">{enregistrement.isSuccess && <p>{t('sequence.enregistree')}</p>}</div>
      <h2>{titre}</h2>
      <p>{t(initialisee ? 'sequence.relever_aide' : 'sequence.initialiser_aide')}</p>
      <form onSubmit={continuer}>
        <Champ
          libelle={t('sequence.valeur')}
          aide={t('sequence.valeur_aide', { minimum: courante, maximum })}
          name="valeur"
          type="number"
          inputMode="numeric"
          min={courante}
          max={maximum}
          step={1}
          autoComplete="off"
          defaultValue={saisie?.valeur}
          required
          erreur={erreurDuChamp(enregistrement.error, 'valeur')}
        />
        <ZoneTexte
          libelle={t('sequence.motif')}
          name="motif"
          maxLength={1000}
          defaultValue={saisie?.motif}
          required
          erreur={erreurDuChamp(enregistrement.error, 'motif')}
        />
        <MessageErreur erreur={enregistrement.error} />
        <div className="actions">
          <button type="submit">{t('sequence.continuer')}</button>
        </div>
      </form>
    </section>
  );
}
