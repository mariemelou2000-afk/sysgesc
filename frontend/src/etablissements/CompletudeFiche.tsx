import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import type { ElementProfil, Fiche } from './api';
import type { CleRubrique } from './rubriques';
import './textes';

/** Où se complète chaque élément, et le droit qu'il faut. */
const PLACES: Record<ElementProfil, [CleRubrique, keyof Fiche['droits']]> = {
  LOGO: ['medias', 'medias'],
  COUVERTURE: ['medias', 'medias'],
  GALERIE: ['medias', 'medias'],
  POSITION: ['position', 'position'],
  CLASSES: ['classes', 'classes'],
  COMMODITES: ['equipements', 'equipements'],
  DEVISE: ['devise', 'devise'],
  CHEF: ['chefs', 'chefs'],
  DIPLOME: ['pieces', 'actes'],
};

/** Part du profil renseignée, et ce qui manque (US-064) ; ne bloque rien. */
export function CompletudeFiche({ fiche, completude }: { fiche: Fiche; completude: NonNullable<Fiche['completude']> }) {
  const { t } = useTranslation('etablissements');
  const texte = t('completude.pourcentage', { pourcentage: completude.pourcentage });
  const manquants = completude.elements.filter(({ fait }) => !fait);
  return (
    <>
      <div className="avancement">
        <p>{texte}</p>
        <progress value={completude.pourcentage} max={100} aria-label={texte} />
      </div>
      {manquants.length > 0 && (
        <>
          <h3>{t('completude.manque')}</h3>
          <ul className="manques">
            {manquants.map(({ code }) => {
              const [rubrique, droit] = PLACES[code];
              const libelle = t(`completude.element.${code}`, { minimum: completude.galerie_minimum });
              return (
                <li key={code}>
                  {fiche.droits[droit] ? (
                    <Link className="lien" to={`/etablissements/${String(fiche.id)}/modifier/${rubrique}`}>
                      {libelle}
                    </Link>
                  ) : (
                    libelle
                  )}
                </li>
              );
            })}
          </ul>
        </>
      )}
    </>
  );
}
