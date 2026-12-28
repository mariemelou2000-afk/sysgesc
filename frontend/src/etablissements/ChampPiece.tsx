import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { alleger } from '../api/image';
import type { Lien } from '../api/types';
import { ChoixFichier } from '../composants/ChoixFichier';
import { formaterTaille } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { RACINE, type Piece } from './api';
import './textes';

export const SCANS_ACCEPTES = 'application/pdf,image/jpeg,image/png';

export function LienPiece({ idFiche, piece }: { idFiche: number; piece: Piece }) {
  const { i18n } = useTranslation();
  return (
    <a className="lien" href={`/api${RACINE}/${String(idFiche)}/pieces/${String(piece.id)}/fichier`} download>
      {piece.nom} ({formaterTaille(piece.taille, i18n.language as Langue)})
    </a>
  );
}

interface Proprietes {
  idFiche: number;
  type: Lien;
  /** Pièce à remplacer ; absente : une nouvelle est ajoutée. */
  piece?: Piece | undefined;
  onRecue: (piece: Piece) => void;
}

/** Ajoute une pièce, ou remplace celle qui est donnée. */
export function ChampPiece({ idFiche, type, piece, onRecue }: Proprietes) {
  const { t } = useTranslation('etablissements');

  return (
    <ChoixFichier
      bouton={piece ? t('pieces.bouton_remplacer') : t('pieces.bouton_ajouter')}
      libelle={piece ? t('pieces.remplacer', { nom: piece.nom }) : t('pieces.ajouter', { type: type.libelle })}
      accept={SCANS_ACCEPTES}
      envoyer={async (fichier) => {
        const donnees = new FormData();
        donnees.set('type_piece', String(type.id));
        donnees.set('fichier', await alleger(fichier));
        const adresse = `${RACINE}/${String(idFiche)}/pieces${piece ? `/${String(piece.id)}/remplacement` : ''}`;
        return ecrire<Piece>('POST', adresse, donnees);
      }}
      onRecu={onRecue}
    />
  );
}
