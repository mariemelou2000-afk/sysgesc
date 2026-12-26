import type { ReactNode } from 'react';

export interface Colonne<Ligne> {
  cle: string;
  titre: string;
  contenu: (ligne: Ligne) => ReactNode;
}

interface Proprietes<Ligne> {
  titre: string;
  /** La première colonne nomme la ligne : elle devient le titre de la carte sur téléphone. */
  colonnes: Colonne<Ligne>[];
  lignes: Ligne[];
  cleLigne: (ligne: Ligne) => string | number;
  vide: string;
}

/** Tableau à partir de 768 px, une carte par ligne en dessous. */
export function Tableau<Ligne>({ titre, colonnes, lignes, cleLigne, vide }: Proprietes<Ligne>) {
  if (lignes.length === 0) {
    return <p>{vide}</p>;
  }

  // Rôles explicites : l'affichage en cartes (display: block) fait perdre ceux du tableau.
  return (
    <table className="tableau" role="table" aria-label={titre}>
      <thead role="rowgroup">
        <tr role="row">
          {colonnes.map((colonne) => (
            <th key={colonne.cle} role="columnheader" scope="col">
              {colonne.titre}
            </th>
          ))}
        </tr>
      </thead>
      <tbody role="rowgroup">
        {lignes.map((ligne) => (
          <tr key={cleLigne(ligne)} role="row">
            {colonnes.map((colonne, rang) =>
              rang === 0 ? (
                <th key={colonne.cle} role="rowheader" scope="row">
                  {colonne.contenu(ligne)}
                </th>
              ) : (
                <td key={colonne.cle} role="cell" data-titre={colonne.titre}>
                  <span>{colonne.contenu(ligne)}</span>
                </td>
              ),
            )}
          </tr>
        ))}
      </tbody>
    </table>
  );
}
