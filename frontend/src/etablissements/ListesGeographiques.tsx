import { useTranslation } from 'react-i18next';
import type { Lien } from '../api/types';
import { ChampChoix } from '../composants/Champ';
import { Options } from '../composants/Options';
import type { Geographie } from './api';
import './textes';

export interface Lieu {
  region: string;
  departement: string;
  arrondissement: string;
}

export const parId = <T extends Lien>(liste: T[], id: string | number) =>
  liste.find((element) => String(element.id) === String(id));

/** Un arrondissement donne son département et sa région (RG-30). */
export function lieuDe({ departements, arrondissements }: Geographie, id: string, avant: Lieu): Lieu {
  const departement = parId(departements, parId(arrondissements, id)?.departement ?? '');
  return departement
    ? { region: String(departement.region), departement: String(departement.id), arrondissement: id }
    : { ...avant, arrondissement: id };
}

interface Proprietes {
  geographie: Geographie;
  lieu: Lieu;
  onChange: (lieu: Lieu) => void;
  /** Texte du choix vide de l'arrondissement. */
  vide: string;
  /** Lieu déjà enregistré : il reste proposé même désactivé. */
  actuel?: Record<keyof Lieu, Lien | null> | undefined;
  erreur?: string | undefined;
}

/** Région, département, arrondissement : chaque choix limite les suivants. */
export function ListesGeographiques({ geographie, lieu, onChange, vide, actuel, erreur }: Proprietes) {
  const { t } = useTranslation('etablissements');
  const { regions, departements, arrondissements } = geographie;
  const proposes = arrondissements.filter(
    ({ departement }) =>
      (lieu.departement === '' || String(departement) === lieu.departement) &&
      (lieu.region === '' || String(parId(departements, departement)?.region) === lieu.region),
  );

  return (
    <>
      <ChampChoix
        libelle={t('champ.region')}
        name="region"
        value={lieu.region}
        onChange={({ target }) => {
          onChange({ region: target.value, departement: '', arrondissement: '' });
        }}
      >
        <Options choix={regions} actuel={actuel?.region} vide={t('localisation.toutes_regions')} />
      </ChampChoix>
      <ChampChoix
        libelle={t('champ.departement')}
        name="departement"
        value={lieu.departement}
        onChange={({ target }) => {
          const region = parId(departements, target.value)?.region;
          onChange({
            region: region === undefined ? lieu.region : String(region),
            departement: target.value,
            arrondissement: '',
          });
        }}
      >
        <Options
          choix={departements.filter((d) => lieu.region === '' || String(d.region) === lieu.region)}
          vide={t('localisation.tous_departements')}
        />
      </ChampChoix>
      <ChampChoix
        libelle={t('champ.arrondissement')}
        name="arrondissement"
        value={lieu.arrondissement}
        onChange={({ target }) => {
          onChange(lieuDe(geographie, target.value, lieu));
        }}
        erreur={erreur}
      >
        <Options
          choix={proposes}
          actuel={
            String(actuel?.arrondissement?.id) === lieu.arrondissement ? actuel?.arrondissement : undefined
          }
          vide={vide}
        />
      </ChampChoix>
    </>
  );
}
