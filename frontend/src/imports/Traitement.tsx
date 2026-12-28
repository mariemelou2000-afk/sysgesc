import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { MessageErreur } from '../composants/MessageErreur';
import { formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { cleImport, etat, RACINE, type Compteur, type DetailImport, type Resultat } from './api';

const RESULTATS: Resultat[] = ['CREEE', 'MISE_A_JOUR', 'IGNOREE', 'ERREUR'];
const DETAILS: Compteur[] = ['AVERTISSEMENT', 'A_COMPLETER', 'NON_CONFORME', 'SANS_OUVERTURE', 'SANS_CHEF', 'SANS_CONTACT'];

/** Simulation, puis import après confirmation ; l'avancement s'affiche tout seul (US-053). */
export function Traitement({ lot }: { lot: DetailImport }) {
  const { t, i18n } = useTranslation('imports');
  const requetes = useQueryClient();
  const [aConfirmer, setAConfirmer] = useState(false);
  const lancement = useMutation({
    mutationFn: (traitement: 'simulation' | 'execution') => ecrire<DetailImport>('POST', `${RACINE}/${String(lot.id)}/${traitement}`),
    onSuccess: (recu) => {
      requetes.setQueryData(cleImport(lot.id), recu);
    },
    onSettled: () => {
      setAConfirmer(false);
    },
  });
  const { actions, compteurs, position, nombre_lignes: total } = lot;
  const enCours = lot.statut === 'EN_COURS';
  const nombre = (cle: Compteur) => formaterNombre(compteurs[cle] ?? 0, i18n.language as Langue);

  return (
    <section>
      <h2>{t(lot.simulation ? 'traitement.titre_simulation' : 'traitement.titre_import')}</h2>
      <div role="status">
        {etat(lot) === 'SIMULE' && <p>{t('traitement.simule')}</p>}
        {etat(lot) === 'IMPORTE' && <p>{t('traitement.termine')}</p>}
        {enCours && <p>{t('traitement.attente')}</p>}
      </div>
      {enCours && (
        <div className="avancement">
          <p>{total > 0 ? t('traitement.avancement', { position, total }) : t('traitement.lecture')}</p>
          <progress aria-label={t(`etat.${etat(lot)}`)} max={total || 1} value={position} />
        </div>
      )}
      {position > 0 && (
        <>
          <Compteurs lignes={RESULTATS.map((cle) => [t(`${lot.simulation ? 'prevu' : 'compteur'}.${cle}`), nombre(cle)])} />
          {!enCours && <Compteurs lignes={DETAILS.filter((cle) => compteurs[cle]).map((cle) => [t(`compteur.${cle}`), nombre(cle)])} />}
        </>
      )}
      {actions.includes('simuler') && <p>{t('traitement.aide_simulation')}</p>}
      <MessageErreur erreur={lancement.error} />
      {aConfirmer ? (
        <div>
          <h3>{t('traitement.confirmer_titre')}</h3>
          <p role="status">{t('traitement.confirmer_texte', { creees: nombre('CREEE'), mises_a_jour: nombre('MISE_A_JOUR') })}</p>
          <div className="actions">
            <button
              type="button"
              disabled={lancement.isPending}
              onClick={() => {
                setAConfirmer(false);
              }}
            >
              {t('traitement.annuler')}
            </button>
            <button
              type="button"
              className="principal"
              disabled={lancement.isPending}
              onClick={() => {
                lancement.mutate('execution');
              }}
            >
              {t('traitement.confirmer')}
            </button>
          </div>
        </div>
      ) : (
        <div className="actions">
          {actions.includes('simuler') && (
            <button
              type="button"
              className={actions.includes('executer') ? undefined : 'principal'}
              disabled={lancement.isPending}
              onClick={() => {
                lancement.mutate('simulation');
              }}
            >
              {t(actions.includes('executer') ? 'traitement.simuler_encore' : 'traitement.simuler')}
            </button>
          )}
          {actions.includes('executer') && (
            <button
              type="button"
              className="principal"
              disabled={lancement.isPending}
              onClick={() => {
                setAConfirmer(true);
              }}
            >
              {t('traitement.executer')}
            </button>
          )}
          {actions.includes('reprendre') && (
            <button
              type="button"
              className="principal"
              disabled={lancement.isPending}
              onClick={() => {
                lancement.mutate('execution');
              }}
            >
              {t('traitement.reprendre')}
            </button>
          )}
        </div>
      )}
    </section>
  );
}

function Compteurs({ lignes }: { lignes: [libelle: string, nombre: string][] }) {
  return (
    <dl className="compteurs">
      {lignes.map(([libelle, nombre]) => (
        <div key={libelle}>
          <dt>{libelle}</dt>
          <dd>{nombre}</dd>
        </div>
      ))}
    </dl>
  );
}
