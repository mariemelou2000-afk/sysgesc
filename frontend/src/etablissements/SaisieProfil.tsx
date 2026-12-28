import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ, ChampChoix } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import { Options } from '../composants/Options';
import type { ProprietesSaisie } from './rubriques';
import './textes';

export function SaisieProfil({ fiche, options, erreur }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  const profil = fiche?.profil;
  const listes = [
    ['sous_systeme', options.sous_systemes],
    ['cycle', options.cycles],
    ['mode_fonctionnement', options.modes_fonctionnement],
    ['regime', options.regimes],
  ] as const;

  return (
    <>
      {fiche?.matricule && <p>{t('profil.matricule_inchange')}</p>}
      {listes.map(([champ, choix]) => (
        <ChampChoix
          key={champ}
          libelle={t(`champ.${champ}`)}
          name={champ}
          defaultValue={profil?.[champ]?.id ?? ''}
          erreur={erreurDuChamp(erreur, champ)}
        >
          <Options choix={choix} actuel={profil?.[champ]} vide={t('a_completer')} />
        </ChampChoix>
      ))}
      <Champ
        libelle={t('champ.titre_propriete')}
        aide={t('profil.titre_aide')}
        name="titre_propriete"
        defaultValue={profil?.titre_propriete ?? ''}
        maxLength={255}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'titre_propriete')}
      />
      <Champ
        libelle={t('champ.superficie_m2')}
        name="superficie_m2"
        inputMode="numeric"
        pattern="[0-9 ]*"
        defaultValue={profil?.superficie_m2 ?? ''}
        maxLength={12}
        erreur={erreurDuChamp(erreur, 'superficie_m2')}
      />
    </>
  );
}

export function lireProfil(donnees: FormData) {
  const nombre = (champ: string) => Number(texte(donnees, champ)) || null;
  const superficie = texte(donnees, 'superficie_m2').replace(/\s/g, '');
  return {
    sous_systeme: nombre('sous_systeme'),
    cycle: nombre('cycle'),
    mode_fonctionnement: nombre('mode_fonctionnement'),
    regime: nombre('regime'),
    titre_propriete: texte(donnees, 'titre_propriete') || null,
    superficie_m2: superficie === '' ? null : Number(superficie),
  };
}
