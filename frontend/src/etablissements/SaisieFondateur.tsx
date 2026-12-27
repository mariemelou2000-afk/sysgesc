import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ, ChampChoix, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Valeurs fixes du serveur : elles commandent les champs affichés (RG-35). */
const PERSONNES = ['PHYSIQUE', 'MORALE'] as const;
const SEXES = ['F', 'M'] as const;

export function SaisieFondateur({ fiche, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const actuel = fiche?.fondateur;
  const [type, setType] = useState<string>(actuel?.type_personne ?? '');
  const champ = (nom: 'nom' | 'profession' | 'raison_sociale' | 'representant_legal', longueur: number) => (
    <Champ
      libelle={t(`fondateur.${nom}`)}
      name={nom}
      defaultValue={actuel?.[nom] ?? ''}
      maxLength={longueur}
      required={nom === 'nom' || nom === 'raison_sociale'}
      autoComplete="off"
      erreur={erreurDuChamp(erreur, nom)}
    />
  );

  return (
    <>
      <ChampChoix
        libelle={t('fondateur.type_personne')}
        aide={t('fondateur.type_aide')}
        name="type_personne"
        value={type}
        onChange={({ target }) => {
          setType(target.value);
        }}
        required={Boolean(actuel)}
        erreur={erreurDuChamp(erreur, 'type_personne')}
      >
        <option value="">{t(actuel ? 'choisir' : 'a_completer')}</option>
        {PERSONNES.map((valeur) => (
          <option key={valeur} value={valeur}>
            {t(`fondateur.${valeur}`)}
          </option>
        ))}
      </ChampChoix>
      {type === 'PHYSIQUE' && (
        <>
          {champ('nom', 200)}
          <ChampChoix
            libelle={t('fondateur.sexe')}
            name="sexe"
            defaultValue={actuel?.sexe ?? ''}
            erreur={erreurDuChamp(erreur, 'sexe')}
          >
            <option value="">{t('a_completer')}</option>
            {SEXES.map((valeur) => (
              <option key={valeur} value={valeur}>
                {t(`fondateur.${valeur}`)}
              </option>
            ))}
          </ChampChoix>
          {champ('profession', 150)}
        </>
      )}
      {type === 'MORALE' && (
        <>
          {champ('raison_sociale', 255)}
          {champ('representant_legal', 200)}
        </>
      )}
      {type !== '' && (
        <>
          <Champ
            libelle={t(type === 'MORALE' ? 'fondateur.telephone_groupe' : 'champ.telephone')}
            name="telephone"
            type="tel"
            defaultValue={actuel?.telephone ?? ''}
            maxLength={30}
            autoComplete="off"
            erreur={erreurDuChamp(erreur, 'telephone')}
          />
          <Champ
            libelle={t(type === 'MORALE' ? 'fondateur.email_groupe' : 'champ.email')}
            name="email"
            type="email"
            defaultValue={actuel?.email ?? ''}
            maxLength={180}
            autoComplete="off"
            erreur={erreurDuChamp(erreur, 'email')}
          />
          <ZoneTexte
            libelle={t('champ.adresse')}
            name="adresse"
            defaultValue={actuel?.adresse ?? ''}
            maxLength={500}
            erreur={erreurDuChamp(erreur, 'adresse')}
          />
        </>
      )}
    </>
  );
}

export function lireFondateur(donnees: FormData) {
  return Object.fromEntries(
    ['type_personne', 'nom', 'sexe', 'profession', 'raison_sociale', 'representant_legal', 'telephone', 'email', 'adresse'].map(
      (nom) => [nom, texte(donnees, nom) || null],
    ),
  );
}
