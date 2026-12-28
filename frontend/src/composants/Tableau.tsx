import type { ReactNode } from 'react';
import { CaseACocher } from './Champ';

export interface Colonne<Ligne> {
  cle: string;
  titre: string;
  contenu: (ligne: Ligne) => ReactNode;
  /** L'en-tête devient un bouton de tri ; sur téléphone, prévoir une autre commande. */
  tri?: { sens: 'ascending' | 'descending' | 'none'; onTrier: () => void };
}

export interface Selection<Ligne> {
  titre: string;
  libelle: (ligne: Ligne) => string;
  contient: (ligne: Ligne) => boolean;
  onChange: (ligne: Ligne, choisie: boolean) => void;
}

interface Proprietes<Ligne> {
  titre: string;
  /** La première colonne nomme la ligne : elle devient le titre de la carte sur téléphone. */
  colonnes: Colonne<Ligne>[];
  lignes: Ligne[];
  cleLigne: (ligne: Ligne) => string | number;
  vide: string;
  selection?: Selection<Ligne>;
}

/** Tableau à partir de 768 px, une carte par ligne en dessous. */
export function Tableau<Ligne>({ titre, colonnes, lignes, cleLigne, vide, selection }: Proprietes<Ligne>) {
  if (lignes.length === 0) {
    return <p>{vide}</p>;
  }

  // Rôles explicites : l'affichage en cartes (display: block) fait perdre ceux du tableau.
  return (
    <div className="defilement">
      <table className="tableau" role="table" aria-label={titre}>
        <thead role="rowgroup">
          <tr role="row">
            {selection && (
              <th role="columnheader" scope="col">
                {selection.titre}
              </th>
            )}
            {colonnes.map(({ cle, titre: enTete, tri }) => (
              <th key={cle} role="columnheader" scope="col" aria-sort={tri?.sens}>
                {tri ? (
                  <button type="button" className="tri" onClick={tri.onTrier}>
                    {enTete}
                  </button>
                ) : (
                  enTete
                )}
              </th>
            ))}
          </tr>
        </thead>
        <tbody role="rowgroup">
          {lignes.map((ligne) => (
            <tr key={cleLigne(ligne)} role="row">
              {selection && (
                <td role="cell" className="case-ligne">
                  <CaseACocher
                    libelle=""
                    aria-label={selection.libelle(ligne)}
                    checked={selection.contient(ligne)}
                    onChange={({ target }) => {
                      selection.onChange(ligne, target.checked);
                    }}
                  />
                </td>
              )}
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
    </div>
  );
}
