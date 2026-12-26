import type { ReactNode } from 'react';

interface Proprietes {
  titre: string;
  surtitre?: string;
  /** Listes et tableaux ; les formulaires et textes gardent une largeur de lecture. */
  large?: boolean;
  children: ReactNode;
}

export function Page({ titre, surtitre, large = false, children }: Proprietes) {
  return (
    <div className={large ? 'page large' : 'page'}>
      {surtitre && <p className="surtitre">{surtitre}</p>}
      <h1>{titre}</h1>
      {children}
    </div>
  );
}
