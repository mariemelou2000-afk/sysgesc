import { useId, type ComponentProps, type ReactNode } from 'react';

interface Habillage {
  libelle: string;
  aide?: string;
  erreur?: string | undefined;
}

/** Libellé, aide et erreur communs à toutes les saisies. */
function useHabillage({ libelle, aide, erreur }: Habillage) {
  const id = useId();
  const description = [aide && `${id}-aide`, erreur && `${id}-erreur`].filter(Boolean).join(' ');

  return {
    attributs: {
      id,
      'aria-invalid': erreur ? true : undefined,
      'aria-describedby': description || undefined,
    },
    habiller: (saisie: ReactNode) => (
      <div className="champ">
        <label htmlFor={id}>{libelle}</label>
        {saisie}
        {aide && <p id={`${id}-aide`}>{aide}</p>}
        {erreur && (
          <p id={`${id}-erreur`} className="erreur">
            {erreur}
          </p>
        )}
      </div>
    ),
  };
}

export function Champ({ libelle, aide, erreur, ...saisie }: Habillage & ComponentProps<'input'>) {
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  return habiller(<input {...saisie} {...attributs} />);
}

/** Les options viennent toujours d'un référentiel, jamais du code (AGENTS.md §4.1). */
export function ChampChoix({
  libelle,
  aide,
  erreur,
  ...saisie
}: Habillage & ComponentProps<'select'>) {
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  return habiller(<select {...saisie} {...attributs} />);
}
