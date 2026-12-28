import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { RACINE, type Media } from './api';
import './textes';

interface Proprietes {
  idFiche: number;
  media: Media;
  /** Vrai : la légende est déjà dans un champ, sous la photo. */
  sansLegende?: boolean;
  /** Actions sous la photo. */
  children?: ReactNode;
}

/** Miniature qui mène à la photo entière, avec son état tant qu'elle n'est pas validée (RG-34). */
export function Photo({ idFiche, media, sansLegende = false, children }: Proprietes) {
  const { t } = useTranslation('etablissements');
  const adresse = `/api${RACINE}/${String(idFiche)}/medias/${String(media.id)}`;
  return (
    <li>
      <a href={`${adresse}/fichier`} target="_blank" rel="noopener noreferrer">
        <img src={`${adresse}/miniature`} alt={media.legende ?? t('medias.sans_legende', { numero: media.id })} loading="lazy" />
      </a>
      {media.legende && !sansLegende && <p>{media.legende}</p>}
      {media.statut !== 'VALIDE' && (
        <p className={media.statut === 'EN_ATTENTE' ? 'etiquette attention' : 'etiquette'}>{t(`medias.statut.${media.statut}`)}</p>
      )}
      {media.motif_rejet && <p>{t('position.motif', { motif: media.motif_rejet })}</p>}
      {children}
    </li>
  );
}
