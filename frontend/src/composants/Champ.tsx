import { useId, type ComponentProps } from 'react';

interface Proprietes extends ComponentProps<'input'> {
  libelle: string;
  aide?: string;
  erreur?: string | undefined;
}

export function Champ({ libelle, aide, erreur, ...saisie }: Proprietes) {
  const id = useId();
  const description = [aide && `${id}-aide`, erreur && `${id}-erreur`].filter(Boolean).join(' ');

  return (
    <div className="champ">
      <label htmlFor={id}>{libelle}</label>
      <input
        {...saisie}
        id={id}
        aria-invalid={erreur ? true : undefined}
        aria-describedby={description || undefined}
      />
      {aide && <p id={`${id}-aide`}>{aide}</p>}
      {erreur && (
        <p id={`${id}-erreur`} className="erreur">
          {erreur}
        </p>
      )}
    </div>
  );
}
