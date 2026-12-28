import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { CaseACocher, Champ } from '../composants/Champ';
import type { ValeurListe } from './filtres';

const LISTE_LONGUE = 12;
const AFFICHES = 60;
const simplifier = (texte: string) => texte.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

interface Proprietes {
  valeurs: ValeurListe[];
  choisis: string[];
  onChange: (codes: string[]) => void;
}

/** Cases à cocher, avec une recherche quand la liste est longue. Ce qui est coché reste toujours visible. */
export function ChoixMultiple({ valeurs, choisis, onChange }: Proprietes) {
  const { t } = useTranslation('recherche');
  const [cherche, setCherche] = useState('');
  const mots = simplifier(cherche);
  const visibles = valeurs
    .filter(({ code, libelle, groupe }) => choisis.includes(code) || simplifier(`${libelle} ${groupe ?? ''}`).includes(mots))
    .sort((a, b) => Number(choisis.includes(b.code)) - Number(choisis.includes(a.code)));

  return (
    <>
      {valeurs.length > LISTE_LONGUE && (
        <Champ
          libelle={t('editeur.chercher')}
          type="search"
          value={cherche}
          onChange={({ target }) => {
            setCherche(target.value);
          }}
        />
      )}
      <div className="choix-multiple">
        {visibles.slice(0, AFFICHES + choisis.length).map(({ code, libelle, groupe }) => (
          <CaseACocher
            key={code}
            libelle={groupe ? `${libelle} (${groupe})` : libelle}
            checked={choisis.includes(code)}
            onChange={({ target }) => {
              onChange(target.checked ? [...choisis, code] : choisis.filter((choisi) => choisi !== code));
            }}
          />
        ))}
      </div>
    </>
  );
}
