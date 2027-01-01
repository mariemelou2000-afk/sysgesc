import { useTranslation } from 'react-i18next';
import { RACINE, type Fiche } from './api';
import './textes';

/** En tête de la fiche : la photo de couverture et le logo, une fois validés (RG-34). Rien si les deux manquent. */
export function Couverture({ fiche }: { fiche: Fiche }) {
  const { t } = useTranslation('etablissements');
  const publiee = (code: string) => fiche.medias.find(({ categorie, statut }) => categorie.code === code && statut === 'VALIDE');
  const adresse = (id: number) => `/api${RACINE}/${String(fiche.id)}/medias/${String(id)}`;
  const photo = publiee('COUVERTURE');
  const logo = publiee('LOGO');
  if (!photo && !logo) {
    return null;
  }
  return (
    <div className={photo ? 'couverture' : 'couverture sans-photo'}>
      {photo && (
        <img className="couverture-photo" src={`${adresse(photo.id)}/fichier`} alt={photo.legende ?? t('medias.couverture_de', { nom: fiche.nom })} />
      )}
      {logo && <img className="couverture-logo" src={`${adresse(logo.id)}/miniature`} alt={logo.legende ?? t('medias.logo_de', { nom: fiche.nom })} />}
    </div>
  );
}
