import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import type { Chef } from './api';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Un seul à la fois : la clé n'a pas à varier. */
const nouveau = (): { cle: string; chef?: Chef } => ({ cle: 'nouveau' });

/** Un nouveau chef s'ajoute aux précédents ; un agent peut aussi corriger ceux-ci (docs/03 §3 bis). */
export function SaisieChefs({ fiche, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const [chefs, setChefs] = useState(() => {
    const connus = fiche?.droits.modifier ? (fiche.chefs ?? []) : [];
    return connus.length > 0 ? connus.map((chef) => ({ cle: String(chef.id), chef })) : [nouveau()];
  });

  return (
    <>
      <p>{t('chefs.explication')}</p>
      {chefs.every(({ chef }) => chef) && (
        <p>
          <button
            type="button"
            onClick={() => {
              // En premier : c'est le plus récent, et le champ apparaît sans faire défiler l'historique.
              setChefs([nouveau(), ...chefs]);
            }}
          >
            {t('chefs.ajouter')}
          </button>
        </p>
      )}
      {chefs.map(({ cle, chef }, rang) => {
        const nom = `chefs.${String(rang)}`;
        const champ = `chefs[${String(rang)}]`;
        return (
          <fieldset key={cle}>
            <legend>{chef ? chef.nom : t('chefs.nouveau')}</legend>
            {chef && <input type="hidden" name={`${nom}.id`} value={chef.id} />}
            <Champ
              libelle={t('chefs.nom')}
              name={`${nom}.nom`}
              defaultValue={chef?.nom ?? ''}
              maxLength={200}
              autoComplete="off"
              erreur={erreurDuChamp(erreur, `${champ}.nom`)}
            />
            <Champ
              libelle={t('chefs.date_prise_fonction')}
              name={`${nom}.date_prise_fonction`}
              type="date"
              defaultValue={chef?.date_prise_fonction ?? ''}
              erreur={erreurDuChamp(erreur, `${champ}.date_prise_fonction`)}
            />
            <Champ
              libelle={t('champ.telephone')}
              name={`${nom}.telephone`}
              type="tel"
              defaultValue={chef?.telephone ?? ''}
              maxLength={30}
              autoComplete="off"
              erreur={erreurDuChamp(erreur, `${champ}.telephone`)}
            />
            <Champ
              libelle={t('champ.email')}
              name={`${nom}.email`}
              type="email"
              defaultValue={chef?.email ?? ''}
              maxLength={180}
              autoComplete="off"
              erreur={erreurDuChamp(erreur, `${champ}.email`)}
            />
          </fieldset>
        );
      })}
    </>
  );
}

export function lireChefs(donnees: FormData) {
  const chefs = [];
  for (let rang = 0; donnees.has(`chefs.${String(rang)}.nom`); rang += 1) {
    const lu = (champ: string) => texte(donnees, `chefs.${String(rang)}.${champ}`) || null;
    chefs.push({
      id: Number(lu('id')) || null,
      nom: lu('nom'),
      date_prise_fonction: lu('date_prise_fonction'),
      telephone: lu('telephone'),
      email: lu('email'),
    });
  }
  return { chefs };
}
