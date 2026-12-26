import { Outlet } from 'react-router';
import { SelecteurLangue } from '../composants/SelecteurLangue';

/** Cadre commun à tous les écrans, publics compris : la langue y est toujours modifiable (RG-93). */
export function Coque() {
  return (
    <>
      <header>
        <SelecteurLangue />
      </header>
      <Outlet />
    </>
  );
}
