import { useMutation } from '@tanstack/react-query';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { ecrire } from '../api/client';
import { alleger } from '../api/image';
import type { Lien } from '../api/types';
import { erreurDuChamp, MessageErreur } from '../composants/MessageErreur';
import { formaterTaille } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import { RACINE, type Piece } from './api';
import './textes';

const TYPES_ACCEPTES = 'application/pdf,image/jpeg,image/png';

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

/** Le fichier part dès qu'il est choisi : rien n'est à renvoyer si la suite de la saisie est interrompue. */
export function ChampPiece({ idFiche, type, piece, onRecue }: Proprietes) {
  const { t } = useTranslation('etablissements');
  const envoi = useMutation({
    mutationFn: async (fichier: File) => {
      const donnees = new FormData();
      donnees.set('type_piece', String(type.id));
      donnees.set('fichier', await alleger(fichier));
      const adresse = `${RACINE}/${String(idFiche)}/pieces${piece ? `/${String(piece.id)}/remplacement` : ''}`;
      return ecrire<Piece>('POST', adresse, donnees);
    },
    onSuccess: onRecue,
  });
  const idErreur = useId();
  const refus = erreurDuChamp(envoi.error, 'fichier');

  return (
    <>
      {/* Le bouton du navigateur ne suit pas la langue de l'application : il est couvert par le nôtre. */}
      <label className="choix-fichier" aria-disabled={envoi.isPending}>
        {piece ? t('pieces.bouton_remplacer') : t('pieces.bouton_ajouter')}
        <input
          type="file"
          accept={TYPES_ACCEPTES}
          aria-label={piece ? t('pieces.remplacer', { nom: piece.nom }) : t('pieces.ajouter', { type: type.libelle })}
          aria-invalid={refus ? true : undefined}
          aria-describedby={refus && idErreur}
          disabled={envoi.isPending}
          onChange={({ target }) => {
            const fichier = target.files?.[0];
            if (fichier) {
              envoi.mutate(fichier);
            }
            // Choisir de nouveau le même fichier doit relancer l'envoi.
            target.value = '';
          }}
        />
      </label>
      <p role="status">
        {envoi.isPending ? t('pieces.envoi') : envoi.isSuccess && t('pieces.recue', { nom: envoi.data.nom })}
      </p>
      {refus ? (
        <p id={idErreur} className="erreur" role="alert">
          {refus}
        </p>
      ) : (
        <MessageErreur erreur={envoi.error} />
      )}
    </>
  );
}
