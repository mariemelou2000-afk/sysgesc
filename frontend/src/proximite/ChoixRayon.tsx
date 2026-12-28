import { useTranslation } from 'react-i18next';
import { Champ } from '../composants/Champ';
import { formaterDistance } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { crans, type OptionsProximite } from './api';
import './textes';

interface Proprietes {
  options: OptionsProximite;
  rayon: number;
  onChange: (rayon: number) => void;
}

export function ChoixRayon({ options, rayon, onChange }: Proprietes) {
  const { t, i18n } = useTranslation('proximite');
  const possibles = crans(options.rayon_minimum_m, options.rayon_maximum_m);
  const cran = possibles.findIndex((possible) => possible >= rayon);
  const texte = formaterDistance(rayon, i18n.language as Langue);
  return (
    <Champ
      libelle={t('rayon', { rayon: texte })}
      type="range"
      min={0}
      max={possibles.length - 1}
      value={cran}
      aria-valuetext={texte}
      onChange={({ target }) => {
        onChange(possibles[Number(target.value)] ?? rayon);
      }}
    />
  );
}
