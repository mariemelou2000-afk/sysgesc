import { useEffect, useId, useRef, useState, type ReactNode, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';

interface Proprietes {
  titre: string;
  /** Texte du bouton qui ouvre le tiroir. */
  bouton: string;
  desactive?: boolean;
  onValider: (saisie: FormData) => void;
  /** Texte du bouton qui valide et ferme. */
  valider: string;
  validationImpossible?: boolean;
  /** Second bouton, qui agit sans la saisie puis ferme. */
  autre?: { libelle: string; onClick: () => void };
  children: ReactNode;
}

/** Formulaire court dans un panneau latéral, plein écran sur téléphone. */
export function Tiroir({
  titre,
  bouton,
  desactive,
  onValider,
  valider,
  validationImpossible,
  autre,
  children,
}: Proprietes) {
  const { t } = useTranslation();
  const idTitre = useId();
  const dialogue = useRef<HTMLDialogElement>(null);
  const [ouvert, setOuvert] = useState(false);

  useEffect(() => {
    if (ouvert && !dialogue.current?.open) {
      dialogue.current?.showModal();
    }
  }, [ouvert]);

  const fermer = () => dialogue.current?.close();

  function soumettre(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    // Un tiroir ouvert depuis un formulaire par étapes ne doit pas valider l'étape.
    evenement.stopPropagation();
    onValider(new FormData(evenement.currentTarget));
    fermer();
  }

  return (
    <>
      <button
        type="button"
        aria-haspopup="dialog"
        disabled={desactive}
        onClick={() => {
          setOuvert(true);
        }}
      >
        {bouton}
      </button>
      <dialog
        ref={dialogue}
        className="tiroir"
        aria-labelledby={idTitre}
        onClose={() => {
          setOuvert(false);
        }}
        onClick={(evenement) => {
          // Le formulaire remplit le tiroir : seul le fond peut être la cible directe.
          if (evenement.target === evenement.currentTarget) {
            fermer();
          }
        }}
      >
        {/* Démonté à la fermeture : une saisie non appliquée est oubliée. */}
        {ouvert && (
          <form onSubmit={soumettre}>
            <div className="tiroir-entete">
              <h2 id={idTitre}>{titre}</h2>
              <button type="button" onClick={fermer}>
                {t('filtres.fermer')}
              </button>
            </div>
            {children}
            <div className="actions">
              {autre && (
                <button
                  type="button"
                  onClick={() => {
                    autre.onClick();
                    fermer();
                  }}
                >
                  {autre.libelle}
                </button>
              )}
              <button type="submit" disabled={validationImpossible}>
                {valider}
              </button>
            </div>
          </form>
        )}
      </dialog>
    </>
  );
}
