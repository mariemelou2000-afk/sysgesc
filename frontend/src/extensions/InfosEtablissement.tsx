import { useTranslation } from 'react-i18next';
import { Definitions } from '../composants/Definitions';
import type { EtablissementMinimal } from './api';
import './textes';

const CHAMPS = ['matricule', 'type', 'ordre', 'secteur', 'sous_systeme', 'arrondissement', 'statut'] as const;

/** Le nom sert de titre à la page ou à la section. */
export function InfosEtablissement({ etablissement }: { etablissement: EtablissementMinimal }) {
  const { t } = useTranslation('extensions');
  return <Definitions lignes={CHAMPS.map((champ) => [t(`champ.${champ}`), etablissement[champ]])} />;
}
