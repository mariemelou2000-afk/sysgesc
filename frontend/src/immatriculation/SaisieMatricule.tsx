import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { texte } from '../administration/saisie';
import { ecrire } from '../api/client';
import { Champ, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Tableau } from '../composants/Tableau';
import { CLE_ETABLISSEMENTS, RACINE } from '../etablissements/api';

export interface ApercuSaisie {
  mode: 'saisie';
  matricule: string;
  /** Matricule vérifié ; `null` : le tableau décrit l'actuel. */
  saisi: string | null;
  suggestion: string | null;
  conforme: boolean;
  blocs: { bloc: string; valeur: string | null; reconnu: boolean; fiche: string | null }[];
  avertissements: string[];
}

interface Proprietes {
  id: string;
  apercu: ApercuSaisie;
  enCours: boolean;
  onVerifier: (matricule: string) => void;
}

/** Matricule importé mal recopié : celui du document est saisi, vérifié partie par partie, puis confirmé. */
export function SaisieMatricule({ id, apercu, enCours, onVerifier }: Proprietes) {
  const { t } = useTranslation('immatriculation');
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  const { matricule, saisi, suggestion, blocs, avertissements } = apercu;
  const correction = useMutation({
    mutationFn: (saisie: { matricule: string; motif: string }) => ecrire('POST', `${RACINE}/${id}/matricule/saisie`, saisie),
    onSuccess: async () => {
      await requetes.invalidateQueries({ queryKey: CLE_ETABLISSEMENTS, refetchType: 'none' });
      await naviguer(`/etablissements/${id}`, { replace: true, state: { message: 'enregistre' } });
    },
  });

  function verifier(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    correction.reset();
    onVerifier(texte(new FormData(evenement.currentTarget), 'matricule'));
  }

  function confirmer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    if (saisi) {
      correction.mutate({ matricule: saisi, motif: texte(new FormData(evenement.currentTarget), 'motif') });
    }
  }

  return (
    <>
      <p>{t('correction.saisie.actuel', { matricule })}</p>
      {suggestion && !saisi && <p className="banniere">{t('correction.saisie.suggestion', { matricule: suggestion })}</p>}
      <form onSubmit={verifier}>
        <Champ
          libelle={t('correction.saisie.matricule')}
          aide={t('correction.saisie.matricule_aide')}
          name="matricule"
          maxLength={20}
          autoCapitalize="characters"
          autoComplete="off"
          spellCheck={false}
          defaultValue={saisi ?? suggestion ?? matricule}
          required
          erreur={erreurDuChamp(correction.error, 'matricule')}
        />
        <div className="barre-outils">
          <button type="submit" disabled={enCours}>
            {t('correction.saisie.verifier')}
          </button>
        </div>
      </form>
      <h2>{t('correction.saisie.lecture', { matricule: saisi ?? matricule })}</h2>
      <Tableau
        titre={t('correction.saisie.lecture', { matricule: saisi ?? matricule })}
        vide=""
        lignes={blocs}
        cleLigne={({ bloc }) => bloc}
        colonnes={[
          { cle: 'bloc', titre: t('correction.saisie.partie'), contenu: ({ bloc }) => bloc },
          {
            cle: 'valeur',
            titre: t('correction.saisie.lu'),
            contenu: ({ valeur, reconnu }) => (reconnu ? valeur : <strong className="erreur">{t('correction.saisie.non_reconnu', { valeur: valeur ?? '?' })}</strong>),
          },
          {
            cle: 'fiche',
            titre: t('correction.saisie.fiche'),
            contenu: ({ fiche, valeur }) => (fiche !== null && fiche !== valeur ? <strong>{fiche}</strong> : (fiche ?? '—')),
          },
        ]}
      />
      <div role="status">
        {avertissements.map((message) => (
          <p key={message} className="banniere">
            {message}
          </p>
        ))}
        {saisi === matricule && <p>{t('correction.saisie.identique')}</p>}
      </div>
      {saisi && saisi !== matricule && (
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
            <button type="submit" className="danger" disabled={correction.isPending || enCours}>
              {t('correction.saisie.confirmer', { matricule: saisi })}
            </button>
          </div>
        </form>
      )}
    </>
  );
}
