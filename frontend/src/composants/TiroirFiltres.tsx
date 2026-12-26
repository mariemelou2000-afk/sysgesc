import { useEffect, useId, useRef, useState, type ReactNode, type SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';

interface Proprietes {
  nombreActifs: number;
  onAppliquer: (filtres: FormData) => void;
  onEffacer: () => void;
  /** Champs de filtre, avec leur valeur actuelle en « defaultValue ». */
  children: ReactNode;
}

export function TiroirFiltres({ nombreActifs, onAppliquer, onEffacer, children }: Proprietes) {
  const { t } = useTranslation();
  const titre = useId();
  const dialogue = useRef<HTMLDialogElement>(null);
  const [ouvert, setOuvert] = useState(false);

  useEffect(() => {
    if (ouvert && !dialogue.current?.open) {
      dialogue.current?.showModal();
    }
  }, [ouvert]);

  const fermer = () => dialogue.current?.close();

  function appliquer(evenement: SubmitEvent<HTMLFormElement>) {
    evenement.preventDefault();
    onAppliquer(new FormData(evenement.currentTarget));
    fermer();
  }

  return (
    <>
      <button
        type="button"
        aria-haspopup="dialog"
        onClick={() => {
          setOuvert(true);
        }}
      >
        {nombreActifs > 0 ? t('filtres.actifs', { nombre: nombreActifs }) : t('filtres.titre')}
      </button>
      <dialog
        ref={dialogue}
        className="tiroir"
        aria-labelledby={titre}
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
          <form onSubmit={appliquer}>
            <div className="tiroir-entete">
              <h2 id={titre}>{t('filtres.titre')}</h2>
              <button type="button" onClick={fermer}>
                {t('filtres.fermer')}
              </button>
            </div>
            {children}
            <div className="actions">
              <button
                type="button"
                onClick={() => {
                  onEffacer();
                  fermer();
                }}
              >
                {t('filtres.effacer')}
              </button>
              <button type="submit">{t('filtres.appliquer')}</button>
            </div>
          </form>
        )}
      </dialog>
    </>
  );
}
