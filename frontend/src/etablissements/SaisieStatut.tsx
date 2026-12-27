import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { Lien } from '../api/types';
import { texte } from '../administration/saisie';
import { Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import { aujourdhui } from '../i18n/formats';
import type { Fiche, Statut } from './api';
import './textes';

/** « Autres » : la seule raison qui demande un texte (RG-21). */
const AUTRE = 'AUTRE';

interface Proprietes {
  statuts: Statut[];
  raisons: Lien[];
  erreur: Error | null;
  /** Début du nom des champs dans les refus du serveur. */
  prefixe?: string;
  /** Statut à changer ; absent à la création, qui propose celui par défaut. */
  actuel?: Fiche['statut'] | undefined;
}

export function SaisieStatut({ statuts, raisons, erreur, prefixe = '', actuel }: Proprietes) {
  const { t } = useTranslation('etablissements');
  const [statut, setStatut] = useState(
    String((actuel?.statut ?? statuts.find(({ defaut_creation }) => defaut_creation))?.id ?? ''),
  );
  const [raison, setRaison] = useState(String(actuel?.raison?.id ?? ''));
  const raisonRequise = statuts.find(({ id }) => String(id) === statut)?.raison_requise;
  const autre = raisons.find(({ id }) => String(id) === raison)?.code === AUTRE;

  return (
    <>
      <ChampChoix
        libelle={t('champ.statut')}
        name="statut"
        value={statut}
        onChange={({ target }) => {
          setStatut(target.value);
        }}
        required
        erreur={erreurDuChamp(erreur, `${prefixe}statut`)}
      >
        <Options choix={statuts} actuel={actuel?.statut} vide={t('choisir')} />
      </ChampChoix>
      <Champ
        libelle={t('champ.statut_depuis')}
        name="statut_depuis"
        type="date"
        defaultValue={aujourdhui()}
        min={actuel?.depuis}
        max={aujourdhui()}
        required
        erreur={erreurDuChamp(erreur, `${prefixe}depuis`)}
      />
      {raisonRequise && (
        <ChampChoix
          libelle={t('champ.raison')}
          name="raison"
          value={raison}
          onChange={({ target }) => {
            setRaison(target.value);
          }}
          required
          erreur={erreurDuChamp(erreur, `${prefixe}raison`)}
        >
          <Options choix={raisons} actuel={actuel?.raison} vide={t('choisir')} />
        </ChampChoix>
      )}
      {raisonRequise && autre && (
        <Champ
          libelle={t('champ.raison_autre')}
          name="raison_autre"
          defaultValue={actuel?.raison_autre ?? ''}
          maxLength={500}
          required
          erreur={erreurDuChamp(erreur, `${prefixe}raison_autre`)}
        />
      )}
    </>
  );
}

export function lireStatut(donnees: FormData) {
  return {
    statut: Number(texte(donnees, 'statut')) || null,
    depuis: texte(donnees, 'statut_depuis') || null,
    raison: Number(texte(donnees, 'raison')) || null,
    raison_autre: texte(donnees, 'raison_autre') || null,
  };
}
