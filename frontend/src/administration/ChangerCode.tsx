import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';
import { ecrire } from '../api/client';
import { Champ, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import { CLE_REFERENTIELS, RACINE_CODES, useCode, type CodeElement } from './api';
import { texte } from './saisie';
import './textes';

/** Modification d'un code du matricule : crée une version, sans toucher aux matricules (RG-72). */
export function ChangerCode() {
  const { liste = '', id = '' } = useParams();
  const { t } = useTranslation('administration');
  const { data, error } = useCode(liste, id);
  const regle = liste === 'regle_code_type';

  return (
    <Page titre={data?.libelle ?? t('codes.modifier')} surtitre={t('codes.modifier')}>
      <p>
        <Link
          className="lien"
          to={regle ? '/administration/codes/regles' : `/administration/listes/${liste}/${id}`}
        >
          {t(regle ? 'regles.titre' : 'codes.retour_element')}
        </Link>
      </p>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Formulaire key={`${liste}/${id}`} adresse={`${RACINE_CODES}/${liste}/${id}`} code={data} />}
    </Page>
  );
}

interface Envoi {
  saisie: unknown;
  formulaire: HTMLFormElement;
  /** Établissements ayant l'ancienne valeur, comptés avant l'envoi. */
  anciens: number;
}

function Formulaire({ adresse, code }: { adresse: string; code: CodeElement }) {
  const { t } = useTranslation('administration');
  const requetes = useQueryClient();
  const changement = useMutation({
    mutationFn: (envoi: Envoi) => ecrire<CodeElement>('PUT', adresse, envoi.saisie),
    onSuccess: async (_, { formulaire }) => {
      formulaire.reset();
      await requetes.invalidateQueries({ queryKey: CLE_REFERENTIELS });
    },
  });

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const formulaire = evenement.currentTarget;
    const donnees = new FormData(formulaire);
    changement.mutate({
      formulaire,
      anciens: code.etablissements,
      saisie: {
        code_matricule: texte(donnees, 'code_matricule').toUpperCase(),
        commentaire: texte(donnees, 'commentaire') || null,
      },
    });
  }

  const { longueur_minimale: minimum, longueur_maximale: maximum } = code;
  return (
    <>
      <div role="status">
        {changement.isSuccess && (
          <p>
            {t('codes.enregistre', {
              version: changement.data.version,
              code: changement.data.code_matricule,
            })}{' '}
            {t('codes.anciens', { nombre: changement.variables.anciens })}
          </p>
        )}
      </div>
      <p>
        {t('codes.actuel')} <strong>{code.code_matricule ?? t('valeur.absente')}</strong>
      </p>
      <p>{t('codes.etablissements', { nombre: code.etablissements })}</p>
      {code.avertissements.map((avertissement) => (
        <p key={avertissement} className="etiquette attention">
          {avertissement}
        </p>
      ))}
      <form onSubmit={envoyer}>
        <Champ
          libelle={t('codes.nouveau')}
          aide={
            minimum === maximum
              ? t('element.code_matricule_aide', { longueur: maximum })
              : t('codes.longueur_variable', { minimum, maximum })
          }
          name="code_matricule"
          maxLength={maximum}
          autoCapitalize="characters"
          autoComplete="off"
          required
          erreur={erreurDuChamp(changement.error, 'code_matricule')}
        />
        <ZoneTexte
          libelle={t('codes.commentaire')}
          aide={t('codes.commentaire_aide')}
          name="commentaire"
          maxLength={500}
          erreur={erreurDuChamp(changement.error, 'commentaire')}
        />
        <MessageErreur erreur={changement.error} />
        <div className="actions">
          <button type="submit" disabled={changement.isPending}>
            {t('codes.enregistrer')}
          </button>
        </div>
      </form>
    </>
  );
}
