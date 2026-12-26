import { Outlet } from 'react-router';
import { SelecteurLangue } from '../composants/SelecteurLangue';
import { useLangueDuCompte } from '../session/useSession';
import { EtatConnexion } from './EtatConnexion';

/** Cadre commun à tous les écrans, publics compris : la langue y est toujours modifiable (RG-93). */
export function Coque() {
  useLangueDuCompte();

  return (
    <>
      <header>
        <EtatConnexion />
        <SelecteurLangue />
      </header>
      <Outlet />
    </>
  );
}
