import { useTranslation } from 'react-i18next';
import type { Point } from '../carte/creerCarte';
import { Champ } from '../composants/Champ';
import { DEGRES, nombre } from '../etablissements/coordonnees';
import './textes';

/** Coordonnées saisies au clavier : la carte n'est jamais la seule voie. */
export function SaisiePoint({ bouton, onPoint }: { bouton: string; onPoint: (point: Point) => void }) {
  const { t } = useTranslation('distances');
  const champ = { inputMode: 'decimal', pattern: DEGRES, autoComplete: 'off', required: true } as const;
  return (
    <form
      className="saisie-point"
      onSubmit={(evenement) => {
        evenement.preventDefault();
        const formulaire = evenement.currentTarget;
        const saisie = new FormData(formulaire);
        const lu = (nom: string) => {
          const valeur = saisie.get(nom);
          return typeof valeur === 'string' ? nombre(valeur) : null;
        };
        const [latitude, longitude] = [lu('latitude'), lu('longitude')];
        if (latitude !== null && longitude !== null) {
          onPoint({ latitude, longitude });
          formulaire.reset();
        }
      }}
    >
      <Champ libelle={t('latitude')} name="latitude" {...champ} />
      <Champ libelle={t('longitude')} name="longitude" {...champ} />
      <button type="submit">{bouton}</button>
    </form>
  );
}
