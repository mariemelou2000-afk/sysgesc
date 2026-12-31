import { useTranslation } from 'react-i18next';
import { ChampPiece, LienPiece } from './ChampPiece';
import type { ProprietesSaisie } from './rubriques';
import './textes';

/** Sans objet pour un établissement public (RG-03, RG-35). */
const PRIVE_SEULEMENT = ['DEMANDE_IMMATRICULATION', 'DIPLOME_FONDATEUR'];

/** Une partie par type de pièce ; plusieurs fichiers du même type sont possibles. */
export function SaisiePieces({ fiche, options, onFiche }: ProprietesSaisie) {
  const { t } = useTranslation('etablissements');
  if (!fiche) {
    return null;
  }
  const pieces = fiche.pieces ?? [];
  // Après la validation, ces arrêtés sont réservés aux validateurs.
  const reserve = (code: string) => !fiche.droits.immatriculation && ['ARRETE_CREATION', 'ARRETE_OUVERTURE'].includes(code);
  // Une pièce déjà déposée reste visible.
  const types = options.types_piece.filter(
    ({ id, code }) => fiche.fondateur_attendu || !PRIVE_SEULEMENT.includes(code) || pieces.some(({ type }) => type.id === id),
  );
  // Le serveur refuse aussi de remplacer ces pièces.
  const figee = (id: number) => fiche.actes.some(({ piece, applique, passage }) => piece === id && (applique || passage));

  return (
    <>
      <p>{t('pieces.formats')}</p>
      {!fiche.droits.immatriculation && <p>{t('actes.reserves')}</p>}
      {types.map((type) => (
        <section key={type.id}>
          <h3>{type.libelle}</h3>
          {pieces
            .filter((piece) => piece.type.id === type.id)
            .map((piece) => (
              <div key={piece.id} className="piece">
                <LienPiece idFiche={fiche.id} piece={piece} />
                {figee(piece.id) && <p>{t('pieces.figee')}</p>}
                {!reserve(type.code) && !figee(piece.id) && (
                  <ChampPiece
                    idFiche={fiche.id}
                    type={type}
                    piece={piece}
                    onRecue={(recue) => {
                      onFiche({ ...fiche, pieces: pieces.map((p) => (p.id === recue.id ? recue : p)) });
                    }}
                  />
                )}
              </div>
            ))}
          {!reserve(type.code) && (
            <ChampPiece
              idFiche={fiche.id}
              type={type}
              onRecue={(recue) => {
                onFiche({ ...fiche, pieces: [...pieces, recue] });
              }}
            />
          )}
        </section>
      ))}
    </>
  );
}
