import type { ReactNode } from 'react';
import { ChampChoix } from '../composants/Champ';
import { useChoix } from './api';

interface Proprietes {
  libelle: string;
  nom: string;
  liste: string;
  valeur: string;
  /** Première option, sans valeur. */
  vide: ReactNode;
  requis?: boolean;
  erreur?: string | undefined;
  /** Garde les éléments désactivés, par exemple pour filtrer. */
  avecDesactives?: boolean;
}

/** Choix d'un élément d'une autre liste. Un élément désactivé reste visible s'il est déjà choisi. */
export function ChoixLien(proprietes: Proprietes) {
  const { libelle, nom, liste, valeur, vide, requis, erreur, avecDesactives } = proprietes;
  const { data } = useChoix(liste);

  return (
    <ChampChoix
      // Recréé à l'arrivée des choix : la valeur initiale n'est appliquée qu'à la création.
      key={data ? 'pret' : 'attente'}
      libelle={libelle}
      name={nom}
      defaultValue={valeur}
      required={requis}
      disabled={!data}
      erreur={erreur}
    >
      <option value="">{vide}</option>
      {data
        ?.filter(({ id, actif }) => actif || avecDesactives || String(id) === valeur)
        .map((choix) => (
          <option key={choix.id} value={choix.id}>
            {choix.libelle}
          </option>
        ))}
    </ChampChoix>
  );
}
