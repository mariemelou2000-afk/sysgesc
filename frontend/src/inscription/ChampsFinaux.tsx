import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { CaseACocher, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { LANGUES } from '../i18n/langue';
import './textes';

/** Langue et conditions d'utilisation : communs à l'inscription en ligne et à la demande manuelle. */
export function ChampsFinaux({ erreur }: { erreur: Error | null }) {
  const { t, i18n } = useTranslation('inscription');
  const { t: commun } = useTranslation();
  return (
    <>
      <ChampChoix libelle={t('champ.langue')} name="langue" defaultValue={i18n.language}>
        {LANGUES.map((langue) => (
          <option key={langue} value={langue}>
            {commun(`langue.${langue}`)}
          </option>
        ))}
      </ChampChoix>
      <CaseACocher libelle={t('champ.conditions')} name="conditions" value="1" required erreur={erreurDuChamp(erreur, 'conditions')} />
      <p>
        <Link className="lien" to="/inscription/conditions" target="_blank">
          {t('conditions.lire')}
        </Link>
      </p>
    </>
  );
}
