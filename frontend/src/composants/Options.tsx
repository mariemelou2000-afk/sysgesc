import type { Lien } from '../api/types';

interface Proprietes {
  choix: Lien[];
  /** Un élément désactivé reste proposé s'il est déjà choisi. */
  actuel?: Lien | null | undefined;
  /** Texte du choix vide ; absent : le choix est imposé. */
  vide?: string;
}

export function Options({ choix, actuel, vide }: Proprietes) {
  const tous = actuel && !choix.some(({ id }) => id === actuel.id) ? [actuel, ...choix] : choix;
  return (
    <>
      {vide !== undefined && <option value="">{vide}</option>}
      {tous.map(({ id, libelle }) => (
        <option key={id} value={id}>
          {libelle}
        </option>
      ))}
    </>
  );
}
