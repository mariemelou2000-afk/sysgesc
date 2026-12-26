import { useMutation } from '@tanstack/react-query';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { MessageErreur } from './MessageErreur';

export interface Etape {
  cle: string;
  titre: string;
  /** Reçoit l'erreur du dernier enregistrement, pour l'afficher sous les champs concernés. */
  contenu: (erreur: Error | null) => ReactNode;
  enregistrer: (donnees: FormData) => Promise<unknown>;
}

interface Proprietes {
  etapes: Etape[];
  libelleFin: string;
  onTermine: () => void;
}

/** Une étape courte à la fois, enregistrée avant de passer à la suivante (docs/10 §4.2). */
export function FormulaireEtapes({ etapes, libelleFin, onTermine }: Proprietes) {
  const { t } = useTranslation();
  const [courante, setCourante] = useState(0);
  const [atteinte, setAtteinte] = useState(0);
  const titre = useRef<HTMLHeadingElement>(null);
  const aCibler = useRef(false);
  const derniere = etapes.length - 1;

  const enregistrement = useMutation({
    mutationFn: ({ etape, donnees }: { etape: Etape; donnees: FormData }) =>
      etape.enregistrer(donnees),
    onSuccess: () => {
      if (courante === derniere) {
        onTermine();
      } else {
        allerA(courante + 1);
      }
    },
  });

  function allerA(rang: number) {
    aCibler.current = true;
    setCourante(rang);
    setAtteinte((avant) => Math.max(avant, rang));
  }

  // Le titre reçoit le focus : la nouvelle étape est annoncée et affichée depuis le haut.
  useEffect(() => {
    if (aCibler.current) {
      aCibler.current = false;
      titre.current?.focus({ preventScroll: true });
      window.scrollTo({ top: 0 });
    }
  }, [courante]);

  return (
    <>
      <p className="surtitre">
        {t('etapes.position', { rang: courante + 1, total: etapes.length })}
      </p>
      <ol className="progression">
        {etapes.map((etape, rang) => (
          <li
            key={etape.cle}
            data-etat={rang === courante ? 'courante' : rang < courante ? 'faite' : 'a_venir'}
            aria-current={rang === courante ? 'step' : undefined}
          >
            <span>{etape.titre}</span>
          </li>
        ))}
      </ol>
      <h2 ref={titre} tabIndex={-1}>
        {etapes[courante]?.titre}
      </h2>
      {/* Les étapes déjà vues restent en place, masquées : la saisie est conservée au retour. */}
      {etapes.slice(0, atteinte + 1).map((etape, rang) => (
        <form
          key={etape.cle}
          hidden={rang !== courante}
          onSubmit={(evenement) => {
            evenement.preventDefault();
            enregistrement.mutate({ etape, donnees: new FormData(evenement.currentTarget) });
          }}
        >
          <MessageErreur erreur={rang === courante ? enregistrement.error : null} />
          {etape.contenu(rang === courante ? enregistrement.error : null)}
          <div className="actions">
            {rang > 0 && (
              <button
                type="button"
                disabled={enregistrement.isPending}
                onClick={() => {
                  enregistrement.reset();
                  allerA(rang - 1);
                }}
              >
                {t('etapes.precedente')}
              </button>
            )}
            <button type="submit" disabled={enregistrement.isPending}>
              {rang === derniere ? libelleFin : t('etapes.suivante')}
            </button>
          </div>
        </form>
      ))}
    </>
  );
}
