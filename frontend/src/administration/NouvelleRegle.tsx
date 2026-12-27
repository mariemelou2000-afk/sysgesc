import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { ecrire } from '../api/client';
import { CaseACocher, Champ, ChampChoix, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { Page } from '../composants/Page';
import {
  CLE_REFERENTIELS,
  RACINE_CODES,
  useReglesType,
  type CodeElement,
  type ReglesType,
} from './api';
import { texte } from './saisie';
import './textes';

const REGLES = '/administration/codes/regles';

export function NouvelleRegle() {
  const { t } = useTranslation('administration');
  const { data, error } = useReglesType();

  return (
    <Page titre={t('regles.ajouter')} surtitre={t('regles.titre')}>
      <MessageErreur erreur={error} />
      {!data && !error && <p role="status">{t('listes.chargement')}</p>}
      {data && <Formulaire donnees={data} />}
    </Page>
  );
}

function Formulaire({ donnees: { types, natures } }: { donnees: ReglesType }) {
  const { t } = useTranslation('administration');
  const naviguer = useNavigate();
  const requetes = useQueryClient();
  // Combinaison choisie dans la liste de celles qui n'ont pas de règle.
  const [parametres] = useSearchParams();
  const [type, setType] = useState(parametres.get('type') ?? '');
  const [generale, setGenerale] = useState(false);
  const avecNatures = types.find(({ id }) => String(id) === type)?.necessite_natures ?? false;

  const ajout = useMutation({
    mutationFn: (saisie: unknown) =>
      ecrire<CodeElement>('POST', `${RACINE_CODES}/regles`, saisie),
    onSuccess: async ({ libelle, code_matricule, version }) => {
      await requetes.invalidateQueries({ queryKey: CLE_REFERENTIELS, refetchType: 'none' });
      const ajoutee = t('regles.ajoutee', { nom: libelle, code: code_matricule, version });
      await naviguer(REGLES, { state: { ajoutee } });
    },
  });
  const erreur = (champ: string) => erreurDuChamp(ajout.error, champ);
  const erreurNatures = erreur('natures');

  function envoyer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    const saisie = new FormData(evenement.currentTarget);
    ajout.mutate({
      type_enseignement: Number(type),
      natures: saisie.getAll('natures').map(Number),
      generale: saisie.has('generale'),
      code_matricule: texte(saisie, 'code_matricule').toUpperCase(),
      commentaire: texte(saisie, 'commentaire') || null,
    });
  }

  return (
    <form onSubmit={envoyer}>
      <ChampChoix
        libelle={t('regles.type')}
        name="type_enseignement"
        value={type}
        onChange={({ currentTarget }) => {
          setType(currentTarget.value);
        }}
        required
        erreur={erreur('type_enseignement')}
      >
        <option value="">{t('element.choisir')}</option>
        {types.map(({ id, libelle }) => (
          <option key={id} value={id}>
            {libelle}
          </option>
        ))}
      </ChampChoix>
      {avecNatures && (
        <fieldset aria-describedby={erreurNatures && 'erreur-natures'}>
          <legend>{t('regles.natures')}</legend>
          {!generale &&
            natures.map(({ id, libelle }) => (
              <CaseACocher
                key={id}
                libelle={libelle}
                name="natures"
                value={id}
                defaultChecked={parametres.getAll('nature').includes(String(id))}
              />
            ))}
          <CaseACocher
            libelle={t('regles.generale')}
            name="generale"
            checked={generale}
            onChange={({ currentTarget }) => {
              setGenerale(currentTarget.checked);
            }}
          />
          {generale && <p>{t('regles.generale_aide')}</p>}
          {erreurNatures && (
            <p id="erreur-natures" className="erreur">
              {erreurNatures}
            </p>
          )}
        </fieldset>
      )}
      <Champ
        libelle={t('element.code_matricule')}
        aide={t('codes.longueur_variable', { minimum: 1, maximum: 2 })}
        name="code_matricule"
        maxLength={2}
        autoCapitalize="characters"
        autoComplete="off"
        required
        erreur={erreur('code_matricule')}
      />
      <ZoneTexte
        libelle={t('codes.commentaire')}
        aide={t('codes.commentaire_aide')}
        name="commentaire"
        maxLength={500}
        erreur={erreur('commentaire')}
      />
      <MessageErreur erreur={ajout.error} />
      <div className="actions">
        <Link className="lien bouton" to={REGLES}>
          {t('element.annuler')}
        </Link>
        <button type="submit" disabled={ajout.isPending}>
          {t('element.enregistrer')}
        </button>
      </div>
    </form>
  );
}
