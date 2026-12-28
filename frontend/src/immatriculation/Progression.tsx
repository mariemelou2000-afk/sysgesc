import { useTranslation } from 'react-i18next';
import type { Dossier } from '../etablissements/api';
import './textes';

/** Part des rubriques auxquelles il ne manque rien pour soumettre (docs/07 §3). */
export function Progression({ dossier }: { dossier: Dossier }) {
  const { t } = useTranslation('immatriculation');
  const total = dossier.rubriques.length;
  const faites = total - new Set(dossier.manques.map(({ rubrique }) => rubrique)).size;
  const texte = t('progression', { faites, total });
  return (
    <div className="avancement">
      <p>{texte}</p>
      <progress value={faites} max={total} aria-label={texte} />
    </div>
  );
}
