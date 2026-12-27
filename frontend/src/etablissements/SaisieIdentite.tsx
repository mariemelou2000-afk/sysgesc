import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { CaseACocher, Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import type { OptionsSaisie } from './api';
import { lireStatut, SaisieStatut } from './SaisieStatut';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Ordres et branches permis à l'utilisateur pour ce type (docs/03 §5) ; le serveur le vérifie. */
function permis(options: OptionsSaisie, direction: number | undefined, secteur?: string) {
  const limites = options.limites?.filter((l) => l.direction === direction);
  return {
    ordres: options.ordres.filter(
      (o) => !limites || limites.some((l) => l.secteur === null || l.secteur === o.secteur),
    ),
    branche: (id: number) =>
      !limites ||
      limites.some(
        (l) =>
          (l.branche === null || l.branche === id) &&
          (!secteur || l.secteur === null || l.secteur === secteur),
      ),
  };
}

export function SaisieIdentite({ fiche, options, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const tousTypes = options.types_enseignement;
  const directions = [...new Map(tousTypes.map(({ direction }) => [direction.id, direction])).values()];
  const [direction, setDirection] = useState<number | undefined>(
    fiche?.direction.id ?? (directions.length === 1 ? directions[0]?.id : undefined),
  );
  const types = tousTypes.filter((type) => type.direction.id === direction);
  const [choisi, setChoisi] = useState<string>(fiche ? String(fiche.type_enseignement.id) : '');
  const idType = types.length === 1 && !fiche ? String(types[0]?.id) : choisi;
  const type = types.find(({ id }) => String(id) === idType);
  const [ordre, setOrdre] = useState(fiche ? String(fiche.ordre.id) : '');
  const secteur = options.ordres.find(({ id }) => String(id) === ordre)?.secteur;
  const choix = permis(options, direction, secteur);
  const branches = options.branches.filter(
    (b) => b.type_enseignement === type?.id && choix.branche(b.id),
  );
  const natures = [
    ...options.natures,
    ...(fiche?.natures ?? []).filter(({ id }) => !options.natures.some((n) => n.id === id)),
  ];
  const erreurNatures = erreurDuChamp(erreur, 'natures');

  return (
    <>
      <Champ
        libelle={t('champ.nom')}
        name="nom"
        defaultValue={fiche?.nom}
        maxLength={255}
        autoComplete="off"
        required
        erreur={erreurDuChamp(erreur, 'nom')}
      />
      {!fiche && directions.length > 1 && (
        <ChampChoix
          libelle={t('champ.direction')}
          value={direction ?? ''}
          onChange={({ target }) => {
            setDirection(Number(target.value) || undefined);
            setChoisi('');
            setOrdre('');
          }}
          required
        >
          <Options choix={directions} vide={t('choisir')} />
        </ChampChoix>
      )}
      {types.length === 1 && idType === String(types[0]?.id) ? (
        <>
          <p>{t('identite.type_deduit', { type: types[0]?.libelle })}</p>
          <input type="hidden" name="type_enseignement" value={idType} />
        </>
      ) : (
        direction !== undefined && (
          <ChampChoix
            libelle={t('champ.type_enseignement')}
            name="type_enseignement"
            value={idType}
            onChange={({ target }) => {
              setChoisi(target.value);
            }}
            required
            erreur={erreurDuChamp(erreur, 'type_enseignement')}
          >
            <Options choix={types} actuel={fiche?.type_enseignement} vide={t('choisir')} />
          </ChampChoix>
        )
      )}
      <ChampChoix
        libelle={t('champ.ordre')}
        name="ordre"
        value={ordre}
        onChange={({ target }) => {
          setOrdre(target.value);
        }}
        required
        erreur={erreurDuChamp(erreur, 'ordre')}
      >
        <Options
          choix={direction === undefined ? [] : choix.ordres}
          actuel={fiche?.ordre}
          vide={t('choisir')}
        />
      </ChampChoix>
      {type?.necessite_branche && (
        <ChampChoix
          key={branches.length === 1 ? 'imposee' : 'libre'}
          libelle={t('champ.branche')}
          name="branche"
          defaultValue={fiche?.branche?.id ?? (branches.length === 1 ? branches[0]?.id : '')}
          required
          erreur={erreurDuChamp(erreur, 'branche')}
        >
          <Options choix={branches} actuel={fiche?.branche} vide={t('choisir')} />
        </ChampChoix>
      )}
      {type?.necessite_natures && (
        <fieldset aria-describedby="natures-aide">
          <legend>{t('champ.natures')}</legend>
          <p id="natures-aide">{t('identite.natures_aide')}</p>
          {natures.map(({ id, libelle }) => (
            <CaseACocher
              key={id}
              libelle={libelle}
              name="natures"
              value={id}
              defaultChecked={fiche?.natures.some((nature) => nature.id === id)}
            />
          ))}
          {erreurNatures && <p className="erreur">{erreurNatures}</p>}
        </fieldset>
      )}
      {!fiche && (
        <SaisieStatut
          statuts={options.statuts.filter((statut) => statut.selectionnable_creation)}
          raisons={options.raisons}
          erreur={erreur}
          prefixe="statut."
        />
      )}
    </>
  );
}

export function lireIdentite(donnees: FormData) {
  return {
    nom: texte(donnees, 'nom'),
    type_enseignement: Number(texte(donnees, 'type_enseignement')) || null,
    ordre: Number(texte(donnees, 'ordre')) || null,
    branche: Number(texte(donnees, 'branche')) || null,
    natures: donnees.getAll('natures').map(Number),
    ...(donnees.has('statut') && { statut: lireStatut(donnees) }),
  };
}
