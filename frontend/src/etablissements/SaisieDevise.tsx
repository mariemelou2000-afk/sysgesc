import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import type { ProprietesSaisie } from './rubriques';
import './textes';

export function SaisieDevise({ fiche, erreur }: Pick<ProprietesSaisie, 'fiche' | 'erreur'>) {
  const { t } = useTranslation('etablissements');
  return (
    <Champ
      libelle={t('champ.devise')}
      aide={t('devise.aide')}
      name="devise"
      defaultValue={fiche?.devise ?? ''}
      maxLength={255}
      autoComplete="off"
      erreur={erreurDuChamp(erreur, 'devise')}
    />
  );
}

export function lireDevise(donnees: FormData) {
  return { devise: texte(donnees, 'devise') || null };
}
